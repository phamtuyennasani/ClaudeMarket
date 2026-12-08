<?php

namespace App\Services;

use App\Enums\ReceiptStatus;
use App\Enums\StockMovementType;
use App\Exceptions\DomainException;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\Stall;
use App\Models\User;
use App\Support\MarketSettings;
use App\Support\MarketTime;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;

class ReceiptService
{
    public function __construct(
        private readonly ShiftService $shifts,
        private readonly StockService $stock,
    ) {}

    /**
     * Sạp cập nhật đã nhận hàng một lần cho cả phiếu. Tồn tăng ngay theo số thực nhận;
     * nhận nhiều hơn phiếu vẫn tính bằng số trên phiếu. Sau đó sạp không sửa lại được.
     *
     * $revision là số phiên bản phiếu lúc sạp mở màn kiểm hàng: đầu mối sửa phiếu sau đó thì không ghi nhận.
     * $onBehalf bật khi đầu mối nhận hàng thay sạp trên CRM.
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
                throw DomainException::conflict('Đầu mối đã hủy phiếu này.', 'RECEIPT_CANCELLED');
            }

            if ($receipt->status !== ReceiptStatus::Waiting) {
                throw DomainException::conflict('Phiếu này không còn ở trạng thái chờ nhận hàng.', 'RECEIPT_NOT_WAITING', [
                    'status' => $receipt->status->value,
                ]);
            }

            if ($revision !== null && $revision !== $receipt->revision) {
                throw DomainException::conflict(
                    'Đầu mối vừa sửa phiếu này. Hãy xem lại các dòng đã đổi rồi cập nhật lại.',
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

            foreach ($receiptLines as $line) {
                $in = $input->get($line->id);
                $received = min(max(Qty::milli($in['received_qty']), 0), $line->expected_qty);
                $price = isset($in['default_sale_price']) ? (int) $in['default_sale_price'] : $line->default_sale_price;

                if ($received > 0 && ($price === null || $price <= 0)) {
                    throw DomainException::invalid(
                        sprintf('%s: chưa có giá bán mặc định.', $line->product->name),
                        'DEFAULT_PRICE_REQUIRED',
                        ['line_id' => $line->id],
                    );
                }

                $line->forceFill([
                    'received_qty' => $received,
                    'default_sale_price' => $price,
                    'stall_note' => isset($in['note']) && $in['note'] !== '' ? (string) $in['note'] : $line->stall_note,
                ])->save();

                if ($received < $line->expected_qty) {
                    $short[] = $line;
                }

                if ($received > 0) {
                    $base = Qty::toBase($received, $line->unit_base_qty);

                    $lot = Lot::create([
                        'code' => self::lotCode($receipt, $line),
                        'stall_id' => $stall->id,
                        'product_id' => $line->product_id,
                        'supplier_id' => $line->supplier_id,
                        // Đầu mối có thể đã nhập sẵn giá báo và giá vốn lúc lập phiếu.
                        'bao_price' => $line->bao_price,
                        'bao_price_set_at' => $line->bao_price === null ? null : $now,
                        'cost_price' => $line->cost_price,
                        'receipt_id' => $receipt->id,
                        'receipt_line_id' => $line->id,
                        'packaging_id' => $line->packaging_id,
                        'packaging_label' => $line->packaging_label,
                        'unit_name' => $line->unit_name,
                        'unit_base_qty' => $line->unit_base_qty,
                        'received_at' => $now,
                        'received_qty' => $base,
                        'remaining_qty' => 0,
                        'default_sale_price' => $price,
                    ]);
                    $lot->setRelation('product', $line->product);

                    $this->stock->adjust($lot, $base, StockMovementType::Receive, $shift, $user, $receipt);
                }
            }

            $receipt->forceFill([
                'status' => $short === [] ? ReceiptStatus::Received : ReceiptStatus::Short,
                'received_at' => $now,
                'received_by' => $user->id,
                'received_on_behalf' => $onBehalf,
                'receive_note' => $note,
                'bao_price_due_at' => MarketTime::local($now)
                    ->addDays(MarketSettings::int('bao_due_days'))
                    ->endOfDay()
                    ->utc(),
            ])->save();

            Activity::log($stall->id, $user, $onBehalf ? 'receipt.received_on_behalf' : 'receipt.received', $receipt, [
                'code' => $receipt->code,
                'short_lines' => array_map(fn (ReceiptLine $l): array => [
                    'line_id' => $l->id,
                    'expected_qty' => Qty::num($l->expected_qty),
                    'received_qty' => Qty::num($l->received_qty),
                ], $short),
            ], $receipt->code, 'Chờ sạp nhận hàng', $short === [] ? 'Đã nhận hàng' : 'Nhận thiếu hàng, '.count($short).' dòng');

            $this->notifyWholesaler(
                $stall,
                $short === [] ? 'receipt.received' : 'receipt.short',
                $short === [] ? 'Sạp đã nhận đủ hàng' : 'Sạp nhận thiếu hàng',
                sprintf('%s, %s: %s.', $receipt->code, $stall->name, $short === []
                    ? 'nhận đủ '.$receiptLines->count().' dòng'
                    : 'thiếu '.count($short).' trên '.$receiptLines->count().' dòng, chờ xác nhận'),
                ['receipt_id' => $receipt->id, 'stall_id' => $stall->id],
            );

            return $receipt;
        });
    }

    /**
     * Sạp nhập giá báo về đầu mối theo quy cách nhập. Dòng đầu mối đã chốt thì bị khóa.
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
                        ? 'Phiếu chưa nhận hàng nên chưa nhập giá báo được.'
                        : 'Phiếu đã đóng, giá báo chỉ đầu mối sửa.',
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
                        sprintf('%s: đầu mối đã nhập giá vốn nên giá báo bị khóa, chỉ đầu mối sửa.', $lot->product->name),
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
                    'Nhập giá báo '.count($changes).' dòng',
                );

                $left = $lots->filter(fn (Lot $lot): bool => $lot->bao_price === null)->count();

                $this->notifyWholesaler(
                    $stall,
                    'receipt.bao_prices',
                    'Sạp đã nhập giá báo',
                    sprintf('%s, %s: nhập %d dòng, %s.', $receipt->code, $stall->name, count($changes), $left === 0 ? 'đã đủ giá báo' : 'còn '.$left.' dòng chưa có'),
                    ['receipt_id' => $receipt->id, 'stall_id' => $stall->id],
                );
            }

            return $receipt;
        });
    }

    private function lockReceipt(Stall $stall, int $receiptId, bool $hideDraft = true): Receipt
    {
        $receipt = Receipt::query()->where('stall_id', $stall->id)->whereKey($receiptId)->lockForUpdate()->first();

        // Phiếu nháp chưa gửi thì với sạp coi như chưa có, giống lúc xem phiếu.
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
