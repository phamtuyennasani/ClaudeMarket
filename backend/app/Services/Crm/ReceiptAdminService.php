<?php

namespace App\Services\Crm;

use App\Enums\ReceiptStatus;
use App\Exceptions\DomainException;
use App\Models\ActivityLog;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\Stall;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Activity;
use App\Services\Notifier;
use App\Services\ReceiptService;
use App\Services\ShiftService;
use App\Support\MarketTime;
use App\Support\Qty;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vòng đời phiếu nhập hàng phía thương lái:
 * Lưu nháp → Chờ vựa nhận hàng → (Nhận thiếu hàng →) Đã nhận hàng → Hoàn tất; hủy được khi còn nháp hoặc chờ nhận.
 */
class ReceiptAdminService
{
    public function __construct(
        private readonly ReceiptService $receipts,
        private readonly ShiftService $shifts,
    ) {}

    /**
     * Tạo mới hoặc sửa toàn bộ phiếu khi còn nháp hoặc đang chờ vựa nhận. $send bật thì gửi luôn cho vựa.
     *
     * @param  array{stall_id: int, receipt_date: string, note?: string|null, lines?: array<int, array<string, mixed>>}  $data
     */
    public function save(User $actor, ?Receipt $receipt, array $data, bool $send): Receipt
    {
        return DB::transaction(function () use ($actor, $receipt, $data, $send) {
            if ($receipt !== null) {
                $receipt = Receipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
                // Kiểm cả vựa hiện tại của phiếu, không chỉ vựa gửi lên: người ngoài phạm vi không được kéo phiếu về vựa của mình.
                CrmAccess::assertStall($actor, $receipt->stall_id);
                if (! $receipt->status->isEditable()) {
                    throw DomainException::conflict(
                        'Vựa đã nhận hàng nên không sửa toàn bộ phiếu được nữa. Tải lại trang để xem trạng thái mới.',
                        'RECEIPT_NOT_EDITABLE',
                    );
                }
            }

            $stall = Stall::query()->findOrFail((int) $data['stall_id']);
            CrmAccess::assertStall($actor, $stall->id);
            if (! $stall->is_active) {
                throw ValidationException::withMessages(['stall_id' => 'Vựa này đã ngừng, không lập phiếu nhập được.']);
            }

            // Phiếu đã gửi thì vựa đang thấy: sửa cũng phải đủ dòng và đủ số lượng như lúc gửi.
            $strict = $send || $receipt?->status === ReceiptStatus::Waiting;
            $lines = $this->normalizeLines($actor, array_values($data['lines'] ?? []), $strict);
            $isNew = $receipt === null;
            $date = CarbonImmutable::parse($data['receipt_date'], MarketTime::tz())->startOfDay();

            if ($isNew) {
                $receipt = Receipt::create([
                    'code' => self::nextCode($date),
                    'stall_id' => $stall->id,
                    'status' => ReceiptStatus::Draft,
                    'receipt_date' => $date->toDateString(),
                    'note' => $data['note'] ?? null,
                    'created_by' => $actor->id,
                ]);
            } else {
                $receipt->forceFill([
                    'stall_id' => $stall->id,
                    'receipt_date' => $date->toDateString(),
                    'note' => $data['note'] ?? null,
                ]);
                if ($receipt->status === ReceiptStatus::Waiting) {
                    // App của vựa so số này để biết phiếu đã đổi từ lúc vựa mở.
                    $receipt->revision++;
                }
                $receipt->save();
            }

            $this->syncLines($receipt, $lines);

            if ($isNew) {
                $this->history($receipt, $actor, 'receipt.created', 'status', 'Tạo phiếu, '.count($lines).' dòng hàng', null, 'Lưu nháp');
            } else {
                $this->history($receipt, $actor, 'receipt.updated', 'qty', 'Sửa phiếu, '.count($lines).' dòng hàng');
            }

            if ($send && $receipt->status === ReceiptStatus::Draft) {
                $receipt->forceFill(['status' => ReceiptStatus::Waiting, 'sent_at' => now()])->save();
                $this->history($receipt, $actor, 'receipt.sent', 'status', 'Gửi phiếu cho vựa', 'Lưu nháp', 'Chờ vựa nhận hàng');
                Notifier::stall($stall->id, 'receipt.new', 'Có phiếu nhập hàng mới',
                    sprintf('%s, %d dòng hàng, chờ vựa nhận.', $receipt->code, count($lines)),
                    ['receipt_id' => $receipt->id]);
            }

            return $receipt;
        });
    }

    /** Mã phiếu theo ngày nhập, ví dụ PN-081226-04. */
    public static function nextCode(CarbonImmutable $date): string
    {
        $prefix = 'PN-'.$date->format('dmy').'-';
        $max = 0;
        foreach (Receipt::query()->where('code', 'like', $prefix.'%')->lockForUpdate()->pluck('code') as $code) {
            if (preg_match('/^(\d+)/', substr((string) $code, strlen($prefix)), $m) === 1) {
                $max = max($max, (int) $m[1]);
            }
        }

        return sprintf('%s%02d', $prefix, $max + 1);
    }

    /**
     * @param  array<int, array<string, mixed>>  $input
     * @return array<int, array<string, mixed>>
     */
    private function normalizeLines(User $actor, array $input, bool $send): array
    {
        if ($send && $input === []) {
            throw ValidationException::withMessages(['lines' => 'Phiếu cần ít nhất một dòng hàng mới gửi được.']);
        }

        $products = Product::query()->with('packagings')->whereIn('id', array_column($input, 'product_id'))->get()->keyBy('id');
        $suppliers = Supplier::query()->whereIn('id', array_column($input, 'supplier_id'))->get()->keyBy('id');
        $seesCost = CrmAccess::seesCost($actor);
        $errors = [];
        $seen = [];
        $lines = [];

        foreach ($input as $i => $row) {
            $product = $products->get((int) ($row['product_id'] ?? 0));
            $supplier = $suppliers->get((int) ($row['supplier_id'] ?? 0));
            $packaging = $product?->packagings->firstWhere('id', (int) ($row['packaging_id'] ?? 0));

            if ($product === null) {
                $errors["lines.$i.product_id"] = 'Chọn sản phẩm.';

                continue;
            }
            if ($supplier === null) {
                $errors["lines.$i.supplier_id"] = 'Chọn nhà cung cấp.';
            }
            if ($packaging === null) {
                $errors["lines.$i.packaging_id"] = 'Chọn quy cách.';
            }

            $pair = $product->id.'|'.($supplier->id ?? 0);
            if ($supplier !== null && isset($seen[$pair])) {
                $errors["lines.$i.product_id"] = sprintf(
                    '%s của %s đã có ở dòng %d. Mỗi cặp sản phẩm và nhà cung cấp chỉ nhập một dòng: gộp số lượng vào dòng %d hoặc đổi nhà cung cấp.',
                    $product->name, $supplier->name, $seen[$pair], $seen[$pair],
                );
            }
            $seen[$pair] ??= $i + 1;

            $factor = Qty::milli($row['unit_base_qty'] ?? ($packaging === null ? 0 : $packaging->base_qty / Qty::SCALE));
            if ($factor <= 0) {
                $errors["lines.$i.unit_base_qty"] = 'Hệ số phải lớn hơn 0.';
            }

            $qty = Qty::milli($row['expected_qty'] ?? 0);
            if ($qty < 0 || ($send && $qty <= 0)) {
                $errors["lines.$i.expected_qty"] = 'Nhập số lượng nhập, lớn hơn 0.';
            }

            $lines[] = [
                'id' => isset($row['id']) ? (int) $row['id'] : null,
                'product_id' => $product->id,
                'supplier_id' => $supplier?->id,
                'packaging_id' => $packaging?->id,
                'packaging_label' => $packaging->label ?? '',
                'unit_name' => $packaging->unit_name ?? $product->base_unit,
                'unit_base_qty' => $factor,
                'expected_qty' => max($qty, 0),
                'default_sale_price' => self::price($row['default_sale_price'] ?? null),
                'bao_price' => self::price($row['bao_price'] ?? null),
                // Người không có quyền giá vốn thì giữ nguyên giá vốn đang có của dòng.
                'cost_price' => $seesCost ? self::price($row['cost_price'] ?? null) : false,
                'note' => isset($row['note']) && trim((string) $row['note']) !== '' ? trim((string) $row['note']) : null,
                'sort_order' => $i,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $lines;
    }

    private static function price(mixed $value): ?int
    {
        return $value === null || $value === '' || (int) $value <= 0 ? null : (int) $value;
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function syncLines(Receipt $receipt, array $lines): void
    {
        $existing = $receipt->lines()->get()->keyBy('id');
        $keep = [];

        // Xóa trước các dòng bị bỏ để không đụng ràng buộc một dòng cho mỗi cặp sản phẩm và nhà cung cấp.
        foreach ($lines as $line) {
            if ($line['id'] !== null && $existing->has($line['id'])) {
                $keep[] = $line['id'];
            }
        }
        ReceiptLine::query()->where('receipt_id', $receipt->id)->whereNotIn('id', $keep)->delete();

        foreach ($lines as $line) {
            $id = $line['id'];
            unset($line['id']);
            if ($line['cost_price'] === false) {
                unset($line['cost_price']);
            }

            /** @var ReceiptLine|null $model */
            $model = $id !== null ? $existing->get($id) : null;
            if ($model !== null) {
                // Đổi chỗ tạm để hai dòng hoán đổi nhà cung cấp cho nhau không vướng ràng buộc.
                $model->forceFill(['supplier_id' => null])->saveQuietly();
            }
        }

        foreach ($lines as $line) {
            $id = $line['id'];
            unset($line['id']);
            if ($line['cost_price'] === false) {
                unset($line['cost_price']);
            }

            /** @var ReceiptLine|null $model */
            $model = $id !== null ? $existing->get($id) : null;
            if ($model !== null) {
                $model->forceFill($line)->save();
            } else {
                ReceiptLine::create(['receipt_id' => $receipt->id] + $line);
            }
        }
    }

    public function cancel(User $actor, Receipt $receipt, ?string $reason): Receipt
    {
        return DB::transaction(function () use ($actor, $receipt, $reason) {
            $receipt = $this->lock($actor, $receipt);
            if (! $receipt->status->isEditable()) {
                throw DomainException::conflict('Chỉ hủy được phiếu Lưu nháp hoặc Chờ vựa nhận hàng.', 'RECEIPT_NOT_CANCELLABLE');
            }

            $before = $receipt->status;
            $receipt->forceFill([
                'status' => ReceiptStatus::Cancelled,
                'status_before_cancel' => $before->value,
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'cancel_reason' => $reason,
                'revision' => $receipt->revision + 1,
            ])->save();

            $this->history($receipt, $actor, 'receipt.cancelled', 'status',
                'Hủy phiếu'.($reason === null ? '' : ': '.$reason), $before->crmLabel(), 'Hủy');

            return $receipt;
        });
    }

    /**
     * Nhận hàng thay vựa. Ghi nhận như vựa tự nhận: tồn tăng ngay theo số thực nhận.
     *
     * @param  array<int, array{line_id: int, received_qty: int|float|string}>  $lines
     */
    public function receiveOnBehalf(User $actor, Receipt $receipt, array $lines, ?string $note): Receipt
    {
        CrmAccess::assertStall($actor, $receipt->stall_id);

        return $this->receipts->receive($receipt->stall, $actor, $receipt->id, $lines, null, true, $note);
    }

    /**
     * Xác nhận phiếu thiếu hàng: phiếu sang Đã nhận hàng. Số thực nhận không sửa ở đây.
     * Kèm theo có thể xóa các dòng không về hàng.
     *
     * @param  array<int, int>  $deleteLineIds
     */
    public function confirmShort(User $actor, Receipt $receipt, array $deleteLineIds = []): Receipt
    {
        return DB::transaction(function () use ($actor, $receipt, $deleteLineIds) {
            $receipt = $this->lock($actor, $receipt);
            if ($receipt->status !== ReceiptStatus::Short) {
                throw DomainException::conflict('Phiếu không ở trạng thái Nhận thiếu hàng.', 'RECEIPT_NOT_SHORT');
            }

            foreach ($deleteLineIds as $lineId) {
                $this->removeEmptyLine($actor, $receipt, (int) $lineId);
            }

            $receipt->forceFill([
                'status' => ReceiptStatus::Received,
                'short_confirmed_at' => now(),
                'short_confirmed_by' => $actor->id,
            ])->save();

            $this->history($receipt, $actor, 'receipt.short_confirmed', 'status', 'Xác nhận phiếu thiếu hàng', 'Nhận thiếu hàng', 'Đã nhận hàng');

            return $receipt;
        });
    }

    /**
     * Lập phiếu mới cho phần hàng vựa nhận dư so với phiếu gốc.
     *
     * Hàng đã nằm ở vựa từ lúc nhận phiếu gốc nên phiếu mới không qua bước chờ nhận: mang ngày phiếu và ngày nhận
     * của phiếu gốc, vào kho ngay trong ca đang mở. Giá cho lái để trống cho vựa tự về, giá vốn thương lái nhập sau.
     *
     * @param  array<int, int>  $lineIds  Các dòng nhận dư đưa vào phiếu mới.
     */
    public function createOverReceipt(User $actor, Receipt $receipt, array $lineIds): Receipt
    {
        CrmAccess::assertStall($actor, $receipt->stall_id);

        return DB::transaction(function () use ($actor, $receipt, $lineIds) {
            // Khóa ca trước rồi mới khóa phiếu, cùng thứ tự với lúc vựa nhận hàng.
            $shift = $this->shifts->current($receipt->stall, lock: true);
            $parent = $this->lock($actor, $receipt);
            $over = $this->pendingOver($parent, $lineIds);
            $lots = Lot::query()->where('receipt_id', $parent->id)->get()->keyBy('receipt_line_id');
            $now = now();

            $child = Receipt::create([
                'code' => self::nextCode(CarbonImmutable::instance($parent->receipt_date)),
                'stall_id' => $parent->stall_id,
                'parent_id' => $parent->id,
                'status' => ReceiptStatus::Received,
                'receipt_date' => $parent->receipt_date->toDateString(),
                'note' => 'Phần hàng nhận dư của phiếu '.$parent->code,
                'created_by' => $actor->id,
                'sent_at' => $now,
                'received_at' => $parent->received_at,
                'received_by' => $parent->received_by,
                'received_on_behalf' => $parent->received_on_behalf,
                // Vựa vừa mới có phiếu để về giá nên hạn tính từ hôm nay, không tính từ ngày nhận của phiếu gốc.
                'bao_price_due_at' => ReceiptService::baoDueAt($now),
            ]);

            foreach ($over->values() as $i => $line) {
                $copy = ReceiptLine::create([
                    'receipt_id' => $child->id,
                    'product_id' => $line->product_id,
                    'supplier_id' => $line->supplier_id,
                    'packaging_id' => $line->packaging_id,
                    'packaging_label' => $line->packaging_label,
                    'unit_name' => $line->unit_name,
                    'unit_base_qty' => $line->unit_base_qty,
                    'expected_qty' => $line->over_qty,
                    'received_qty' => $line->over_qty,
                    // Giá bán mặc định đang áp dụng ở lô gốc, vựa có thể đã đổi sau khi nhận.
                    'default_sale_price' => $lots->get($line->id)->default_sale_price ?? $line->default_sale_price,
                    'sort_order' => $i,
                ]);
                $copy->setRelation('product', $line->product);
                $this->receipts->stockIn($child, $copy, $shift, $actor, $parent->received_at ?? $now);

                $line->forceFill([
                    'over_resolved_at' => $now,
                    'over_resolved_by' => $actor->id,
                    'over_receipt_id' => $child->id,
                ])->save();

                $this->history($parent, $actor, 'receipt.over_receipt_created', 'qty',
                    'Lập phiếu '.$child->code.' cho phần nhận dư của '.$line->product->name,
                    'Dư '.self::num($line->over_qty).' '.$line->unit_name, $child->code, $line->product->name);
            }

            $text = $over->map(ReceiptService::overText(...))->implode(', ');
            $this->history($child, $actor, 'receipt.created', 'status',
                'Lập phiếu từ phần nhận dư của '.$parent->code.', hàng vào kho ngay: '.$text, null, 'Đã nhận hàng');
            Notifier::stall($child->stall_id, 'receipt.over_created', 'Có phiếu cho phần hàng nhận dư',
                sprintf('%s, phần dư của %s: %s. Hàng đã vào kho, vựa về giá cho lái cho phiếu này.', $child->code, $parent->code, $text),
                ['receipt_id' => $child->id]);

            return $child;
        });
    }

    /**
     * Bỏ qua phần nhận dư: vựa gõ nhầm số hoặc đã trả lại hàng dư. Kho không đổi, vựa nhận thông báo kèm lý do.
     *
     * @param  array<int, int>  $lineIds
     */
    public function dismissOver(User $actor, Receipt $receipt, array $lineIds, string $reason): Receipt
    {
        return DB::transaction(function () use ($actor, $receipt, $lineIds, $reason) {
            $receipt = $this->lock($actor, $receipt);
            $over = $this->pendingOver($receipt, $lineIds);

            foreach ($over as $line) {
                $line->forceFill(['over_resolved_at' => now(), 'over_resolved_by' => $actor->id])->save();
                $this->history($receipt, $actor, 'receipt.over_dismissed', 'qty',
                    'Bỏ qua phần nhận dư của '.$line->product->name.': '.$reason,
                    'Dư '.self::num($line->over_qty).' '.$line->unit_name, 'Không nhập kho', $line->product->name);
            }

            Notifier::stall($receipt->stall_id, 'receipt.over_dismissed', 'Phần hàng nhận dư không nhập kho',
                sprintf('%s: %s. Lý do: %s', $receipt->code, $over->map(ReceiptService::overText(...))->implode(', '), $reason),
                ['receipt_id' => $receipt->id]);

            return $receipt;
        });
    }

    /**
     * Các dòng nhận dư chưa xử lý trong số các dòng được chọn; có dòng không hợp lệ thì từ chối cả lượt.
     *
     * @param  array<int, int>  $lineIds
     * @return Collection<int, ReceiptLine>
     */
    private function pendingOver(Receipt $receipt, array $lineIds): Collection
    {
        if (! $receipt->status->isPricing()) {
            throw DomainException::conflict('Chỉ xử lý phần nhận dư khi phiếu đã nhận và chưa hoàn tất.', 'RECEIPT_NOT_PRICING');
        }

        $ids = array_values(array_unique(array_map(intval(...), $lineIds)));
        $lines = $receipt->lines()->with('product')->whereIn('id', $ids)->get()
            ->filter(fn (ReceiptLine $l): bool => $l->isOverPending());

        if ($ids === [] || $lines->count() !== count($ids)) {
            throw DomainException::conflict(
                'Có dòng không nhận dư hoặc phần dư đã xử lý rồi. Tải lại trang để xem số mới.',
                'RECEIPT_OVER_RESOLVED',
            );
        }

        return $lines;
    }

    /** Xóa một dòng không về hàng (thực nhận bằng 0) để dòng đó không chặn việc hoàn tất. */
    public function deleteLine(User $actor, Receipt $receipt, int $lineId): void
    {
        DB::transaction(function () use ($actor, $receipt, $lineId) {
            $receipt = $this->lock($actor, $receipt);
            if (! $receipt->status->isPricing()) {
                throw DomainException::conflict('Chỉ xóa dòng không về hàng khi phiếu đã nhận và chưa hoàn tất.', 'RECEIPT_NOT_PRICING');
            }
            $this->removeEmptyLine($actor, $receipt, $lineId);
        });
    }

    private function removeEmptyLine(User $actor, Receipt $receipt, int $lineId): void
    {
        $line = ReceiptLine::query()->where('receipt_id', $receipt->id)->with('product')->find($lineId);
        if ($line === null) {
            throw DomainException::invalid('Dòng này không thuộc phiếu.', 'RECEIPT_LINE_NOT_FOUND');
        }
        if ($line->received_qty !== 0) {
            throw DomainException::conflict('Chỉ xóa được dòng không về hàng, tức thực nhận bằng 0.', 'RECEIPT_LINE_HAS_STOCK');
        }
        if (ReceiptLine::query()->where('receipt_id', $receipt->id)->count() <= 1) {
            throw DomainException::conflict('Phiếu phải còn ít nhất một dòng hàng.', 'RECEIPT_NEEDS_LINE');
        }

        $this->history($receipt, $actor, 'receipt.line_deleted', 'qty', 'Xóa dòng '.$line->product->name.' không về hàng',
            self::num($line->expected_qty).' '.$line->unit_name, 'Đã xóa');

        $line->delete();
    }

    /**
     * Nhập và sửa giá tại chỗ trên chi tiết phiếu đã nhận hàng: giá bán mặc định, giá cho lái, giá vốn.
     * Chỉ ghi những ô có gửi lên và khác giá đang có.
     *
     * @param  array<int, array{line_id: int, default_sale_price?: int|null, bao_price?: int|null, cost_price?: int|null}>  $lines
     */
    public function setPrices(User $actor, Receipt $receipt, array $lines): Receipt
    {
        return DB::transaction(function () use ($actor, $receipt, $lines) {
            $receipt = $this->lock($actor, $receipt);
            if (! $receipt->status->isPricing()) {
                throw DomainException::conflict(
                    $receipt->status === ReceiptStatus::Completed
                        ? 'Phiếu đã hoàn tất, không sửa giá được nữa.'
                        : 'Phiếu chưa nhận hàng: sửa giá trong màn Sửa phiếu.',
                    'RECEIPT_NOT_PRICING',
                );
            }

            $lots = Lot::query()->where('receipt_id', $receipt->id)->lockForUpdate()->with(['product', 'supplier', 'line'])->get()->keyBy('receipt_line_id');
            $stallSetters = User::query()->whereIn('id', $lots->pluck('bao_price_set_by')->filter())->get()->keyBy('id');
            // Các lô mà vựa đã từng tự về giá cho lái; chỉ tra khi có dòng đổi giá cho lái.
            $pricedByStall = null;
            $paid = [];

            foreach ($lines as $row) {
                /** @var Lot|null $lot */
                $lot = $lots->get((int) $row['line_id']);
                if ($lot === null) {
                    throw DomainException::invalid('Dòng không về hàng nên không nhập giá.', 'RECEIPT_LINE_NOT_RECEIVED', ['line_id' => (int) $row['line_id']]);
                }
                $name = $lot->product->name;

                if (array_key_exists('default_sale_price', $row) && self::price($row['default_sale_price']) !== null) {
                    $price = (int) $row['default_sale_price'];
                    if ($price !== $lot->default_sale_price) {
                        if ($lot->remaining_qty <= 0) {
                            throw DomainException::conflict($name.': lô đã hết hàng nên không đổi giá bán mặc định.', 'LOT_EMPTY');
                        }
                        $this->history($receipt, $actor, 'receipt.default_price_changed', 'default', 'Đổi giá bán mặc định '.$name.' thay vựa',
                            self::money($lot->default_sale_price), self::money($price), $name);
                        Notifier::stall($receipt->stall_id, 'lot.default_price_changed', 'Thương lái đổi giá bán mặc định',
                            sprintf('%s, %s: %s thành %s. Giá mới áp dụng cho các đơn tạo sau.', $lot->productLabel(), $receipt->code, self::money($lot->default_sale_price), self::money($price)),
                            ['receipt_id' => $receipt->id, 'lot_id' => $lot->id]);
                        $lot->default_sale_price = $price;
                    }
                }

                if (array_key_exists('bao_price', $row) && self::price($row['bao_price']) !== null) {
                    $price = (int) $row['bao_price'];
                    if ($price !== $lot->bao_price) {
                        // "Giá cho lái mà vựa đã nhập" (plan 6.4): vựa đã từng tự về giá cho lái ở dòng này.
                        // Thương lái sửa lần đầu hay các lần sau đều báo cho vựa, vì con số vựa đang thấy
                        // và lợi nhuận của vựa đổi theo mỗi lần sửa. Dòng chỉ có thương lái nhập thì không báo.
                        $byStall = $lot->bao_price !== null && (
                            ($stallSetters->get($lot->bao_price_set_by)?->isStallStaff() ?? false)
                            || in_array($lot->id, $pricedByStall ??= self::lotsPricedByStall($receipt), true)
                        );
                        $this->history($receipt, $actor, $lot->bao_price === null ? 'receipt.bao_price_entered' : 'receipt.bao_price_changed', 'bao',
                            ($lot->bao_price === null ? 'Về giá cho lái ' : 'Sửa giá cho lái ').$name.($byStall ? ', đã báo cho vựa' : ''),
                            self::money($lot->bao_price), self::money($price), $name);
                        if ($byStall) {
                            Notifier::stall($receipt->stall_id, 'receipt.bao_price_changed', 'Thương lái sửa giá cho lái',
                                sprintf('%s, %s: %s thành %s.', $lot->productLabel(), $receipt->code, self::money($lot->bao_price), self::money($price)),
                                ['receipt_id' => $receipt->id, 'lot_id' => $lot->id]);
                        }
                        $lot->forceFill(['bao_price' => $price, 'bao_price_set_at' => now(), 'bao_price_set_by' => $actor->id]);
                    }
                }

                if (array_key_exists('cost_price', $row) && self::price($row['cost_price']) !== null) {
                    // Kiểm quyền trước khi so với giá đang lưu: nếu chỉ báo lỗi khi giá gửi lên khác giá
                    // đang lưu thì người không có quyền thử lần lượt các giá là dò ra được giá vốn.
                    if (! CrmAccess::seesCost($actor)) {
                        throw DomainException::forbidden('Tài khoản của bạn không có quyền nhập giá vốn.', 'COST_PRICE_FORBIDDEN');
                    }
                    $price = (int) $row['cost_price'];
                    if ($price !== $lot->cost_price) {
                        $paid[$lot->supplier_id ?? 0] ??= PayableService::isPaid($receipt->id, $lot->supplier_id);
                        if ($paid[$lot->supplier_id ?? 0]) {
                            throw DomainException::conflict(
                                $name.': khoản nhà cung cấp đã đánh dấu trả nên giá vốn bị khóa. Bỏ đánh dấu trước khi sửa.',
                                'COST_PRICE_LOCKED',
                            );
                        }
                        $this->history($receipt, $actor, $lot->cost_price === null ? 'receipt.cost_price_entered' : 'receipt.cost_price_changed', 'cost',
                            ($lot->cost_price === null ? 'Nhập giá vốn ' : 'Sửa giá vốn ').$name,
                            self::money($lot->cost_price), self::money($price), $name);
                        $lot->cost_price = $price;
                    }
                }

                if ($lot->isDirty()) {
                    $lot->save();
                    $lot->line?->forceFill([
                        'default_sale_price' => $lot->default_sale_price,
                        'bao_price' => $lot->bao_price,
                        'cost_price' => $lot->cost_price,
                    ])->save();
                }
            }

            return $receipt;
        });
    }

    /** Hoàn tất phiếu: bước cuối, sau đó không sửa giá. Tồn của các lô vẫn điều chỉnh được (AdjustmentService). */
    public function complete(User $actor, Receipt $receipt): Receipt
    {
        return DB::transaction(function () use ($actor, $receipt) {
            $receipt = $this->lock($actor, $receipt);

            if ($receipt->status === ReceiptStatus::Short) {
                throw DomainException::conflict('Phiếu đang Nhận thiếu hàng. Xác nhận phiếu thiếu hàng trước khi hoàn tất.', 'RECEIPT_SHORT_UNCONFIRMED');
            }
            if ($receipt->status !== ReceiptStatus::Received) {
                throw DomainException::conflict('Chỉ hoàn tất được phiếu Đã nhận hàng.', 'RECEIPT_NOT_RECEIVED');
            }

            $lines = $receipt->lines()->with('product')->get();
            $empty = $lines->filter(fn (ReceiptLine $l): bool => $l->received_qty === 0);
            if ($empty->isNotEmpty()) {
                throw DomainException::invalid(
                    'Còn dòng không về hàng: '.$empty->map(fn (ReceiptLine $l): string => $l->product->name)->implode(', ').'. Xóa các dòng này khỏi phiếu rồi hoàn tất.',
                    'RECEIPT_HAS_EMPTY_LINES',
                );
            }

            $over = $lines->filter(fn (ReceiptLine $l): bool => $l->isOverPending());
            if ($over->isNotEmpty()) {
                throw DomainException::invalid(
                    'Còn phần nhận dư chưa xử lý: '.$over->map(ReceiptService::overText(...))->implode(', ').'. Lập phiếu cho phần dư hoặc bỏ qua rồi hoàn tất.',
                    'RECEIPT_OVER_UNRESOLVED',
                );
            }

            $missing = $lines->filter(fn (ReceiptLine $l): bool => $l->bao_price === null || $l->cost_price === null);
            if ($missing->isNotEmpty()) {
                throw DomainException::invalid(
                    'Còn '.$missing->count().' dòng chưa đủ giá cho lái và giá vốn: '.$missing->map(fn (ReceiptLine $l): string => $l->product->name)->implode(', ').'.',
                    'RECEIPT_MISSING_PRICES',
                );
            }

            $receipt->forceFill(['status' => ReceiptStatus::Completed, 'completed_at' => now(), 'completed_by' => $actor->id])->save();
            $this->history($receipt, $actor, 'receipt.completed', 'status', 'Hoàn tất phiếu', 'Đã nhận hàng', 'Hoàn tất');

            return $receipt;
        });
    }

    /**
     * Xác nhận vựa đã trả tiền lấy hàng của phiếu. Chỉ đánh dấu: không ghi số tiền, không đổi sổ hay lợi nhuận nào.
     * Phiếu phải đủ giá cho lái, vì chưa có giá thì chưa biết vựa phải trả bao nhiêu.
     */
    public function markStallPaid(User $actor, Receipt $receipt): Receipt
    {
        return DB::transaction(function () use ($actor, $receipt) {
            $receipt = $this->lock($actor, $receipt);

            if ($receipt->stall_paid_at !== null) {
                throw DomainException::conflict('Phiếu này đã được xác nhận thanh toán. Tải lại trang để xem.', 'RECEIPT_ALREADY_STALL_PAID');
            }
            if (! $receipt->hasAllBaoPrices()) {
                throw DomainException::conflict('Phiếu chưa đủ giá cho lái nên chưa xác nhận thanh toán được.', 'RECEIPT_MISSING_BAO_PRICE');
            }

            $receipt->forceFill(['stall_paid_at' => now(), 'stall_paid_by' => $actor->id])->save();
            $this->history($receipt, $actor, 'receipt.stall_paid', 'status', 'Xác nhận vựa đã thanh toán tiền lấy hàng', 'Chưa thanh toán', 'Đã thanh toán');

            return $receipt;
        });
    }

    /** Bỏ xác nhận khi bấm nhầm phiếu. */
    public function unmarkStallPaid(User $actor, Receipt $receipt): Receipt
    {
        return DB::transaction(function () use ($actor, $receipt) {
            $receipt = $this->lock($actor, $receipt);

            if ($receipt->stall_paid_at === null) {
                throw DomainException::conflict('Phiếu này chưa được xác nhận thanh toán. Tải lại trang để xem.', 'RECEIPT_NOT_STALL_PAID');
            }

            $receipt->forceFill(['stall_paid_at' => null, 'stall_paid_by' => null])->save();
            $this->history($receipt, $actor, 'receipt.stall_unpaid', 'status', 'Bỏ xác nhận vựa đã thanh toán', 'Đã thanh toán', 'Chưa thanh toán');

            return $receipt;
        });
    }

    /**
     * Mã các lô của phiếu mà vựa đã từng tự về giá cho lái, đọc từ nhật ký `receipt.bao_prices_saved`
     * (ReceiptService ghi mỗi lần vựa lưu giá cho lái, kèm từng lô đã đổi).
     *
     * @return array<int, int>
     */
    private static function lotsPricedByStall(Receipt $receipt): array
    {
        return ActivityLog::query()
            ->where('action', 'receipt.bao_prices_saved')
            ->where('subject_type', $receipt->getTable())
            ->where('subject_id', $receipt->id)
            ->get()
            ->flatMap(fn (ActivityLog $log): array => array_column((array) ($log->properties['changes'] ?? []), 'lot_id'))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function lock(User $actor, Receipt $receipt): Receipt
    {
        $locked = Receipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
        CrmAccess::assertStall($actor, $locked->stall_id);

        return $locked;
    }

    /** Ghi một dòng lịch sử thay đổi của phiếu, cũng là một dòng nhật ký thao tác. */
    private function history(
        Receipt $receipt,
        User $actor,
        string $action,
        string $kind,
        string $text,
        ?string $before = null,
        ?string $after = null,
        ?string $item = null,
    ): void {
        Activity::log(
            $receipt->stall_id, $actor, $action, $receipt,
            ['kind' => $kind, 'text' => $text],
            $receipt->code.($item === null ? '' : ', '.$item),
            $before, $after,
        );
    }

    private static function money(?int $value): string
    {
        return $value === null ? 'chưa có' : number_format($value, 0, ',', '.').'đ';
    }

    private static function num(int $milli): string
    {
        return rtrim(rtrim(number_format($milli / Qty::SCALE, 3, ',', '.'), '0'), ',');
    }
}
