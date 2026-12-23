<?php

namespace App\Http\Controllers\Crm;

use App\Enums\PaymentMethod;
use App\Enums\ReceiptStatus;
use App\Http\Middleware\EnsureCrmAccess;
use App\Models\Receipt;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\HubProfitService;
use App\Services\Crm\PayableService;
use App\Support\MarketTime;
use App\Support\Qty;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Hai trang trong nhóm Tổng quan, cạnh Tổng quan vựa ({@see DashboardController}). Cùng bộ lọc kỳ và vựa, so với kỳ
 * trước dài bằng kỳ này.
 *
 * - Tổng quan thương lái: lợi nhuận thương lái (theo ngày vựa nhận hàng), chi phí phát sinh của phiếu nhập (theo ngày
 *   phiếu), tổng chi từ phiếu chi (theo ngày tạo phiếu) và phiếu nhập. Mở được khi có quyền xem Lợi nhuận thương lái
 *   hoặc Phiếu nhập; khối không có quyền là null. Chi phí phát sinh đi cùng khối lợi nhuận vì cùng cần quyền giá vốn;
 *   tổng chi theo quyền Phiếu chi.
 * - Tổng quan NCC: tiền hàng nhập theo giá vốn, đã trả và còn nợ từng nhà cung cấp. Cần quyền Công nợ nhà cung cấp
 *   (kiểm ở route), vốn chỉ có khi được xem giá vốn. Lọc theo một nhà cung cấp thay cho lọc vựa; vẫn chỉ tính các vựa
 *   trong phạm vi người xem.
 */
class OverviewController extends CrmController
{
    /** Số dòng của mỗi danh sách xếp hạng (nhà cung cấp, sản phẩm). */
    private const TOP = 5;

    public function __construct(
        private readonly HubProfitService $hub,
        private readonly PayableService $payables,
    ) {}

    public function hub(Request $request): Response
    {
        $user = $this->user($request);
        $canHub = CrmAccess::canView($user, 'reports_hub');
        $canReceipts = CrmAccess::canView($user, 'receipts');
        if (! $canHub && ! $canReceipts) {
            abort(403, EnsureCrmAccess::reason($user, 'reports_hub'));
        }

        $stallId = $this->stallFilter($request);
        [$from, $to, $prevFrom, $prevTo] = $this->comparedRange($request, 7);

        return Inertia::render('crm/overview/Hub', [
            'filters' => $this->overviewFilters($from, $to, $prevFrom, $prevTo, $stallId),
            'hub' => $canHub ? $this->hubProfit($user, $from, $to, $prevFrom, $prevTo, $stallId) : null,
            'expenses' => $canHub ? $this->receiptExpenses($user, $from, $to, $prevFrom, $prevTo, $stallId) : null,
            'vouchers' => CrmAccess::canView($user, 'expenses') ? $this->expenseVouchers($from, $to, $prevFrom, $prevTo) : null,
            'receipts' => $canReceipts ? $this->receiptCounts($user, $from, $to, $stallId) : null,
        ]);
    }

    public function suppliers(Request $request): Response
    {
        $user = $this->user($request);
        $supplierId = $request->integer('supplier_id') ?: null;
        abort_if($supplierId !== null && ! Supplier::query()->whereKey($supplierId)->exists(), 404);
        [$from, $to, $prevFrom, $prevTo] = $this->comparedRange($request, 30);

        $base = fn (): Builder => CrmAccess::scope($this->payables->query(), $user, 'receipts.stall_id')
            ->when($supplierId !== null, fn (Builder $b) => $b->where('lots.supplier_id', $supplierId));

        // Còn nợ: mọi khoản chưa đánh dấu trả, không theo kỳ.
        $unpaid = $base()->whereNull('sp.id')->orderBy('receipts.received_at')->orderBy('lots.receipt_id')->get();
        // Trong kỳ: hàng vựa nhận (theo giá vốn) và tiền đã trả (theo ngày trả).
        $bought = $this->receivedBetween($base(), $from, $to)->get();
        $paid = $this->paidBetween($base(), $from, $to)->get();
        $prevBought = $this->receivedBetween($base(), $prevFrom, $prevTo)->get();
        $prevPaid = $this->paidBetween($base(), $prevFrom, $prevTo)->get();

        $ready = $unpaid->filter(fn (\stdClass $row): bool => self::priced($row));
        $oldest = $ready->first();

        return Inertia::render('crm/overview/Suppliers', [
            'filters' => $this->overviewFilters($from, $to, $prevFrom, $prevTo, null) + ['supplier_id' => $supplierId],
            'supplier_options' => $this->supplierOptions($supplierId !== null ? [$supplierId] : []),
            'summary' => [
                'unpaid_amount' => self::sum($ready),
                'unpaid_count' => $ready->count(),
                'unpaid_suppliers' => $ready->pluck('supplier_id')->unique()->count(),
                // Khoản còn dòng thiếu giá vốn chưa tính được tiền nên chưa trả được.
                'waiting_count' => $unpaid->count() - $ready->count(),
                'oldest' => $oldest === null || $oldest->received_at === null ? null : [
                    'days' => MarketTime::ageDays(new \DateTimeImmutable($oldest->received_at.' UTC')),
                    'receipt_code' => $oldest->code,
                    'supplier_id' => (int) $oldest->supplier_id,
                ],
                'bought_amount' => self::sum($bought->filter(fn (\stdClass $row): bool => self::priced($row))),
                'bought_waiting_count' => $bought->reject(fn (\stdClass $row): bool => self::priced($row))->count(),
                'previous_bought_amount' => self::sum($prevBought->filter(fn (\stdClass $row): bool => self::priced($row))),
                'paid_amount' => (int) $paid->sum('paid_amount'),
                'paid_count' => $paid->count(),
                'paid_transfer_amount' => (int) $paid->where('paid_method', PaymentMethod::Transfer->value)->sum('paid_amount'),
                'previous_paid_amount' => (int) $prevPaid->sum('paid_amount'),
                // Phần nhà cung cấp bớt lúc trả, không nằm trong paid_amount.
                'discount_amount' => (int) $paid->sum('discount_amount'),
            ],
            'by_day' => $this->moneyByDay($bought, $paid, $from, $to),
            'previous_by_day' => $this->moneyByDay($prevBought, $prevPaid, $prevFrom, $prevTo),
            'suppliers' => $this->supplierRows($unpaid, $bought, $paid),
            'products' => $this->deliveredProducts($user, $from, $to, $supplierId),
        ]);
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

        // Tiền hàng và giá vốn chỉ cộng dòng đủ hai giá, để lợi nhuận đúng bằng hiệu của hai số.
        $priced = fn (array $rows, string $key): int => array_sum(array_map(
            fn (array $row): int => $row['price_status'] === 'complete' ? (int) $row[$key] : 0,
            $rows,
        ));
        // Lãi nhiều trước; nhóm chưa có dòng nào đủ giá (profit null) đứng cuối.
        $byProfit = function (array $rows): array {
            usort($rows, fn (array $a, array $b): int => ($b['profit'] ?? PHP_INT_MIN) <=> ($a['profit'] ?? PHP_INT_MIN));

            return $rows;
        };

        return [
            'profit' => $current['summary']['profit'],
            'previous_profit' => $previous['summary']['profit'],
            'missing_prices' => $current['summary']['missing_prices'],
            'lots_count' => $current['summary']['lots_count'],
            'previous_lots_count' => $previous['summary']['lots_count'],
            'bao_value' => $priced($current['rows'], 'bao_value'),
            'previous_bao_value' => $priced($previous['rows'], 'bao_value'),
            'cost_value' => $priced($current['rows'], 'cost_value'),
            'previous_cost_value' => $priced($previous['rows'], 'cost_value'),
            // Tiền nhà cung cấp bớt lúc trả, theo ngày trả. Bớt trên cả khoản chứ không theo lô nên không cộng vào profit.
            'supplier_discount' => (int) $this->paidBetween(
                CrmAccess::scope(DB::table('supplier_payments as sp')->join('receipts', 'receipts.id', '=', 'sp.receipt_id'), $user, 'receipts.stall_id')
                    ->when($stallId !== null, fn (Builder $q) => $q->where('receipts.stall_id', $stallId)),
                $from,
                $to,
            )->sum('sp.discount_amount'),
            'by_day' => $current['by_day'],
            'previous_by_day' => $previous['by_day'],
            'by_stall' => $byProfit($current['by_stall']),
            'by_supplier' => array_slice($byProfit($current['by_supplier']), 0, self::TOP),
            'by_product' => array_slice($byProfit($current['by_product']), 0, self::TOP),
        ];
    }

    /**
     * Chi phí phát sinh của phiếu nhập trong kỳ, theo ngày phiếu, không tính phiếu đã hủy.
     *
     * @return array{total: int, previous_total: int, count: int, receipts_count: int, by_kind: array<int, array{kind: string, amount: int, count: int}>, by_day: array<int, array{date: string, amount: int}>}
     */
    private function receiptExpenses(User $user, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $prevFrom, CarbonImmutable $prevTo, ?int $stallId): array
    {
        $base = fn (CarbonImmutable $a, CarbonImmutable $b): Builder => CrmAccess::scope(
            DB::table('receipt_expenses')->join('receipts', 'receipts.id', '=', 'receipt_expenses.receipt_id'),
            $user,
            'receipts.stall_id',
        )
            ->when($stallId !== null, fn (Builder $q) => $q->where('receipts.stall_id', $stallId))
            ->where('receipts.status', '!=', ReceiptStatus::Cancelled->value)
            ->whereDate('receipts.receipt_date', '>=', $a->toDateString())
            ->whereDate('receipts.receipt_date', '<=', $b->toDateString());

        $rows = $base($from, $to)
            ->select('receipt_expenses.kind', 'receipt_expenses.amount', 'receipt_expenses.receipt_id', 'receipts.receipt_date')
            ->get();

        // Gộp loại chi không phân biệt hoa thường và khoảng trắng thừa, giữ cách viết gặp đầu tiên.
        $byKind = [];
        foreach ($rows as $row) {
            $key = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $row->kind)) ?? '');
            $byKind[$key] ??= ['kind' => (string) $row->kind, 'amount' => 0, 'count' => 0];
            $byKind[$key]['amount'] += (int) $row->amount;
            $byKind[$key]['count']++;
        }
        usort($byKind, fn (array $a, array $b): int => $b['amount'] <=> $a['amount']);

        $byDay = [];
        foreach ($rows as $row) {
            $date = substr((string) $row->receipt_date, 0, 10);
            $byDay[$date] = ($byDay[$date] ?? 0) + (int) $row->amount;
        }
        ksort($byDay);

        return [
            'total' => (int) $rows->sum('amount'),
            'previous_total' => (int) $base($prevFrom, $prevTo)->sum('receipt_expenses.amount'),
            'count' => $rows->count(),
            'receipts_count' => $rows->pluck('receipt_id')->unique()->count(),
            'by_kind' => $byKind,
            'by_day' => array_map(fn (string $date, int $amount): array => ['date' => $date, 'amount' => $amount], array_keys($byDay), $byDay),
        ];
    }

    /**
     * Tổng chi trong kỳ, lấy từ phiếu chi (mục Công nợ) theo ngày tạo phiếu. Phiếu chi là khoản chung của thương lái,
     * không thuộc vựa nào, nên không đổi theo ô lọc vựa.
     *
     * @return array{total: int, previous_total: int, count: int, by_day: array<int, array{date: string, amount: int}>}
     */
    private function expenseVouchers(CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $prevFrom, CarbonImmutable $prevTo): array
    {
        $between = fn (CarbonImmutable $a, CarbonImmutable $b): Builder => DB::table('expense_vouchers')
            ->where('created_at', '>=', $a->startOfDay()->utc())
            ->where('created_at', '<', $b->startOfDay()->addDay()->utc());

        $rows = $between($from, $to)->get(['amount', 'created_at']);

        $byDay = [];
        foreach ($rows as $row) {
            $date = MarketTime::local(CarbonImmutable::parse((string) $row->created_at, 'UTC'))->toDateString();
            $byDay[$date] = ($byDay[$date] ?? 0) + (int) $row->amount;
        }
        ksort($byDay);

        return [
            'total' => (int) $rows->sum('amount'),
            'previous_total' => (int) $between($prevFrom, $prevTo)->sum('amount'),
            'count' => $rows->count(),
            'by_day' => array_map(fn (string $date, int $amount): array => ['date' => $date, 'amount' => $amount], array_keys($byDay), $byDay),
        ];
    }

    /**
     * Phiếu theo trạng thái (hiện tại) và số phiếu vựa nhận hàng trong kỳ.
     *
     * @return array{by_status: array<string, int>, total: int, received_in_period: int}
     */
    private function receiptCounts(User $user, CarbonImmutable $from, CarbonImmutable $to, ?int $stallId): array
    {
        $scoped = fn () => CrmAccess::scope(Receipt::query(), $user)
            ->when($stallId !== null, fn ($q) => $q->where('stall_id', $stallId));
        $counts = $scoped()->toBase()->groupBy('status')->selectRaw('status, COUNT(*) as c')->pluck('c', 'status');

        $byStatus = [];
        foreach (ReceiptStatus::cases() as $status) {
            $byStatus[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        return [
            'by_status' => $byStatus,
            'total' => array_sum($byStatus) - $byStatus[ReceiptStatus::Cancelled->value],
            'received_in_period' => $scoped()
                ->where('received_at', '>=', $from->startOfDay()->utc())
                ->where('received_at', '<', $to->startOfDay()->addDay()->utc())
                ->count(),
        ];
    }

    /**
     * Sản phẩm nhà cung cấp đã giao trong kỳ (theo ngày vựa nhận hàng): số thực nhận sau điều chỉnh theo đơn vị gốc
     * và tiền nhập theo giá vốn. Lô chưa có giá vốn không cộng tiền, đếm vào missing_cost. Tiền nhiều trước.
     *
     * @return array<int, array{product_id: int, name: string, base_unit: string, qty: int|float|null, lots_count: int, missing_cost: int, amount: int, suppliers_count: int}>
     */
    private function deliveredProducts(User $user, CarbonImmutable $from, CarbonImmutable $to, ?int $supplierId): array
    {
        $query = DB::table('lots')
            ->join('receipts', 'receipts.id', '=', 'lots.receipt_id')
            ->join('products', 'products.id', '=', 'lots.product_id')
            ->whereNotNull('lots.supplier_id')
            ->when($supplierId !== null, fn (Builder $q) => $q->where('lots.supplier_id', $supplierId));

        return $this->receivedBetween(CrmAccess::scope($query, $user, 'receipts.stall_id'), $from, $to)
            ->groupBy('lots.product_id', 'products.name', 'products.base_unit')
            ->select([
                'lots.product_id', 'products.name', 'products.base_unit',
                DB::raw('SUM(lots.received_qty + lots.adjusted_qty) as qty'),
                DB::raw('COUNT(lots.id) as lots_count'),
                DB::raw('COUNT(DISTINCT lots.supplier_id) as suppliers_count'),
                DB::raw('SUM(CASE WHEN lots.cost_price IS NULL THEN 1 ELSE 0 END) as missing_cost'),
                DB::raw('SUM(CASE WHEN lots.cost_price IS NULL THEN 0 ELSE '.PayableService::AMOUNT_SQL.' END) as amount'),
            ])
            ->get()
            ->map(fn (\stdClass $row): array => [
                'product_id' => (int) $row->product_id,
                'name' => (string) $row->name,
                'base_unit' => (string) $row->base_unit,
                'qty' => Qty::num(Qty::milli($row->qty)),
                'lots_count' => (int) $row->lots_count,
                'missing_cost' => (int) $row->missing_cost,
                'amount' => (int) round((float) $row->amount),
                'suppliers_count' => (int) $row->suppliers_count,
            ])
            ->sortBy([['amount', 'desc'], ['name', 'asc']])
            ->values()
            ->all();
    }

    private function receivedBetween(Builder $query, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $query->where('receipts.received_at', '>=', $from->startOfDay()->utc())
            ->where('receipts.received_at', '<', $to->startOfDay()->addDay()->utc());
    }

    private function paidBetween(Builder $query, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $query->whereNotNull('sp.id')
            ->whereDate('sp.paid_on', '>=', $from->toDateString())
            ->whereDate('sp.paid_on', '<=', $to->toDateString());
    }

    /** Khoản đã có đủ giá vốn nên tính được tiền. */
    private static function priced(\stdClass $row): bool
    {
        return (int) $row->missing_cost === 0;
    }

    /** @param  Collection<int, \stdClass>  $rows */
    private static function sum(Collection $rows): int
    {
        return (int) round((float) $rows->sum('amount'));
    }

    /**
     * Tiền hàng nhận (giá vốn, khoản đủ giá) và tiền đã trả của từng ngày trong kỳ.
     *
     * @param  Collection<int, \stdClass>  $bought
     * @param  Collection<int, \stdClass>  $paid
     * @return array<int, array{date: string, bought: int, paid: int}>
     */
    private function moneyByDay(Collection $bought, Collection $paid, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $boughtByDay = [];
        foreach ($bought as $row) {
            if ($row->received_at !== null && self::priced($row)) {
                $day = MarketTime::local(CarbonImmutable::parse($row->received_at, 'UTC'))->toDateString();
                $boughtByDay[$day] = ($boughtByDay[$day] ?? 0) + (float) $row->amount;
            }
        }

        $paidByDay = [];
        foreach ($paid as $row) {
            $day = substr((string) $row->paid_on, 0, 10);
            $paidByDay[$day] = ($paidByDay[$day] ?? 0) + (int) $row->paid_amount;
        }

        $rows = [];
        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $key = $day->toDateString();
            $rows[] = ['date' => $key, 'bought' => (int) round($boughtByDay[$key] ?? 0), 'paid' => $paidByDay[$key] ?? 0];
        }

        return $rows;
    }

    /**
     * Từng nhà cung cấp có khoản còn nợ, hàng nhận hay tiền trả trong kỳ; nợ nhiều trước.
     *
     * @param  Collection<int, \stdClass>  $unpaid
     * @param  Collection<int, \stdClass>  $bought
     * @param  Collection<int, \stdClass>  $paid
     * @return array<int, array<string, mixed>>
     */
    private function supplierRows(Collection $unpaid, Collection $bought, Collection $paid): array
    {
        $ids = $unpaid->pluck('supplier_id')->merge($bought->pluck('supplier_id'))->merge($paid->pluck('supplier_id'))
            ->map(fn ($id): int => (int) $id)->unique()->values();
        $names = Supplier::query()->whereIn('id', $ids)->pluck('name', 'id');
        $group = fn (Collection $rows): Collection => $rows->groupBy(fn (\stdClass $row): int => (int) $row->supplier_id);
        [$unpaidBy, $boughtBy, $paidBy] = [$group($unpaid), $group($bought), $group($paid)];

        return $ids->map(function (int $id) use ($names, $unpaidBy, $boughtBy, $paidBy): array {
            /** @var Collection<int, \stdClass> $owed */
            $owed = $unpaidBy->get($id, collect());
            $ready = $owed->filter(fn (\stdClass $row): bool => self::priced($row));
            /** @var Collection<int, \stdClass> $in */
            $in = $boughtBy->get($id, collect());
            $first = $ready->first();

            return [
                'id' => $id,
                'name' => (string) ($names[$id] ?? ''),
                'unpaid_amount' => self::sum($ready),
                'unpaid_count' => $ready->count(),
                'waiting_count' => $owed->count() - $ready->count(),
                'oldest_received_at' => $first?->received_at === null ? null : MarketTime::iso(new \DateTimeImmutable($first->received_at.' UTC')),
                'bought_amount' => self::sum($in->filter(fn (\stdClass $row): bool => self::priced($row))),
                'paid_amount' => (int) $paidBy->get($id, collect())->sum('paid_amount'),
                'discount_amount' => (int) $paidBy->get($id, collect())->sum('discount_amount'),
            ];
        })->sortBy([
            fn (array $a, array $b): int => $b['unpaid_amount'] <=> $a['unpaid_amount'],
            fn (array $a, array $b): int => $b['bought_amount'] <=> $a['bought_amount'],
            fn (array $a, array $b): int => strcmp($a['name'], $b['name']),
        ])->values()->all();
    }
}
