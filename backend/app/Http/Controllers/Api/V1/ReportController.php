<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Presenters\Present;
use App\Models\Lot;
use App\Models\Shift;
use App\Services\LotStats;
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
        private readonly LotStats $lotStats,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        $data = $request->validate(['range' => ['nullable', 'in:shift,7d,30d']]);
        $range = $data['range'] ?? 'shift';
        $stall = $this->stall($request);
        $current = $this->shifts->current($stall);

        if ($range === 'shift') {
            $shifts = collect([$current]);
            $rangeFrom = $rangeTo = $current->work_date->toDateString();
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

            // Đầu và cuối khoảng đang xem (không phải ngày của ca sớm nhất có số liệu).
            // Ca đang mở cũ hơn đầu khoảng thì khoảng tính từ ngày của ca đó.
            $rangeFrom = min($from->toDateString(), $current->work_date->toDateString());
            $rangeTo = max($to->toDateString(), $current->work_date->toDateString());
        }

        $ids = $shifts->pluck('id')->all();
        $per = $this->metrics->perShift($ids);

        $total = ['orders_count' => 0, 'revenue' => 0, 'collected' => 0, 'profit' => 0, 'new_debt' => 0, 'debt_collected' => 0];
        foreach ($per as $row) {
            foreach (array_keys($total) as $key) {
                $total[$key] += $row[$key];
            }
        }

        // Lợi nhuận theo lô trong khoảng đang xem: mọi lô có bán, lợi nhuận cao nhất trước.
        // Lô chưa có giá báo vẫn hiện, lợi nhuận để null ("thiếu giá") và xếp cuối.
        /** @var array<int, array{base_qty: int, amount: int, profit: int|null}> $byLot */
        $byLot = [];
        foreach ($this->metrics->lotRows($ids) as $row) {
            $byLot[$row['lot_id']] ??= ['base_qty' => 0, 'amount' => 0, 'profit' => 0];
            $byLot[$row['lot_id']]['base_qty'] += $row['base_qty'];
            $byLot[$row['lot_id']]['amount'] += $row['amount'];
            $byLot[$row['lot_id']]['profit'] = $row['profit'] === null || $byLot[$row['lot_id']]['profit'] === null
                ? null
                : $byLot[$row['lot_id']]['profit'] + $row['profit'];
        }

        // Lô thiếu giá báo đếm theo lô, không theo ca: một lô bán qua hai ca chỉ tính một lần.
        $lotsMissingBao = count(array_filter($byLot, fn (array $row): bool => $row['profit'] === null));

        uasort($byLot, fn (array $a, array $b): int => [$b['profit'] !== null, $b['profit'], $b['amount']] <=> [$a['profit'] !== null, $a['profit'], $a['amount']]);

        $limit = max(1, (int) config('market.report_row_limit', 2000));
        $truncatedAt = count($byLot) > $limit ? $limit : null;
        $byLot = array_slice($byLot, 0, $limit, true);

        $lots = Lot::query()->whereIn('id', array_keys($byLot))->with('product')->get()->keyBy('id');
        $lifetime = $this->lotStats->forLots(array_keys($byLot));

        $profitByLot = [];
        foreach ($byLot as $lotId => $row) {
            /** @var Lot $lot */
            $lot = $lots->get($lotId);
            $profitByLot[] = [
                'lot_id' => $lot->id,
                'lot_code' => $lot->code,
                'product_name' => $lot->product->name,
                'base_unit' => $lot->product->base_unit,
                'received_at' => MarketTime::iso($lot->received_at),
                'unit_name' => $lot->unit_name,
                // Bán trong khoảng đang xem, đã trừ hàng khách trả.
                'sold_base_qty' => Qty::num($row['base_qty']),
                'sold_units' => Qty::num(Qty::toUnits($row['base_qty'], $lot->unit_base_qty)),
                'sold_amount' => $row['amount'],
                'profit' => $row['profit'],
                'missing_bao_price' => $row['profit'] === null,
                // Còn lại và hao hụt là số của lô tính tới lúc xem, không riêng khoảng đang xem.
                'remaining_qty' => Qty::num($lot->remaining_qty),
                'remaining_units' => Qty::num(Qty::toUnits($lot->remaining_qty, $lot->unit_base_qty)),
                'shrink_qty' => Qty::num(max($lot->netReceivedQty() - $lifetime[$lot->id]['sold_base_qty'] - $lot->remaining_qty, 0)),
            ];
        }

        return response()->json([
            'range' => $range,
            'from' => $rangeFrom,
            'to' => $rangeTo,
            'shifts_count' => $shifts->count(),
            'summary' => [
                ...$total,
                'collected_ratio' => $total['revenue'] > 0 ? round($total['collected'] / $total['revenue'], 4) : null,
                'profit_margin' => $total['revenue'] > 0 ? round($total['profit'] / $total['revenue'], 4) : null,
                'lots_missing_bao_price' => $lotsMissingBao,
            ],
            'revenue_by_shift' => $shifts->map(fn (Shift $s): array => [
                ...Present::shift($s),
                'revenue' => $per[$s->id]['revenue'],
                'profit' => $per[$s->id]['profit'],
            ])->values()->all(),
            'profit_by_lot' => $profitByLot,
            // Khác null khi số lô vượt giới hạn tải của báo cáo: danh sách chưa đủ.
            'profit_by_lot_truncated_at' => $truncatedAt,
        ]);
    }
}
