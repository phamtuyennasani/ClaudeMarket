<?php

namespace App\Services;

use App\Models\Lot;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;

/**
 * Lượng đã bán và tiền bán ròng của từng lô, đã trừ hàng khách trả.
 */
class LotStats
{
    /**
     * @param  array<int, int>  $lotIds
     * @return array<int, array{sold_base_qty: int, sold_amount: int}>
     */
    public function forLots(array $lotIds): array
    {
        $out = array_fill_keys($lotIds, ['sold_base_qty' => 0, 'sold_amount' => 0]);

        if ($lotIds === []) {
            return $out;
        }

        $rows = DB::table('sale_lines')
            ->whereIn('lot_id', $lotIds)
            ->groupBy('lot_id')
            ->selectRaw('lot_id, SUM(base_qty) as q, SUM(returned_base_qty) as rq, SUM(amount) as a, SUM(returned_amount) as ra')
            ->get();

        foreach ($rows as $row) {
            $out[(int) $row->lot_id] = [
                'sold_base_qty' => Qty::milli($row->q) - Qty::milli($row->rq),
                'sold_amount' => (int) $row->a - (int) $row->ra,
            ];
        }

        return $out;
    }

    /**
     * Số liệu của một lô theo quy cách nhập: đã bán, giá bán bình quân, lợi nhuận.
     *
     * @param  array{sold_base_qty: int, sold_amount: int}  $stat
     * @return array{sold_base_qty: int|float|null, sold_units: int|float|null, sold_amount: int, avg_sale_price: int|null, profit: int|null}
     */
    public function summarize(Lot $lot, array $stat): array
    {
        $soldBase = $stat['sold_base_qty'];
        $cost = $lot->baoCostOf($soldBase);

        return [
            'sold_base_qty' => Qty::num($soldBase),
            'sold_units' => Qty::num(Qty::toUnits($soldBase, $lot->unit_base_qty)),
            'sold_amount' => $stat['sold_amount'],
            'avg_sale_price' => $soldBase > 0 ? (int) round($stat['sold_amount'] * $lot->unit_base_qty / $soldBase) : null,
            'profit' => $cost === null ? null : $stat['sold_amount'] - $cost,
        ];
    }
}
