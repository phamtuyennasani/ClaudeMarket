<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Presenters\Present;
use App\Models\Lot;
use App\Models\Shift;
use App\Services\MetricsService;
use App\Services\ShiftService;
use App\Support\MarketTime;
use App\Support\Qty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Báo cáo của sạp. Sạp chỉ thấy số liệu của mình.
 */
class ReportController extends ApiController
{
    public function __construct(
        private readonly ShiftService $shifts,
        private readonly MetricsService $metrics,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        $data = $request->validate(['range' => ['nullable', 'in:shift,7d,30d']]);
        $range = $data['range'] ?? 'shift';
        $stall = $this->stall($request);
        $current = $this->shifts->current($stall);

        if ($range === 'shift') {
            $shifts = collect([$current]);
        } else {
            $to = MarketTime::today();
            $from = $to->subDays($range === '7d' ? 6 : 29);

            $shifts = Shift::query()
                ->where('stall_id', $stall->id)
                ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
                ->orderBy('work_date')
                ->get();

            if (! $shifts->contains('id', $current->id)) {
                $shifts->push($current);
            }
        }

        $ids = $shifts->pluck('id')->all();
        $per = $this->metrics->perShift($ids);

        $total = ['orders_count' => 0, 'revenue' => 0, 'collected' => 0, 'profit' => 0, 'new_debt' => 0, 'debt_collected' => 0];
        foreach ($per as $row) {
            foreach (array_keys($total) as $key) {
                $total[$key] += $row[$key];
            }
        }

        // Lợi nhuận theo lô trong khoảng đang xem, cao nhất trước.
        $byLot = [];
        foreach ($this->metrics->lotRows($ids) as $row) {
            if ($row['profit'] === null) {
                continue;
            }

            $byLot[$row['lot_id']] ??= ['profit' => 0, 'base_qty' => 0, 'amount' => 0];
            $byLot[$row['lot_id']]['profit'] += $row['profit'];
            $byLot[$row['lot_id']]['base_qty'] += $row['base_qty'];
            $byLot[$row['lot_id']]['amount'] += $row['amount'];
        }

        uasort($byLot, fn (array $a, array $b): int => $b['profit'] <=> $a['profit']);
        $top = array_slice($byLot, 0, 10, true);
        $lots = Lot::query()->whereIn('id', array_keys($top))->with('product')->get()->keyBy('id');

        $profitByLot = [];
        foreach ($top as $lotId => $row) {
            /** @var Lot $lot */
            $lot = $lots->get($lotId);
            $profitByLot[] = [
                'lot_id' => $lot->id,
                'product_name' => $lot->product->name,
                'received_at' => MarketTime::iso($lot->received_at),
                'unit_name' => $lot->unit_name,
                'sold_units' => Qty::num(Qty::toUnits($row['base_qty'], $lot->unit_base_qty)),
                'sold_amount' => $row['amount'],
                'profit' => $row['profit'],
            ];
        }

        return response()->json([
            'range' => $range,
            'from' => $shifts->min(fn (Shift $s) => $s->work_date)?->toDateString(),
            'to' => $shifts->max(fn (Shift $s) => $s->work_date)?->toDateString(),
            'shifts_count' => $shifts->count(),
            'summary' => [
                ...$total,
                'collected_ratio' => $total['revenue'] > 0 ? round($total['collected'] / $total['revenue'], 4) : null,
                'profit_margin' => $total['revenue'] > 0 ? round($total['profit'] / $total['revenue'], 4) : null,
                'lots_missing_bao_price' => array_sum(array_column($per, 'lots_missing_bao_price')),
            ],
            'revenue_by_shift' => $shifts->map(fn (Shift $s): array => [
                ...Present::shift($s),
                'revenue' => $per[$s->id]['revenue'],
                'profit' => $per[$s->id]['profit'],
            ])->values()->all(),
            'profit_by_lot' => $profitByLot,
        ]);
    }
}
