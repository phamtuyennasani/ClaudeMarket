<?php

namespace App\Services\Crm;

use App\Enums\ReceiptStatus;
use App\Enums\StockMovementType;
use App\Exceptions\DomainException;
use App\Models\Lot;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Services\Activity;
use App\Services\ShiftService;
use App\Services\StockService;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;

/**
 * Thương lái sửa số tồn trên sổ của một lô khi có sai sót, ví dụ vựa tích nhầm lúc nhận hàng.
 * Lợi nhuận thương lái và khoản phải trả nhà cung cấp tính theo số thực nhận sau điều chỉnh.
 */
class AdjustmentService
{
    public function __construct(
        private readonly ShiftService $shifts,
        private readonly StockService $stock,
    ) {}

    /**
     * @param  int|float|string  $deltaUnits  Số chênh theo quy cách nhập của lô, âm là giảm.
     */
    public function create(User $actor, int $lotId, int|float|string $deltaUnits, string $note): StockAdjustment
    {
        return DB::transaction(function () use ($actor, $lotId, $deltaUnits, $note) {
            $stallId = Lot::query()->whereKey($lotId)->value('stall_id');
            if ($stallId === null) {
                throw new DomainException('Không tìm thấy lô này.', 'LOT_NOT_FOUND', 404);
            }
            CrmAccess::assertStall($actor, (int) $stallId);

            // Khóa ca của vựa trước rồi mới khóa lô, cùng thứ tự với bán hàng và chốt ca.
            $lot = Lot::query()->with(['stall', 'product', 'receipt'])->findOrFail($lotId);
            $shift = $this->shifts->current($lot->stall, lock: true);
            $lot = Lot::query()->whereKey($lotId)->lockForUpdate()->with(['product', 'receipt'])->firstOrFail();

            if ($lot->receipt?->status === ReceiptStatus::Completed) {
                throw DomainException::conflict('Lô thuộc phiếu đã hoàn tất nên không điều chỉnh tồn được.', 'LOT_RECEIPT_COMPLETED');
            }
            if ($lot->receipt_id !== null && PayableService::isPaid($lot->receipt_id, $lot->supplier_id)) {
                throw DomainException::conflict(
                    'Khoản nhà cung cấp của lô này đã đánh dấu trả. Bỏ đánh dấu trước khi điều chỉnh tồn.',
                    'LOT_PAYABLE_PAID',
                );
            }

            $delta = Qty::toBase(Qty::milli($deltaUnits), $lot->unit_base_qty);
            if ($delta === 0) {
                throw DomainException::invalid('Nhập số lượng chênh khác 0.', 'ADJUSTMENT_ZERO');
            }

            $before = $lot->remaining_qty;
            if ($before + $delta < 0) {
                throw DomainException::invalid('Điều chỉnh giảm không được làm tồn của lô xuống dưới 0.', 'ADJUSTMENT_BELOW_ZERO', [
                    'remaining_qty' => Qty::num($before),
                ]);
            }

            $adjustment = StockAdjustment::create([
                'stall_id' => $lot->stall_id,
                'lot_id' => $lot->id,
                'before_qty' => $before,
                'delta_qty' => $delta,
                'after_qty' => $before + $delta,
                'note' => $note,
                'user_id' => $actor->id,
            ]);

            $lot->adjusted_qty += $delta;
            $this->stock->adjust($lot, $delta, StockMovementType::Adjustment, $shift, $actor, $adjustment, $note);

            $unit = $lot->unit_name;
            $fmt = fn (int $base): string => self::trim(Qty::toUnits($base, $lot->unit_base_qty)).' '.$unit;

            Activity::log($lot->stall_id, $actor, 'stock.adjusted', $adjustment, [
                'lot_id' => $lot->id, 'delta_qty' => Qty::num($delta), 'note' => $note,
            ], ($lot->code ?? 'Lô '.$lot->id).', '.$lot->product->name, $fmt($before), $fmt($before + $delta));

            return $adjustment;
        });
    }

    private static function trim(int $milli): string
    {
        return rtrim(rtrim(number_format($milli / Qty::SCALE, 3, ',', '.'), '0'), ',');
    }
}
