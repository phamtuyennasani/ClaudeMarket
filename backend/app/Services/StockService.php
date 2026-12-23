<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Exceptions\DomainException;
use App\Models\Lot;
use App\Models\Shift;
use App\Models\Stall;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class StockService
{
    /**
     * Khóa các lô của vựa theo thứ tự id để hai giao dịch không khóa chéo nhau.
     *
     * @param  array<int, int|string>  $lotIds
     * @return Collection<int, Lot>
     */
    public function lockLots(Stall $stall, array $lotIds): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $lotIds)));

        return Lot::query()
            ->where('stall_id', $stall->id)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->with('product')
            ->get()
            ->keyBy('id');
    }

    /**
     * Cộng hoặc trừ tồn của một lô đã khóa và ghi một dòng sổ kho.
     */
    public function adjust(
        Lot $lot,
        int $deltaMilli,
        StockMovementType $type,
        ?Shift $shift = null,
        ?User $user = null,
        ?Model $ref = null,
        ?string $note = null,
    ): void {
        if ($deltaMilli === 0) {
            return;
        }

        $after = $lot->remaining_qty + $deltaMilli;

        if ($after < 0) {
            throw DomainException::conflict(
                sprintf(
                    '%s, lô nhận %s chỉ còn %s %s.',
                    $lot->product === null ? 'Lô hàng' : $lot->productLabel(),
                    $lot->received_at->setTimezone(config('market.timezone'))->format('d/m'),
                    rtrim(rtrim(number_format($lot->remaining_qty / Qty::SCALE, 3, ',', '.'), '0'), ','),
                    $lot->product->base_unit ?? '',
                ),
                'LOT_INSUFFICIENT',
                ['lot_id' => $lot->id, 'remaining_qty' => Qty::num($lot->remaining_qty)],
            );
        }

        $lot->remaining_qty = $after;
        $lot->save();

        StockMovement::create([
            'stall_id' => $lot->stall_id,
            'lot_id' => $lot->id,
            'shift_id' => $shift?->id,
            'type' => $type,
            'qty' => $deltaMilli,
            'balance_after' => $after,
            'ref_type' => $ref?->getTable(),
            'ref_id' => $ref?->getKey(),
            'user_id' => $user?->id,
            'note' => $note,
        ]);
    }
}
