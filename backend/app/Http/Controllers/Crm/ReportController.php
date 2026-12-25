<?php

namespace App\Http\Controllers\Crm;

use App\Http\Presenters\CrmPresent;
use App\Models\Lot;
use App\Models\LotRepack;
use App\Models\Shift;
use App\Models\ShiftCount;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\HubProfitService;
use App\Services\Crm\StallReportService;
use App\Services\LotStats;
use App\Support\MarketTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * T15 đến T18: bốn báo cáo, chỉ xem, không xuất tệp. Dòng thiếu giá luôn được ghi rõ là thiếu giá,
 * không bao giờ tính như lợi nhuận bằng 0.
 */
class ReportController extends CrmController
{
    public function __construct(
        private readonly HubProfitService $hub,
        private readonly StallReportService $stallReports,
        private readonly LotStats $lotStats,
    ) {}

    /** T15 Lợi nhuận thương lái theo ngày nhận hàng. Dịch vụ tự chặn người không có quyền giá vốn. */
    public function hubProfit(Request $request): Response
    {
        $user = $this->user($request);
        [$from, $to] = $this->range($request, 7);

        $report = $this->hub->report($user, array_filter([
            'stall_id' => $this->stallFilter($request),
            'product_id' => $request->integer('product_id') ?: null,
            'supplier_id' => $request->integer('supplier_id') ?: null,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ], fn ($v): bool => $v !== null));

        return Inertia::render('crm/reports/HubProfit', [
            'report' => $report,
            'products' => $this->productOptions(),
            'suppliers' => $this->supplierOptions(),
            'filters' => $this->filters($request, ['stall_id', 'product_id', 'supplier_id'])
                + ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }

    /** T16 Doanh thu và lợi nhuận vựa: theo ngày, theo ca, theo vựa, theo sản phẩm, theo khách. */
    public function stallRevenue(Request $request): Response
    {
        $user = $this->user($request);
        [$from, $to] = $this->range($request, 7);

        $shifts = $this->stallReports->shifts($user, $from, $to, $this->stallFilter($request), $this->slotFilter($request));
        $ids = $shifts->modelKeys();

        return Inertia::render('crm/reports/StallRevenue', [
            // Tiền thực tế và lợi nhuận vựa sau phát sinh (net_collected, net_profit) tính sẵn trong summarize, như Tổng quan.
            'report' => $this->stallReports->summarize($shifts, $from, $to) + [
                'by_product' => config('market.report_assistant')
                    ? $this->stallReports->byProductWithOrders($ids)
                    : $this->stallReports->byProduct($ids),
                'by_customer' => $this->stallReports->byCustomer($ids),
                'expenses_by_kind' => $this->stallReports->expensesByKind($ids),
                // Ca chưa chốt chưa có chi phí phát sinh: trang ghi chú để không hiểu nhầm số đã là số cuối.
                'open_shifts_count' => $shifts->filter(fn (Shift $shift): bool => $shift->isOpen())->count(),
            ],
            'two_shifts' => $this->usesTwoShifts($request),
            'filters' => $this->filters($request, ['stall_id', 'slot']) + ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }

    /** T17 Lợi nhuận theo lô, lọc theo ngày nhận. Lợi nhuận thương lái chỉ có khi người xem có quyền giá vốn. */
    public function lotProfit(Request $request): Response
    {
        $user = $this->user($request);
        $stallId = $this->stallFilter($request);
        [$from, $to] = $this->range($request, 7);
        $seesCost = CrmAccess::seesCost($user);

        $lots = CrmAccess::scope(Lot::query(), $user)
            ->when($stallId !== null, fn ($b) => $b->where('stall_id', $stallId))
            ->when($request->integer('product_id') > 0, fn ($b) => $b->where('product_id', $request->integer('product_id')))
            ->when($request->integer('supplier_id') > 0, fn ($b) => $b->where('supplier_id', $request->integer('supplier_id')))
            ->where('received_at', '>=', $from->utc())
            ->where('received_at', '<', $to->addDay()->utc())
            ->with(['product', 'stall', 'supplier', 'receipt', 'packagings'])
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit(self::rowLimit() + 1)
            ->get();
        $truncatedAt = self::cut($lots);

        $stats = $this->lotStats->forLots($lots->modelKeys());
        $rows = $lots->map(fn (Lot $lot): array => CrmPresent::lot($lot, $seesCost, $stats[$lot->id]));

        $summary = [
            'lots_count' => $rows->count(),
            'sold_amount' => (int) $rows->sum('sold_amount'),
            'stall_profit' => self::sumKnown($rows, 'stall_profit'),
            'missing_bao_price' => $rows->whereNull('stall_profit')->count(),
        ];
        if ($seesCost) {
            $summary['hub_profit'] = self::sumKnown($rows, 'hub_profit');
            $summary['missing_hub_prices'] = $rows->whereNull('hub_profit')->count();
        }

        return Inertia::render('crm/reports/LotProfit', [
            'lots' => $rows->all(),
            'summary' => $summary,
            'truncated_at' => $truncatedAt,
            'products' => $this->productOptions(),
            'suppliers' => $this->supplierOptions(),
            'filters' => $this->filters($request, ['stall_id', 'product_id', 'supplier_id'])
                + ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }

    /** T18 Hao hụt ghi lúc chốt ca và hàng hư bỏ khi phân lại hàng, theo vựa và ca, kèm ghi chú và người ghi. */
    public function shrinkage(Request $request): Response
    {
        $user = $this->user($request);
        $stallId = $this->stallFilter($request);
        $productId = $request->integer('product_id');
        [$from, $to] = $this->range($request, 7);

        $scoped = fn (Builder $query) => $query
            ->when($productId > 0, fn ($b) => $b->whereHas('lot', fn ($l) => $l->where('product_id', $productId)))
            ->whereHas('shift', fn ($s) => CrmAccess::scope($s, $user)
                ->when($stallId !== null, fn ($b) => $b->where('stall_id', $stallId))
                ->whereDate('work_date', '>=', $from->toDateString())
                ->whereDate('work_date', '<=', $to->toDateString()));

        $row = fn (Shift $shift, ?string $by): array => [
            'shift_id' => $shift->id,
            'work_date' => $shift->work_date->format('Y-m-d'),
            'shift_label' => $shift->shortLabel(),
            'stall' => CrmPresent::stallRef($shift->stall),
            'closed_by' => $by,
            'closed_at' => MarketTime::iso($shift->closed_at),
        ];

        // Mỗi nguồn lấy dư một dòng, gộp lại rồi mới cắt: đủ để biết kỳ có nhiều hơn giới hạn hay không.
        $counts = ShiftCount::query()
            ->tap($scoped)
            ->where('shrink_qty', '>', 0)
            ->with(['shift.stall', 'shift.closer', 'lot.product'])
            ->orderByDesc('shift_id')
            ->orderBy('id')
            ->limit(self::rowLimit() + 1)
            ->get()
            ->toBase()
            ->map(fn (ShiftCount $count): array => StockController::count($count) + $row($count->shift, $count->shift->closer?->name));
        $spoils = LotRepack::query()
            ->tap($scoped)
            ->where('spoiled_qty', '>', 0)
            ->with(['shift.stall', 'user', 'lot.product'])
            ->orderByDesc('shift_id')
            ->orderBy('id')
            ->limit(self::rowLimit() + 1)
            ->get()
            ->toBase()
            ->map(fn (LotRepack $repack): array => StockController::spoil($repack) + $row($repack->shift, $repack->user?->name));

        $rows = $spoils->concat($counts)->sortByDesc('shift_id')->values();
        $truncatedAt = $rows->count() > self::rowLimit() ? self::rowLimit() : null;
        $rows = $rows->take(self::rowLimit());

        return Inertia::render('crm/reports/Shrinkage', [
            'rows' => $rows->all(),
            'by_stall' => $rows->groupBy(fn (array $r): int => (int) ($r['stall']['id'] ?? 0))->map(fn (Collection $items): array => [
                'stall' => $items->first()['stall'] ?? null,
                'lines_count' => $items->count(),
                'shifts_count' => $items->pluck('shift_id')->unique()->count(),
                'shrink_qty' => round((float) $items->sum('shrink_qty'), 3),
            ])->values()->all(),
            'truncated_at' => $truncatedAt,
            'products' => $this->productOptions($productId > 0 ? [$productId] : []),
            'filters' => $this->filters($request, ['stall_id', 'product_id']) + ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }

    /** Số dòng tối đa một báo cáo dạng danh sách tải về. */
    private static function rowLimit(): int
    {
        return max(1, (int) config('market.report_row_limit', 2000));
    }

    /**
     * Truy vấn lấy dư một dòng để biết kỳ báo cáo có nhiều hơn giới hạn hay không. Có thì bỏ dòng dư
     * và trả về giới hạn, để trang báo rõ là danh sách và các số tổng chưa đủ; không thì trả null.
     *
     * @param  Collection<int, covariant \Illuminate\Database\Eloquent\Model>  $rows
     */
    private static function cut(Collection $rows): ?int
    {
        $limit = self::rowLimit();

        if ($rows->count() <= $limit) {
            return null;
        }

        $rows->pop();

        return $limit;
    }

    /**
     * Cộng một cột, bỏ qua dòng chưa có số; không dòng nào có số thì trả null.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private static function sumKnown(Collection $rows, string $key): ?int
    {
        $known = $rows->whereNotNull($key);

        return $known->isEmpty() ? null : (int) $known->sum($key);
    }
}
