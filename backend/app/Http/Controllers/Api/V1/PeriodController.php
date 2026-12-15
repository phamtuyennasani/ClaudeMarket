<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Presenters\Present;
use App\Models\Shift;
use App\Services\MetricsService;
use App\Services\PeriodService;
use App\Services\ShiftService;
use App\Support\MarketTime;
use App\Support\Period;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Các lựa chọn của hộp "Chọn thời gian" ở màn Đơn và màn Báo cáo.
 */
class PeriodController extends ApiController
{
    public function __construct(
        private readonly PeriodService $periods,
        private readonly ShiftService $shifts,
        private readonly MetricsService $metrics,
    ) {}

    /**
     * Ca đang mở và các ca gần nhất (limit ca, mặc định 3, tối đa 10), cùng các khoảng đặt sẵn:
     * 7 ngày, 30 ngày (tính như range của báo cáo) và tháng dương lịch trước.
     */
    public function index(Request $request): JsonResponse
    {
        $stall = $this->stall($request);
        $limit = min(max($request->integer('limit', 3), 1), 10);
        $current = $this->shifts->current($stall);

        $shifts = collect([$current])->concat(
            Shift::query()
                ->where('stall_id', $stall->id)
                ->whereKeyNot($current->id)
                ->with('closer')
                ->orderByDesc('work_date')
                ->orderByDesc('id')
                ->limit($limit - 1)
                ->get(),
        );

        $lastMonth = MarketTime::today()->startOfMonth()->subMonth();

        /** @var array<int, array{key: string, label: string, period: Period}> $presets */
        $presets = [
            ['key' => '7d', 'label' => '7 ngày gần nhất', 'period' => $this->periods->forRange($stall, '7d')],
            ['key' => '30d', 'label' => '30 ngày gần nhất', 'period' => $this->periods->forRange($stall, '30d')],
            [
                'key' => 'last_month',
                'label' => 'Tháng '.$lastMonth->format('m/Y'),
                'period' => $this->periods->forDates($stall, $lastMonth->toDateString(), $lastMonth->endOfMonth()->toDateString()),
            ],
        ];

        // Một lần tính cho mọi ca cần dùng. Ca đang mở là số tới lúc này.
        $ids = $shifts->pluck('id')->all();
        foreach ($presets as $preset) {
            $ids = [...$ids, ...$preset['period']->shiftIds()];
        }
        $per = $this->metrics->perShift(array_values(array_unique(array_map('intval', $ids))));

        return response()->json([
            'shifts' => $shifts->map(fn (Shift $s): array => [
                ...Present::shiftRef($s, detail: true),
                'status' => $s->status->value,
                'opened_at' => MarketTime::iso($s->opened_at),
                'orders_count' => $per[$s->id]['orders_count'],
                'revenue' => $per[$s->id]['revenue'],
            ])->values()->all(),
            'presets' => array_map(function (array $preset) use ($per): array {
                $ids = $preset['period']->shiftIds();

                return [
                    'key' => $preset['key'],
                    'label' => $preset['label'],
                    'from' => $preset['period']->from,
                    'to' => $preset['period']->to,
                    'shifts_count' => count($ids),
                    'orders_count' => array_sum(array_map(fn (int $id): int => $per[$id]['orders_count'], $ids)),
                    'revenue' => array_sum(array_map(fn (int $id): int => $per[$id]['revenue'], $ids)),
                ];
            }, $presets),
        ]);
    }
}
