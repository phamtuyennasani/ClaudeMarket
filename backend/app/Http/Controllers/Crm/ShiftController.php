<?php

namespace App\Http\Controllers\Crm;

use App\Enums\ShiftExpenseKind;
use App\Enums\ShiftStatus;
use App\Exceptions\DomainException;
use App\Http\Presenters\CrmPresent;
use App\Http\Presenters\Present;
use App\Models\DebtCollection;
use App\Models\Lot;
use App\Models\LotRepack;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\ShiftCount;
use App\Models\User;
use App\Services\Crm\CrmAccess;
use App\Services\MetricsService;
use App\Services\ShiftService;
use App\Support\MarketSettings;
use App\Support\MarketTime;
use App\Support\Qty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** T10 Ca và chốt ca, H11 Chốt ca thay, T11 Chi tiết ca và thương lái xác nhận ca. */
class ShiftController extends CrmController
{
    public function __construct(
        private readonly ShiftService $shifts,
        private readonly MetricsService $metrics,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $stallId = $this->stallFilter($request);
        $from = $this->day($request, 'from');
        $to = $this->day($request, 'to');
        $slot = $this->slotFilter($request);
        // Ô lọc trạng thái gộp cả trạng thái ca lẫn việc xác nhận: pending và confirmed là ca đã chốt.
        $filter = $request->string('status')->toString();
        $confirm = in_array($filter, ['pending', 'confirmed'], true) ? $filter : null;
        $status = $confirm !== null ? ShiftStatus::Closed : ShiftStatus::tryFrom($filter);

        $page = CrmAccess::scope(Shift::query(), $user)
            ->when($stallId !== null, fn ($b) => $b->where('stall_id', $stallId))
            ->when($status !== null, fn ($b) => $b->where('status', $status))
            ->when($confirm === 'pending', fn ($b) => $b->whereNull('confirmed_at'))
            ->when($confirm === 'confirmed', fn ($b) => $b->whereNotNull('confirmed_at'))
            ->when($slot !== null, fn ($b) => $b->where('slot', $slot))
            ->when($from !== null, fn ($b) => $b->whereDate('work_date', '>=', $from->toDateString()))
            ->when($to !== null, fn ($b) => $b->whereDate('work_date', '<=', $to->toDateString()))
            ->with(['stall', 'closer', 'confirmer'])
            ->orderByDesc('work_date')
            ->orderBy('stall_id')
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        // Ca đang mở chưa có số liệu chốt: tính số đơn, doanh thu, tiền đã thu tới lúc này.
        $openIds = collect($page->items())->filter(fn (Shift $s): bool => $s->isOpen())->map(fn (Shift $s): int => $s->id)->values()->all();
        $live = $this->metrics->perShift($openIds);
        $canClose = CrmAccess::canAct($user, 'shifts');

        // Dải chỉ số ở đầu trang: tính trên mọi ca trong phạm vi, không phụ thuộc trang đang xem.
        $today = MarketTime::today();
        $scoped = fn () => CrmAccess::scope(Shift::query(), $user)->when($stallId !== null, fn ($b) => $b->where('stall_id', $stallId));
        $open = $scoped()->where('status', ShiftStatus::Open)->with('stall')->orderByDesc('work_date')->orderBy('stall_id')->get();
        $due = $open->filter(fn (Shift $s): bool => $s->isDue())->values();
        $closedToday = $scoped()->where('status', ShiftStatus::Closed)->where('closed_at', '>=', $today->utc())->orderBy('closed_at')->get();

        $pending = $scoped()->where('status', ShiftStatus::Closed)->whereNull('confirmed_at');
        $pendingOldest = (clone $pending)->orderBy('work_date')->orderBy('id')->first();

        $closedIds = $closedToday->map(fn (Shift $s): int => $s->id)->all();
        $shrink = $this->shrinkCounts(array_values(array_unique([...array_map(fn (Shift $s): int => $s->id, $page->items()), ...$closedIds])));

        return Inertia::render('crm/shifts/Index', [
            // Giờ CRM bắt đầu báo vựa chưa chốt ca, hiện trong câu mô tả đầu trang.
            'alert_time' => MarketSettings::get('close_alert_time'),
            'morning_alert_time' => MarketSettings::get('morning_alert_time'),
            'two_shifts' => $this->usesTwoShifts($request),
            'summary' => [
                'open_count' => $open->count(),
                'open_by_label' => $open->groupBy(fn (Shift $s): string => $s->label())
                    ->map(fn ($items, string $label): array => ['label' => $label, 'count' => $items->count()])->values()->all(),
                'due' => $due->map(fn (Shift $s): array => ['stall' => $s->stall?->name, 'label' => $s->shortLabel()])->all(),
                'closed_today' => [
                    'count' => $closedToday->count(),
                    'first' => MarketTime::iso($closedToday->first()?->closed_at),
                    'last' => MarketTime::iso($closedToday->last()?->closed_at),
                    'by_label' => $closedToday->groupBy(fn (Shift $s): string => $s->shortLabel())
                        ->map(fn ($items, string $label): array => ['label' => $label, 'count' => $items->count()])->values()->all(),
                    'shrink_qty' => Qty::num((int) $closedToday->sum('shrink_qty')),
                    'shrink_units' => self::unitTotals($shrink->whereIn('shift_id', $closedIds)),
                ],
                // Ca đã chốt, chờ thương lái nhận tiền và xác nhận.
                'pending' => [
                    'count' => (clone $pending)->count(),
                    // Tiền phải nộp của mỗi ca là tiền đã thu trừ tổng chi của vựa.
                    'due_amount' => (int) (clone $pending)->sum('collected') - (int) (clone $pending)->sum('expenses_total'),
                    'oldest' => $pendingOldest?->shortLabel(),
                ],
            ],
            'shifts' => $this->paged($page, fn (Shift $shift): array => $this->row($shift, $live[$shift->id] ?? null, $canClose)
                + ['shrink_units' => self::unitTotals($shrink->where('shift_id', $shift->id))]),
            'closing' => $request->integer('close') > 0 ? $this->countSheet($user, $request->integer('close')) : null,
            'filters' => $this->filters($request, ['stall_id', 'status', 'slot', 'from', 'to']),
        ]);
    }

    public function show(Request $request, Shift $shift): Response
    {
        $user = $this->user($request);
        CrmAccess::assertStall($user, $shift->stall_id);
        $shift->load(['stall', 'closer', 'confirmer', 'counts.lot.product', 'spoils.lot.product', 'spoils.user', 'expenses']);

        $stats = $this->metrics->forShift($shift);

        // Bán ròng và lợi nhuận vựa theo từng lô trong ca. Lô chưa có giá cho lái thì lợi nhuận để trống.
        $rows = $this->metrics->lotRows([$shift->id]);
        $lots = Lot::query()->whereIn('id', array_column($rows, 'lot_id'))->with('product')->get()->keyBy('id');

        return Inertia::render('crm/shifts/Show', [
            'shift' => $this->row($shift, $shift->isOpen() ? $stats : null, CrmAccess::canAct($user, 'shifts')),
            'stats' => $stats,
            'offline_before' => $this->offlineBefore($shift),
            'counts' => $shift->counts->map(fn (ShiftCount $count): array => StockController::count($count))->all(),
            // Hàng hư bỏ khi phân lại hàng trong ca, đã trừ khỏi tồn trước lúc chốt.
            'spoils' => $shift->spoils->map(fn (LotRepack $repack): array => StockController::spoil($repack))->all(),
            'lots' => collect($rows)->map(function (array $row) use ($lots): array {
                /** @var Lot|null $lot */
                $lot = $lots->get($row['lot_id']);

                return [
                    'lot_id' => $row['lot_id'],
                    'lot_code' => $lot?->code,
                    'product_name' => $lot?->product->name,
                    'base_unit' => $lot?->product->base_unit,
                    'sold_qty' => Qty::num($row['base_qty']),
                    'spoiled_qty' => Qty::num($row['spoiled_qty']),
                    'amount' => $row['amount'],
                    'profit' => $row['profit'],
                ];
            })->sortByDesc('amount')->values()->all(),
        ]);
    }

    /**
     * H11 Chốt ca thay vựa. Không gửi dòng nào thì lấy tồn trên sổ làm số chốt, tức không có hao hụt.
     * Có gửi thì mỗi lô còn hàng phải có số trên sổ đã thấy và số đếm, lô hao hụt phải kèm ghi chú.
     * Các khoản vựa chi trong ca (vựa báo cho thương lái) ghi giống chốt ca trên app.
     */
    public function close(Request $request, Shift $shift): RedirectResponse
    {
        $user = $this->user($request);
        CrmAccess::assertStall($user, $shift->stall_id);

        /** @var array{lines?: array<int, array{lot_id: int, book_qty: int|float|string, counted_qty: int|float|string, note?: string|null}>|null, expenses?: array<int, array{kind: string, name?: string|null, amount: int, note?: string|null}>|null} $data */
        $data = $request->validate([
            'lines' => ['nullable', 'array', 'max:1000'],
            'lines.*.lot_id' => ['required', 'integer', 'distinct'],
            'lines.*.book_qty' => ['required', 'numeric', 'min:0'],
            'lines.*.counted_qty' => ['required', 'numeric', 'min:0'],
            'lines.*.note' => ['nullable', 'string', 'max:500'],
            // Các khoản vựa chi trong ca. Khoản cố định để 0 thì bỏ qua; khoản khác (other) phải có tên.
            'expenses' => ['nullable', 'array', 'max:50'],
            'expenses.*.kind' => ['required', Rule::enum(ShiftExpenseKind::class)],
            'expenses.*.name' => ['nullable', 'required_if:expenses.*.kind,other', 'string', 'max:100'],
            'expenses.*.amount' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'expenses.*.note' => ['nullable', 'string', 'max:500'],
        ]);

        $stall = $shift->stall()->firstOrFail();
        if (! $shift->isOpen() || $this->shifts->current($stall)->id !== $shift->id) {
            throw DomainException::conflict('Ca này đã được chốt. Tải lại trang để xem ca đang mở của vựa.', 'SHIFT_ALREADY_CLOSED');
        }

        $lines = $data['lines'] ?? null;
        $lines ??= Lot::query()->where('stall_id', $stall->id)->where('remaining_qty', '>', 0)->get()
            ->map(fn (Lot $lot): array => [
                'lot_id' => $lot->id,
                'book_qty' => Qty::num($lot->remaining_qty),
                'counted_qty' => Qty::num($lot->remaining_qty),
            ])->all();

        $closed = $this->shifts->close($stall, $user, $lines, $data['expenses'] ?? [], $shift->id)['closed'];

        return redirect()->route('crm.shifts.show', $closed)
            ->with('success', sprintf('Đã chốt thay %s %s.', $stall->name, lcfirst($closed->label())));
    }

    /**
     * Thương lái xác nhận ca đã chốt: nhập tiền thực nhận, khác tiền phải nộp thì bắt buộc ghi chú.
     * Số liệu của ca không đổi; tồn lệch thì lập phiếu điều chỉnh tồn riêng.
     */
    public function confirm(Request $request, Shift $shift): RedirectResponse
    {
        $user = $this->user($request);
        CrmAccess::assertStall($user, $shift->stall_id);

        /** @var array{received_amount: int, note?: string|null} $data */
        $data = $request->validate([
            'received_amount' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $shift = $this->shifts->confirm($shift, $user, (int) $data['received_amount'], $data['note'] ?? null);

        return back()->with('success', sprintf(
            'Đã xác nhận %s của %s.',
            lcfirst($shift->label()),
            $shift->stall()->value('name') ?? 'vựa',
        ));
    }

    /**
     * @param  array<string, int>|null  $live  Số liệu tới lúc này của ca đang mở.
     * @return array<string, mixed>
     */
    private function row(Shift $shift, ?array $live, bool $canAct): array
    {
        $data = Present::shift($shift);
        if ($live !== null) {
            $data['orders_count'] = $live['orders_count'];
            $data['revenue'] = $live['revenue'];
            $data['collected'] = $live['collected'];
        }

        // Cùng luật với app của vựa: ca cả ngày sáng mai mới chốt được, ca sáng và ca tối từ gần hết ca.
        $due = $shift->isDue();

        return $data + [
            'short_label' => $shift->shortLabel(),
            'stall' => CrmPresent::stallRef($shift->stall),
            'is_due' => $due,
            'can_close' => $canAct && $due,
            'can_confirm' => $canAct && $shift->isPendingConfirm(),
        ];
    }

    /**
     * Đơn bán và lần thu nợ làm lúc mất mạng trước khi ca này mở: máy có mạng lại sau khi ca trước đã chốt nên
     * chúng vào ca này, trong khi tiền do người của ca trước giữ. Lần thu đã đảo thì không tính.
     *
     * @return array{sales_count: int, collections_count: int, amount: int}
     */
    private function offlineBefore(Shift $shift): array
    {
        $sales = Sale::query()->where('shift_id', $shift->id)->where('offline_at', '<', $shift->opened_at);
        $collections = DebtCollection::query()->where('shift_id', $shift->id)->where('offline_at', '<', $shift->opened_at)->whereNull('reversed_at');

        return [
            'sales_count' => (clone $sales)->count(),
            // Tiền dư của đơn trả nợ cũ cũng là một lần thu: cộng tiền, nhưng không đếm riêng vì đã đếm đơn.
            'collections_count' => (clone $collections)->whereNull('sale_id')->count(),
            'amount' => (int) $sales->sum('paid_amount') + (int) $collections->sum('amount'),
        ];
    }

    /**
     * Hao hụt của những ca đã cho: đếm thiếu lúc chốt và hàng hư bỏ khi phân lại hàng.
     *
     * @param  list<int>  $shiftIds
     * @return Collection<int, array{shift_id: int, unit: string, qty: int}>
     */
    private function shrinkCounts(array $shiftIds): Collection
    {
        if ($shiftIds === []) {
            return new Collection;
        }

        $counts = ShiftCount::query()->whereIn('shift_id', $shiftIds)->where('shrink_qty', '>', 0)->with('lot.product')->get()->toBase()
            ->map(fn (ShiftCount $c): array => ['shift_id' => $c->shift_id, 'unit' => (string) $c->lot?->product?->base_unit, 'qty' => (int) $c->shrink_qty]);
        $spoils = LotRepack::query()->whereIn('shift_id', $shiftIds)->where('spoiled_qty', '>', 0)->with('lot.product')->get()->toBase()
            ->map(fn (LotRepack $r): array => ['shift_id' => $r->shift_id, 'unit' => (string) $r->lot?->product?->base_unit, 'qty' => (int) $r->spoiled_qty]);

        return $counts->concat($spoils);
    }

    /**
     * Hao hụt cộng theo đơn vị gốc, vì không cộng lẫn kg với bó được.
     *
     * @param  Collection<int, array{shift_id: int, unit: string, qty: int}>  $counts
     * @return list<array{unit: string, qty: int|float|null}>
     */
    private static function unitTotals(Collection $counts): array
    {
        return array_values($counts
            ->groupBy('unit')
            ->map(fn (Collection $items, string $unit): array => ['unit' => $unit, 'qty' => Qty::num((int) $items->sum('qty'))])
            ->sortKeys()
            ->all());
    }

    /**
     * Bảng đếm để chốt thay: mọi lô còn hàng của vựa kèm số trên sổ lúc này.
     *
     * @return array<string, mixed>
     */
    private function countSheet(User $user, int $shiftId): array
    {
        $shift = Shift::query()->with('stall')->findOrFail($shiftId);
        CrmAccess::assertStall($user, $shift->stall_id);

        $lots = $shift->isOpen()
            ? Lot::query()->where('stall_id', $shift->stall_id)->where('remaining_qty', '>', 0)->with('product')
                ->orderBy('product_id')->orderBy('received_at')->orderBy('id')->get()
            : collect();

        return [
            'shift' => $this->row($shift, $shift->isOpen() ? $this->metrics->forShift($shift) : null, CrmAccess::canAct($user, 'shifts')),
            'lines' => $lots->map(fn (Lot $lot): array => [
                'lot_id' => $lot->id,
                'lot_code' => $lot->code,
                'product_name' => $lot->product->name,
                'base_unit' => $lot->product->base_unit,
                'packaging_label' => $lot->packaging_label,
                'received_at' => MarketTime::iso($lot->received_at),
                'book_qty' => Qty::num($lot->remaining_qty),
            ])->values()->all(),
            // Đơn còn món chưa chốt giá: phải nhập giá trước rồi mới chốt được.
            'unpriced_sales' => $shift->isOpen()
                ? $this->shifts->unpricedSales($shift)->map(fn (Sale $s): array => Present::unpricedSale($s))->all()
                : [],
            // Khoản chi vựa đã lưu nháp trên app: điền sẵn vào khối "Chi trong ca".
            'expense_draft' => $shift->isOpen() ? Present::expenseDraft($shift->loadMissing('draftSaver')) : null,
        ];
    }
}
