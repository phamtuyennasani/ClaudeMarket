<?php

namespace App\Http\Controllers\Crm;

use App\Enums\ReceiptStatus;
use App\Enums\ShiftStatus;
use App\Http\Controllers\Crm\System\ActivityController;
use App\Http\Presenters\CrmPresent;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\DebtEntry;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\Shift;
use App\Models\Stall;
use App\Models\User;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\HubProfitService;
use App\Services\Crm\PayableService;
use App\Services\Crm\StallReportService;
use App\Services\Crm\TodoService;
use App\Support\MarketTime;
use App\Support\VietText;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * T02 Tổng quan. Ai đăng nhập CRM cũng mở được, nhưng mỗi khối chỉ có dữ liệu khi người xem
 * có quyền ở chức năng tương ứng; khối không có quyền mang giá trị null để trang ẩn đi.
 */
class DashboardController extends CrmController
{
    public function __construct(
        private readonly TodoService $todo,
        private readonly StallReportService $reports,
        private readonly HubProfitService $hub,
        private readonly PayableService $payables,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $stallId = $this->stallFilter($request);
        [$from, $to] = $this->range($request, 7);

        // Kỳ trước dài bằng kỳ này và nằm liền ngay trước.
        $days = (int) $from->diffInDays($to) + 1;
        $prevTo = $from->subDay();
        $prevFrom = $prevTo->subDays($days - 1);

        return Inertia::render('crm/Dashboard', [
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'previous_from' => $prevFrom->toDateString(),
                'previous_to' => $prevTo->toDateString(),
                'stall_id' => $stallId,
            ],
            // Số ngày tồn tối đa trước khi lô bị coi là tồn lâu, để trang ghi "lô quá 2 ngày".
            'aging_days' => (int) config('market.aging_days', 2),
            'todo' => $this->todo->lists($user),
            'sales' => CrmAccess::canView($user, 'reports_stall')
                ? $this->sales($user, $from, $to, $prevFrom, $prevTo, $stallId)
                : null,
            'hub' => CrmAccess::canView($user, 'reports_hub')
                ? $this->hubProfit($user, $from, $to, $prevFrom, $prevTo, $stallId)
                : null,
            'stalls' => $this->stallRows($user, $stallId),
            'receipts' => CrmAccess::canView($user, 'receipts') ? $this->receiptCounts($user, $stallId) : null,
            'debtors' => CrmAccess::canView($user, 'customers') ? $this->debtors($user, $stallId, $from, $to) : null,
            'payables' => CrmAccess::canView($user, 'payables') ? $this->unpaid($user, $stallId) : null,
            'activity' => CrmAccess::canView($user, 'activity') ? $this->recentActivity($user, $stallId) : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function sales(User $user, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $prevFrom, CarbonImmutable $prevTo, ?int $stallId): array
    {
        $shifts = $this->reports->shifts($user, $from, $to, $stallId);
        $current = $this->reports->summarize($shifts, $from, $to);
        $previous = $this->reports->summarize($this->reports->shifts($user, $prevFrom, $prevTo, $stallId), $prevFrom, $prevTo);

        // Năm sản phẩm bán nhiều nhất, phần còn lại gom vào "Khác".
        $products = $this->reports->byProduct($shifts->modelKeys());
        $top = array_slice($products, 0, 5);
        $rest = array_sum(array_column(array_slice($products, 5), 'revenue'));

        return [
            'totals' => $current['totals'],
            'previous' => $previous['totals'],
            'by_day' => $current['by_day'],
            'previous_by_day' => $previous['by_day'],
            'by_stall' => $current['by_stall'],
            'by_product' => array_map(
                fn (array $p): array => ['product_id' => $p['product_id'], 'name' => $p['product_name'], 'revenue' => $p['revenue']],
                $top,
            ),
            'other_products_revenue' => $rest,
            'expenses_by_kind' => $this->reports->expensesByKind($shifts->modelKeys()),
            // Ca chưa chốt chưa có chi phí phát sinh: trang ghi chú để không hiểu nhầm tiền thực tế là số cuối.
            'open_shifts_count' => $shifts->filter(fn (Shift $shift): bool => $shift->isOpen())->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function hubProfit(User $user, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $prevFrom, CarbonImmutable $prevTo, ?int $stallId): array
    {
        $filter = fn (CarbonImmutable $a, CarbonImmutable $b): array => array_filter(
            ['from' => $a->toDateString(), 'to' => $b->toDateString(), 'stall_id' => $stallId],
            fn ($v): bool => $v !== null,
        );
        $current = $this->hub->report($user, $filter($from, $to));
        $previous = $this->hub->report($user, $filter($prevFrom, $prevTo));

        return [
            'profit' => $current['summary']['profit'],
            'missing_prices' => $current['summary']['missing_prices'],
            'lots_count' => $current['summary']['lots_count'],
            'previous_profit' => $previous['summary']['profit'],
            'by_day' => $current['by_day'],
            'previous_by_day' => $previous['by_day'],
        ];
    }

    /**
     * Hiện trạng từng sạp: khách nợ, tồn kho, ca đang mở. Mỗi cột chỉ có khi người xem có quyền ở mục đó.
     *
     * @return array<int, array<string, mixed>>
     */
    private function stallRows(User $user, ?int $stallId): array
    {
        $stalls = CrmAccess::scope(Stall::query(), $user, 'id')
            ->where('is_active', true)
            ->when($stallId !== null, fn ($q) => $q->whereKey($stallId))
            ->withCount(['users as staff_count' => fn ($q) => $q->where('is_active', true)])
            ->orderBy('code')
            ->get();
        $ids = $stalls->modelKeys();

        $debts = CrmAccess::canView($user, 'customers')
            ? Customer::query()->whereIn('stall_id', $ids)->groupBy('stall_id')->selectRaw('stall_id, SUM(debt_balance) as total')->pluck('total', 'stall_id')
            : null;

        $lots = null;
        if (CrmAccess::canView($user, 'stock')) {
            // Cùng tiêu chí với Present::lot: lô nhận trước mốc này là lô tồn quá số ngày cho phép.
            $agingBefore = MarketTime::today()->subDays((int) config('market.aging_days', 2))->utc()->toDateTimeString();
            $lots = Lot::query()->toBase()->whereIn('stall_id', $ids)->where('remaining_qty', '>', 0)->groupBy('stall_id')
                ->selectRaw('stall_id, COUNT(*) as lots_count')
                ->selectRaw('SUM(CASE WHEN received_at < ? THEN 1 ELSE 0 END) as aging_count', [$agingBefore])
                ->get()->keyBy('stall_id');
        }

        $open = CrmAccess::canView($user, 'shifts')
            ? Shift::query()->whereIn('stall_id', $ids)->where('status', ShiftStatus::Open)->orderBy('id')->get()->keyBy('stall_id')
            : null;
        $today = MarketTime::today()->toDateString();

        // Ca gần nhất của các ngày trước hôm nay, để cột "Ca hôm qua" ghi đã chốt lúc mấy giờ hay chưa chốt.
        $recent = CrmAccess::canView($user, 'shifts')
            ? Shift::query()->whereIn('stall_id', $ids)
                ->where('work_date', '<', $today)
                ->where('work_date', '>=', MarketTime::today()->subDays(14)->toDateString())
                ->orderByDesc('work_date')->orderByDesc('id')
                ->get()->unique('stall_id')->keyBy('stall_id')
            : null;

        return $stalls->map(function (Stall $stall) use ($debts, $lots, $open, $recent, $today): array {
            $row = CrmPresent::stallRef($stall) + ['staff_count' => (int) $stall->getAttribute('staff_count')];

            if ($debts !== null) {
                $row['customer_debt'] = (int) ($debts[$stall->id] ?? 0);
            }
            if ($lots !== null) {
                $row['lots_count'] = (int) ($lots->get($stall->id)->lots_count ?? 0);
                $row['aging_lots_count'] = (int) ($lots->get($stall->id)->aging_count ?? 0);
            }
            if ($open !== null) {
                /** @var Shift|null $shift */
                $shift = $open->get($stall->id);
                $row['open_shift'] = $shift === null ? null : [
                    'id' => $shift->id,
                    'work_date' => $shift->work_date->format('Y-m-d'),
                    // Ca của ngày trước hôm nay là ca đã tới lúc chốt.
                    'is_due' => $shift->work_date->format('Y-m-d') < $today,
                ];
            }
            if ($recent !== null) {
                /** @var Shift|null $last */
                $last = $recent->get($stall->id);
                $row['last_shift'] = $last === null ? null : [
                    'id' => $last->id,
                    'work_date' => $last->work_date->format('Y-m-d'),
                    'closed_at' => MarketTime::iso($last->closed_at),
                ];
            }

            return $row;
        })->all();
    }

    /** @return array{by_status: array<string, int>, total: int} */
    private function receiptCounts(User $user, ?int $stallId): array
    {
        $counts = CrmAccess::scope(Receipt::query(), $user)
            ->when($stallId !== null, fn ($q) => $q->where('stall_id', $stallId))
            ->toBase()->groupBy('status')->selectRaw('status, COUNT(*) as c')->pluck('c', 'status');

        $byStatus = [];
        foreach (ReceiptStatus::cases() as $status) {
            $byStatus[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        return ['by_status' => $byStatus, 'total' => array_sum($byStatus) - $byStatus[ReceiptStatus::Cancelled->value]];
    }

    /**
     * Khách đang nợ: tổng nợ, số khách, bốn khách nợ nhiều nhất và tổng nợ cuối mỗi ngày của kỳ để vẽ đường nhỏ.
     *
     * @return array{total: int, count: int, by_day: array<int, array{date: string, balance: int}>, top: array<int, array<string, mixed>>}
     */
    private function debtors(User $user, ?int $stallId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $query = CrmAccess::scope(Customer::query(), $user)
            ->when($stallId !== null, fn ($q) => $q->where('stall_id', $stallId))
            ->where('debt_balance', '>', 0);
        $total = (int) (clone $query)->sum('debt_balance');

        return [
            'total' => $total,
            'count' => (clone $query)->count(),
            'by_day' => $this->debtByDay($user, $stallId, $from, $to, $total),
            'top' => $query->with('stall:id,code,name')->orderByDesc('debt_balance')->orderBy('id')->limit(4)->get()
                ->map(fn (Customer $c): array => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'initials' => VietText::initials($c->name),
                    'stall' => CrmPresent::stallRef($c->stall),
                    'debt_balance' => $c->debt_balance,
                ])->all(),
        ];
    }

    /**
     * Tổng nợ cuối từng ngày của kỳ, lùi dần từ số nợ hiện tại theo các dòng sổ nợ phát sinh sau ngày đó.
     *
     * @return array<int, array{date: string, balance: int}>
     */
    private function debtByDay(User $user, ?int $stallId, CarbonImmutable $from, CarbonImmutable $to, int $total): array
    {
        $entries = CrmAccess::scope(DebtEntry::query(), $user)
            ->when($stallId !== null, fn ($q) => $q->where('stall_id', $stallId))
            ->where('occurred_at', '>=', $from->startOfDay()->utc())
            ->get(['amount', 'occurred_at']);

        $perDay = [];
        foreach ($entries as $entry) {
            $day = MarketTime::local($entry->occurred_at)->toDateString();
            $perDay[$day] = ($perDay[$day] ?? 0) + $entry->amount;
        }

        // Phát sinh sau ngày cuối kỳ không thuộc kỳ, trừ ra trước để có số nợ cuối ngày cuối.
        $last = $to->toDateString();
        $balance = $total;
        foreach ($perDay as $day => $amount) {
            if ($day > $last) {
                $balance -= $amount;
            }
        }

        $rows = [];
        for ($day = $to; $day->greaterThanOrEqualTo($from); $day = $day->subDay()) {
            $key = $day->toDateString();
            $rows[] = ['date' => $key, 'balance' => $balance];
            $balance -= $perDay[$key] ?? 0;
        }

        return array_reverse($rows);
    }

    /**
     * Các khoản nhà cung cấp chưa trả. Khoản còn dòng thiếu giá vốn chưa có số tiền nên đếm riêng.
     *
     * @return array{count: int, amount: int, waiting_count: int}
     */
    private function unpaid(User $user, ?int $stallId): array
    {
        $rows = CrmAccess::scope($this->payables->query(), $user, 'receipts.stall_id')
            ->when($stallId !== null, fn ($q) => $q->where('receipts.stall_id', $stallId))
            ->whereNull('sp.id')
            ->get();
        $ready = $rows->filter(fn (\stdClass $row): bool => (int) $row->missing_cost === 0);

        return [
            'count' => $ready->count(),
            'amount' => (int) round((float) $ready->sum('amount')),
            'waiting_count' => $rows->count() - $ready->count(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function recentActivity(User $user, ?int $stallId): array
    {
        $logs = ActivityController::visible(ActivityLog::query(), $user)
            ->when($stallId !== null, fn ($q) => $q->where('stall_id', $stallId))
            ->where('action', '!=', 'auth.login')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        return CrmPresent::activities($logs);
    }
}
