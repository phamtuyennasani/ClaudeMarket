<?php

namespace App\Services\Crm;

use App\Enums\AdjustmentMode;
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
 * Thương lái sửa số tồn trên sổ của một lô khi có sai sót, kể cả lô của phiếu đã hoàn tất. Hai cách tính:
 *
 * - Tính lại tiền nhà cung cấp: số thực nhận sai (vựa tích nhầm lúc nhận hàng). Khoản phải trả và lợi nhuận thương lái
 *   tính theo số thực nhận sau điều chỉnh. Khoản đã đánh dấu trả thì không dùng cách này.
 * - Chỉ đổi tồn: tiền nhà cung cấp và lợi nhuận thương lái giữ nguyên, dùng được cả khi khoản đã trả.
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
    public function create(
        User $actor,
        int $lotId,
        int|float|string $deltaUnits,
        string $note,
        AdjustmentMode $mode = AdjustmentMode::Supplier,
    ): StockAdjustment {
        return DB::transaction(function () use ($actor, $lotId, $deltaUnits, $note, $mode) {
            $stallId = Lot::query()->whereKey($lotId)->value('stall_id');
            if ($stallId === null) {
                throw new DomainException('Không tìm thấy lô này.', 'LOT_NOT_FOUND', 404);
            }
            CrmAccess::assertStall($actor, (int) $stallId);

            // Khóa ca của vựa trước rồi mới khóa lô, cùng thứ tự với bán hàng và chốt ca.
            $lot = Lot::query()->with(['stall', 'product', 'receipt'])->findOrFail($lotId);
            $shift = $this->shifts->current($lot->stall, lock: true);
            $lot = Lot::query()->whereKey($lotId)->lockForUpdate()->with(['product', 'receipt'])->firstOrFail();

            if ($mode === AdjustmentMode::Supplier && $lot->receipt_id !== null && PayableService::isPaid($lot->receipt_id, $lot->supplier_id)) {
                throw DomainException::conflict(
                    'Khoản nhà cung cấp của lô này đã đánh dấu trả nên chỉ đổi được tồn. Chọn Chỉ đổi tồn, hoặc bỏ đánh dấu trước.',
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

            // Tồn có thể nhiều hơn số thực nhận do các lần chỉ đổi tồn; số thực nhận thì không bao giờ âm.
            if ($mode === AdjustmentMode::Supplier && $lot->netReceivedQty() + $delta < 0) {
                throw DomainException::invalid('Không giảm quá số thực nhận của lô. Phần còn lại chọn Chỉ đổi tồn.', 'ADJUSTMENT_ABOVE_RECEIVED', [
                    'net_received_qty' => Qty::num($lot->netReceivedQty()),
                ]);
            }

            $adjustment = StockAdjustment::create([
                'stall_id' => $lot->stall_id,
                'lot_id' => $lot->id,
                'before_qty' => $before,
                'delta_qty' => $delta,
                'after_qty' => $before + $delta,
                'mode' => $mode,
                'note' => $note,
                'user_id' => $actor->id,
            ]);

            if ($mode === AdjustmentMode::Supplier) {
                $lot->adjusted_qty += $delta;
            } else {
                $lot->stock_only_qty += $delta;
            }
            $this->stock->adjust($lot, $delta, StockMovementType::Adjustment, $shift, $actor, $adjustment, $note);

            $unit = $lot->unit_name;
            $fmt = fn (int $base): string => self::trim(Qty::toUnits($base, $lot->unit_base_qty)).' '.$unit;

            // Chi tiết phiếu nhập đọc lại dòng này ở khối Lịch sử (nhóm Số lượng).
            Activity::log($lot->stall_id, $actor, 'stock.adjusted', $adjustment, [
                'lot_id' => $lot->id, 'delta_qty' => Qty::num($delta), 'mode' => $mode->value, 'note' => $note,
                'kind' => 'qty',
                'text' => 'Điều chỉnh tồn '.$lot->product->name.', '.($mode === AdjustmentMode::Supplier ? 'tính lại tiền nhà cung cấp' : 'chỉ đổi tồn'),
            ], ($lot->code ?? 'Lô '.$lot->id).', '.$lot->product->name, $fmt($before),
                $fmt($before + $delta).($mode === AdjustmentMode::StockOnly ? ', chỉ đổi tồn' : '').'. Lý do: '.$note);

            return $adjustment;
        });
    }

    private static function trim(int $milli): string
    {
        return rtrim(rtrim(number_format($milli / Qty::SCALE, 3, ',', '.'), '0'), ',');
    }
}
