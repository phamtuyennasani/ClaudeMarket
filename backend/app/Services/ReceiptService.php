<?php

namespace App\Services;

use App\Enums\ReceiptStatus;
use App\Enums\StockMovementType;
use App\Exceptions\DomainException;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\Shift;
use App\Models\Stall;
use App\Models\User;
use App\Support\MarketSettings;
use App\Support\MarketTime;
use App\Support\Qty;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReceiptService
{
    public function __construct(
        private readonly ShiftService $shifts,
        private readonly StockService $stock,
    ) {}

    /**
     * Vựa cập nhật đã nhận hàng một lần cho cả phiếu. Tồn tăng ngay theo số thực nhận;
     * nhận nhiều hơn phiếu thì tồn vẫn tính bằng số trên phiếu, phần dư ghi riêng ở `over_qty` chờ thương lái
     * lập phiếu mới (ReceiptAdminService::createOverReceipt). Sau đó vựa không sửa lại được.
     *
     * $revision là số phiên bản phiếu lúc vựa mở màn kiểm hàng: thương lái sửa phiếu sau đó thì không ghi nhận.
     * $onBehalf bật khi thương lái nhận hàng thay vựa trên CRM.
     * $note là ghi chú của người nhận cho cả phiếu, tách khỏi ghi chú của thương lái lúc lập phiếu.
     *
     * @param  array<int, array{line_id: int, received_qty: int|float|string, default_sale_price?: int|null, note?: string|null}>  $lines
     */
    public function receive(
        Stall $stall,
        User $user,
        int $receiptId,
        array $lines,
        ?int $revision = null,
        bool $onBehalf = false,
        ?string $note = null,
    ): Receipt {
        return DB::transaction(function () use ($stall, $user, $receiptId, $lines, $revision, $onBehalf, $note) {
            $shift = $this->shifts->current($stall, lock: true);
            $receipt = $this->lockReceipt($stall, $receiptId, hideDraft: ! $onBehalf);

            if ($receipt->status === ReceiptStatus::Cancelled) {
                throw DomainException::conflict('Thương lái đã hủy phiếu này.', 'RECEIPT_CANCELLED');
            }

            if ($receipt->status !== ReceiptStatus::Waiting) {
                throw DomainException::conflict('Phiếu này không còn ở trạng thái chờ nhận hàng.', 'RECEIPT_NOT_WAITING', [
                    'status' => $receipt->status->value,
                ]);
            }

            if ($revision !== null && $revision !== $receipt->revision) {
                throw DomainException::conflict(
                    'Thương lái vừa sửa phiếu này. Hãy xem lại các dòng đã đổi rồi cập nhật lại.',
                    'RECEIPT_CHANGED',
                    ['revision' => $receipt->revision],
                );
            }

            $receiptLines = $receipt->lines()->with('product')->get()->keyBy('id');
            $input = collect($lines)->keyBy(fn (array $line): int => (int) $line['line_id']);

            if ($input->keys()->diff($receiptLines->keys())->isNotEmpty()) {
                throw DomainException::invalid('Có dòng không thuộc phiếu này.', 'RECEIPT_LINE_NOT_FOUND');
            }

            $missing = $receiptLines->keys()->diff($input->keys());
            if ($missing->isNotEmpty()) {
                throw DomainException::invalid('Còn dòng chưa kiểm. Hàng không về thì nhập 0.', 'RECEIPT_LINES_INCOMPLETE', [
                    'line_ids' => $missing->values()->all(),
                ]);
            }

            $now = now();
            $short = [];
            $over = [];

            foreach ($receiptLines as $line) {
                $in = $input->get($line->id);
                $counted = max(Qty::milli($in['received_qty']), 0);
                $received = min($counted, $line->expected_qty);
                // Giá bán mặc định không bắt buộc: vựa gõ thì lấy giá vựa, không thì giữ giá đầu
                // mối nhập sẵn trên phiếu. Cả hai trống thì lô chưa có giá, lúc bán vựa nhập giá tay.
                $price = isset($in['default_sale_price']) ? (int) $in['default_sale_price'] : $line->default_sale_price;

                $line->forceFill([
                    'received_qty' => $received,
                    'over_qty' => $counted - $received,
                    'default_sale_price' => $price,
                    'stall_note' => isset($in['note']) && $in['note'] !== '' ? (string) $in['note'] : $line->stall_note,
                ])->save();

                if ($received < $line->expected_qty) {
                    $short[] = $line;
                }

                if ($line->over_qty > 0) {
                    $over[] = $line;
                }

                if ($received > 0) {
                    $this->stockIn($receipt, $line, $shift, $user, $now);
                }
            }

            $receipt->forceFill([
                'status' => $short === [] ? ReceiptStatus::Received : ReceiptStatus::Short,
                'received_at' => $now,
                'received_by' => $user->id,
                'received_on_behalf' => $onBehalf,
                'receive_note' => $note,
                'bao_price_due_at' => self::baoDueAt($now),
            ])->save();

            $overText = implode(', ', array_map(self::overText(...), $over));

            Activity::log($stall->id, $user, $onBehalf ? 'receipt.received_on_behalf' : 'receipt.received', $receipt, [
                'code' => $receipt->code,
                'short_lines' => array_map(fn (ReceiptLine $l): array => [
                    'line_id' => $l->id,
                    'expected_qty' => Qty::num($l->expected_qty),
                    'received_qty' => Qty::num($l->received_qty),
                    'note' => $l->stall_note,
                ], $short),
                'over_lines' => array_map(fn (ReceiptLine $l): array => [
                    'line_id' => $l->id,
                    'expected_qty' => Qty::num($l->expected_qty),
                    'over_qty' => Qty::num($l->over_qty),
                    'note' => $l->stall_note,
                ], $over),
            ], $receipt->code, 'Chờ vựa nhận hàng', ($short === [] ? 'Đã nhận hàng' : 'Nhận thiếu hàng, '.count($short).' dòng')
                .($over === [] ? '' : '. Nhận dư: '.$overText));

            // Ghi chú vựa gửi cho cả phiếu và cho từng dòng, kèm vào thông báo để thương lái đọc ngay. Dòng thiếu, dư
            // đứng trước: ghi chú dài thì thông báo cắt bớt phần cuối, đọc đủ ở chi tiết phiếu.
            // Nhận thay thì ghi chú cả phiếu là của thương lái, không ghi thành của vựa.
            $stallNotes = $onBehalf || $note === null || $note === '' ? [] : [$note];
            $off = [...$short, ...$over];
            foreach ([...$off, ...$receiptLines->except(array_column($off, 'id'))] as $l) {
                if ($l->stall_note !== null && $l->stall_note !== '') {
                    $stallNotes[] = $l->productLabel().': '.$l->stall_note;
                }
            }

            [$kind, $title] = match (true) {
                $short !== [] && $over !== [] => ['receipt.short', 'Vựa nhận thiếu và dư hàng'],
                $short !== [] => ['receipt.short', 'Vựa nhận thiếu hàng'],
                $over !== [] => ['receipt.over', 'Vựa nhận dư hàng'],
                default => ['receipt.received', 'Vựa đã nhận đủ hàng'],
            };

            $this->notifyWholesaler(
                $stall,
                $kind,
                $title,
                sprintf('%s, %s: %s.', $receipt->code, $stall->name, $short === []
                    ? 'nhận đủ '.$receiptLines->count().' dòng'
                    : 'thiếu '.count($short).' trên '.$receiptLines->count().' dòng, chờ xác nhận')
                    .($over === [] ? '' : ' Nhận dư so với phiếu: '.Str::limit($overText, 300).'. Phần dư chưa vào kho, chờ thương lái lập phiếu.')
                    .($stallNotes === [] ? '' : ' Ghi chú của vựa: '.Str::limit(implode('; ', $stallNotes), 300).'.'),
                ['receipt_id' => $receipt->id, 'stall_id' => $stall->id],
            );

            return $receipt;
        });
    }

    /**
     * Mở lô cho một dòng đã có số thực nhận và cộng tồn vào ca đang mở. Gọi bên trong transaction, sau khi khóa ca.
     * $receivedAt là ngày nhận của lô: phiếu lập cho phần nhận dư lấy ngày nhận của phiếu gốc.
     */
    public function stockIn(Receipt $receipt, ReceiptLine $line, Shift $shift, User $user, CarbonInterface $receivedAt): Lot
    {
        $base = Qty::toBase((int) $line->received_qty, $line->unit_base_qty);

        $lot = Lot::create([
            'code' => self::lotCode($receipt, $line),
            'stall_id' => $receipt->stall_id,
            'product_id' => $line->product_id,
            'supplier_id' => $line->supplier_id,
            // Thương lái có thể đã nhập sẵn giá cho lái và giá vốn lúc lập phiếu.
            'bao_price' => $line->bao_price,
            'bao_price_set_at' => $line->bao_price === null ? null : $receivedAt,
            'cost_price' => $line->cost_price,
            'receipt_id' => $receipt->id,
            'receipt_line_id' => $line->id,
            'packaging_id' => $line->packaging_id,
            'packaging_label' => $line->packaging_label,
            'unit_name' => $line->unit_name,
            'unit_base_qty' => $line->unit_base_qty,
            'received_at' => $receivedAt,
            'received_qty' => $base,
            'remaining_qty' => 0,
            'default_sale_price' => $line->default_sale_price,
        ]);
        $lot->setRelation('product', $line->product);

        $this->stock->adjust($lot, $base, StockMovementType::Receive, $shift, $user, $receipt);

        return $lot;
    }

    /** Hạn vựa về giá cho lái, tính từ lúc hàng vào kho. */
    public static function baoDueAt(CarbonInterface $from): CarbonInterface
    {
        return MarketTime::local($from)->addDays(MarketSettings::int('bao_due_days'))->endOfDay()->utc();
    }

    /** "Su su (Vườn rau Đà Lạt) dư 5 bịch", dùng trong thông báo và lịch sử. Cần nạp sẵn product. */
    public static function overText(ReceiptLine $line): string
    {
        return sprintf('%s dư %s %s', $line->productLabel(),
            rtrim(rtrim(number_format((int) $line->over_qty / Qty::SCALE, 3, ',', '.'), '0'), ','), $line->unit_name);
    }

    /**
     * Vựa về giá cho thương lái theo quy cách nhập. Dòng thương lái đã chốt thì bị khóa.
     *
     * @param  array<int, array{line_id: int, bao_price: int}>  $lines
     */
    public function saveBaoPrices(Stall $stall, User $user, int $receiptId, array $lines): Receipt
    {
        return DB::transaction(function () use ($stall, $user, $receiptId, $lines) {
            $receipt = $this->lockReceipt($stall, $receiptId);

            if (! in_array($receipt->status, [ReceiptStatus::Short, ReceiptStatus::Received], true)) {
                throw DomainException::conflict(
                    in_array($receipt->status, [ReceiptStatus::Draft, ReceiptStatus::Waiting], true)
                        ? 'Phiếu chưa nhận hàng nên chưa về giá cho lái được.'
                        : 'Phiếu đã đóng, giá cho lái chỉ thương lái sửa.',
                    'RECEIPT_BAO_PRICE_CLOSED',
                    ['status' => $receipt->status->value],
                );
            }

            $lots = Lot::query()
                ->where('receipt_id', $receipt->id)
                ->lockForUpdate()
                ->with('product')
                ->get()
                ->keyBy('receipt_line_id');

            $changes = [];

            foreach ($lines as $line) {
                $lot = $lots->get((int) $line['line_id']);

                if ($lot === null) {
                    throw DomainException::invalid('Có dòng không thuộc phiếu này hoặc hàng không về.', 'RECEIPT_LINE_NOT_FOUND', [
                        'line_id' => (int) $line['line_id'],
                    ]);
                }

                $price = (int) $line['bao_price'];

                if ($lot->bao_price === $price) {
                    continue;
                }

                if ($lot->isBaoPriceLocked()) {
                    throw DomainException::conflict(
                        sprintf('%s: thương lái đã nhập giá vốn nên giá cho lái bị khóa, chỉ thương lái sửa.', $lot->productLabel()),
                        'BAO_PRICE_LOCKED',
                        ['line_id' => (int) $line['line_id']],
                    );
                }

                $changes[] = [
                    'lot_id' => $lot->id,
                    'line_id' => $lot->receipt_line_id,
                    'product' => $lot->product->name,
                    'before' => $lot->bao_price,
                    'after' => $price,
                ];
                ReceiptLine::query()->whereKey($lot->receipt_line_id)->update(['bao_price' => $price]);

                $lot->forceFill([
                    'bao_price' => $price,
                    'bao_price_set_at' => now(),
                    'bao_price_set_by' => $user->id,
                ])->save();
            }

            if ($changes !== []) {
                Activity::log(
                    $stall->id, $user, 'receipt.bao_prices_saved', $receipt,
                    ['code' => $receipt->code, 'changes' => $changes],
                    $receipt->code.', '.count($changes).' dòng',
                    null,
                    'Về giá cho lái '.count($changes).' dòng',
                );

                $left = $lots->filter(fn (Lot $lot): bool => $lot->bao_price === null)->count();

                $this->notifyWholesaler(
                    $stall,
                    'receipt.bao_prices',
                    'Vựa đã về giá cho lái',
                    sprintf('%s, %s: nhập %d dòng, %s.', $receipt->code, $stall->name, count($changes), $left === 0 ? 'đã đủ giá cho lái' : 'còn '.$left.' dòng chưa có'),
                    ['receipt_id' => $receipt->id, 'stall_id' => $stall->id],
                );
            }

            return $receipt;
        });
    }

    private function lockReceipt(Stall $stall, int $receiptId, bool $hideDraft = true): Receipt
    {
        $receipt = Receipt::query()->where('stall_id', $stall->id)->whereKey($receiptId)->lockForUpdate()->first();

        // Phiếu nháp chưa gửi thì với vựa coi như chưa có, giống lúc xem phiếu.
        if ($receipt === null || ($hideDraft && $receipt->status === ReceiptStatus::Draft)) {
            throw new DomainException('Không tìm thấy phiếu nhập này.', 'RECEIPT_NOT_FOUND', 404);
        }

        return $receipt;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function notifyWholesaler(Stall $stall, string $kind, string $title, string $body, array $data): void
    {
        Notifier::wholesaler($stall->id, $kind, $title, $body, $data);
    }

    /** Mã lô theo mã phiếu và thứ tự dòng, ví dụ PN-071226-03 dòng 2 thành L071226-03-02. */
    public static function lotCode(Receipt $receipt, ReceiptLine $line): string
    {
        $position = ReceiptLine::query()
            ->where('receipt_id', $receipt->id)
            ->where(fn ($q) => $q->where('sort_order', '<', $line->sort_order)
                ->orWhere(fn ($q) => $q->where('sort_order', $line->sort_order)->where('id', '<=', $line->id)))
            ->count();
        $stem = str_starts_with($receipt->code, 'PN-') ? substr($receipt->code, 3) : $receipt->code;

        return sprintf('L%s-%02d', $stem, max($position, 1));
    }
}
