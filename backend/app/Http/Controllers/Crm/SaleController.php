<?php

namespace App\Http\Controllers\Crm;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Api\V1\SellController;
use App\Http\Presenters\CrmPresent;
use App\Http\Presenters\Present;
use App\Models\ActivityLog;
use App\Models\Lot;
use App\Models\ProductPackaging;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SaleReturnLine;
use App\Models\Shift;
use App\Models\Stall;
use App\Models\User;
use App\Services\Crm\CrmAccess;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\VietText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * T08 Đơn bán, N02 Chi tiết đơn và T09 Khách trả hàng. Đơn do vựa tạo trên app.
 * Thương lái sửa được đơn khi ca còn mở và ghi được khách trả hàng cho đơn của mọi ca, dùng chung phép tính với app:
 * hàng về đúng lô, tiền vào ca đang mở của vựa. Nhân viên thương lái chỉ xem.
 */
class SaleController extends CrmController
{
    public function __construct(
        private readonly SaleService $sales,
        private readonly ReturnService $returns,
        private readonly ShiftService $shifts,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $stallId = $this->stallFilter($request);
        $q = $request->string('q')->trim()->toString();
        $folded = VietText::fold($q);
        $customerId = $request->integer('customer_id');
        $shiftId = $request->integer('shift_id');
        $method = PaymentMethod::tryFrom($request->string('payment_method')->toString());

        $base = CrmAccess::scope(Sale::query(), $user)
            ->when($stallId !== null, fn ($b) => $b->where('stall_id', $stallId))
            ->when($customerId > 0, fn ($b) => $b->where('customer_id', $customerId))
            ->when($shiftId > 0, fn ($b) => $b->where('shift_id', $shiftId))
            // Như app vựa: đơn ghi nợ hết (khách không đưa tiền) không thuộc hình thức nào.
            ->when($method !== null, fn ($b) => $b->where('payment_method', $method)->where('cash_given', '>', 0))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w
                ->where('code', 'like', '%'.$q.'%')
                ->orWhereHas('customer', fn ($c) => $c->where('search_name', 'like', '%'.$folded.'%'))));
        $base = $this->betweenDays($base, $request, 'created_at');

        // Số đếm và tổng tiền trên các thẻ thanh toán theo đúng bộ lọc đang chọn.
        $counts = (clone $base)->toBase()->groupBy('payment_status')
            ->selectRaw('payment_status, COUNT(*) as c, SUM(total_amount) as t, SUM(debt_amount) as d')->get()->keyBy('payment_status');
        $status = PaymentStatus::tryFrom($request->string('payment_status')->toString());

        $page = $base
            ->when($status !== null, fn ($b) => $b->where('payment_status', $status))
            ->with(['seller', 'customer', 'stall', 'shift'])
            ->withCount(['lines', 'proofs', 'returns', 'unpricedLines'])
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('crm/sales/Index', [
            'sales' => $this->paged($page, fn (Sale $sale): array => self::row($sale)),
            'counts' => collect(PaymentStatus::cases())->map(fn (PaymentStatus $s): array => [
                'value' => $s->value,
                'label' => $s->label(),
                'count' => (int) ($counts->get($s->value)->c ?? 0),
                'total_amount' => (int) ($counts->get($s->value)->t ?? 0),
                'debt_amount' => (int) ($counts->get($s->value)->d ?? 0),
            ])->all(),
            'sale' => $request->integer('sale') > 0 ? $this->detail($user, $request->integer('sale')) : null,
            'filters' => $this->filters($request, ['q', 'stall_id', 'customer_id', 'shift_id', 'payment_status', 'payment_method', 'from', 'to']),
        ]);
    }

    public function returns(Request $request): Response
    {
        $user = $this->user($request);
        $stallId = $this->stallFilter($request);
        $q = $request->string('q')->trim()->toString();
        $folded = VietText::fold($q);

        $query = CrmAccess::scope(SaleReturn::query(), $user)
            ->when($stallId !== null, fn ($b) => $b->where('stall_id', $stallId))
            ->when($q !== '', fn ($b) => $b->whereHas('sale', fn ($s) => $s
                ->where('code', 'like', '%'.$q.'%')
                ->orWhereHas('customer', fn ($c) => $c->where('search_name', 'like', '%'.$folded.'%'))));
        $query = $this->betweenDays($query, $request, 'created_at');

        $summary = (clone $query)->toBase()
            ->selectRaw('COUNT(*) as c, SUM(total_amount) as t, SUM(debt_offset_amount) as d, SUM(cash_refund_amount) as f')->first();

        $page = $query
            ->with(['stall', 'sale.customer', 'user', 'lines.saleLine.product'])
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        // Ca ghi nhận lần trả: ca đêm có thể khác ngày với giờ ghi.
        $shifts = Shift::query()->whereIn('id', collect($page->items())->pluck('shift_id')->unique())->get()->keyBy('id');

        return Inertia::render('crm/returns/Index', [
            'returns' => $this->paged($page, fn (SaleReturn $r): array => [
                ...Present::saleReturn($r),
                'stall' => CrmPresent::stallRef($r->stall),
                'work_date' => $shifts->get($r->shift_id)?->work_date->format('Y-m-d'),
                'shift_label' => $shifts->get($r->shift_id)?->shortLabel(),
                'sale_payment_label' => $r->sale?->payment_status->label(),
                'sale_code' => $r->sale?->code,
                'customer_label' => $r->sale?->customer === null ? 'Khách lẻ' : $r->sale->customer->name,
                'user' => $r->user?->name,
                'lines' => $r->lines->map(fn (SaleReturnLine $l): array => [
                    'sale_line_id' => $l->sale_line_id,
                    'product_name' => $l->saleLine?->product?->name,
                    'packaging_label' => $l->saleLine?->packaging_label,
                    'unit_name' => $l->saleLine?->unit_name,
                    'quantity' => Qty::num($l->quantity),
                    'amount' => $l->amount,
                ])->all(),
            ]),
            'summary' => [
                'count' => (int) ($summary->c ?? 0),
                'total_amount' => (int) ($summary->t ?? 0),
                'debt_offset_amount' => (int) ($summary->d ?? 0),
                'cash_refund_amount' => (int) ($summary->f ?? 0),
            ],
            'filters' => $this->filters($request, ['q', 'stall_id', 'from', 'to']),
        ]);
    }

    /**
     * Các lô còn hàng của vựa để thêm món vào đơn, kèm các cách bán như hộp Chọn lô của app.
     */
    public function lots(Request $request, Sale $sale): JsonResponse
    {
        $stall = $this->stallOf($request, $sale);

        $lots = Lot::query()
            ->where('stall_id', $stall->id)
            ->where('remaining_qty', '>', 0)
            ->whereHas('product', fn ($q) => $q->where('is_active', true))
            ->with(['product', 'receipt', 'supplier', 'packagings'])
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();
        $packagings = ProductPackaging::query()
            ->whereNull('lot_id')
            ->whereIn('product_id', $lots->pluck('product_id')->unique())
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('product_id');

        return response()->json([
            'data' => $lots->groupBy('product_id')
                ->sortBy(fn (Collection $group): string => (string) $group->first()?->product->name)
                ->flatMap(fn (Collection $group, int|string $productId): array => SellController::lotEntries($group, $packagings->get($productId) ?? collect()))
                ->values()
                ->all(),
        ]);
    }

    /** Tính thử một lần sửa đơn: tổng, tiền thu thêm hay trả lại, nợ của khách. Không ghi gì. */
    public function quoteUpdate(Request $request, Sale $sale): JsonResponse
    {
        $stall = $this->stallOf($request, $sale);

        /** @var array{lines: array<int, array<string, mixed>>, extra_cash?: int|null, revision?: int|null} $data */
        $data = $request->validate(SaleService::editRules());
        $quote = $this->sales->quoteUpdate($stall, $this->user($request), $sale->id, $data);

        return response()->json([...$quote, 'payment_status' => $quote['payment_status']->value]);
    }

    /** Thương lái sửa đơn khi ca còn mở. Bắt buộc lý do; vựa nhận thông báo. */
    public function update(Request $request, Sale $sale): RedirectResponse
    {
        $stall = $this->stallOf($request, $sale);

        /** @var array{lines: array<int, array<string, mixed>>, extra_cash?: int|null, revision: int, reason: string} $data */
        $data = $request->validate([
            ...SaleService::editRules(),
            'revision' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'min:2', 'max:500'],
        ], [], ['reason' => 'lý do']);

        $result = $this->sales->update($stall, $this->user($request), $sale->id, $data);

        return back()->with('success', 'Đã sửa đơn '.$sale->code.'.'.match (true) {
            $result['cash_refund'] > 0 => ' Vựa trả lại khách '.self::money($result['cash_refund']).'.',
            $result['collected'] > 0 => ' Vựa thu thêm của khách '.self::money($result['collected']).'.',
            default => '',
        });
    }

    /** Tính thử khách trả hàng: trừ nợ bao nhiêu, trả lại tiền bao nhiêu, tính vào ca nào của vựa. */
    public function quoteReturn(Request $request, Sale $sale): JsonResponse
    {
        $stall = $this->stallOf($request, $sale);

        /** @var array{lines: array<int, array{sale_line_id: int, quantity: int|float|string}>} $data */
        $data = $request->validate(self::returnRules());
        $quote = $this->returns->quote($sale, $data['lines']);

        // Ca sẽ ghi nhận: đọc đúng như lúc lưu rồi hủy, để tính thử không mở ca mới.
        DB::beginTransaction();
        try {
            $shift = $this->shifts->current($stall, lock: true)->label();
        } finally {
            DB::rollBack();
        }

        return response()->json([
            'total_amount' => $quote['total_amount'],
            'debt_offset_amount' => $quote['debt_offset_amount'],
            'cash_refund_amount' => $quote['cash_refund_amount'],
            'debt_before' => $quote['debt_before'],
            'debt_after' => $quote['debt_after'],
            'shift_label' => $shift,
        ]);
    }

    /** Thương lái ghi khách trả hàng cho đơn của mọi ca. Bắt buộc lý do; vựa nhận thông báo. */
    public function storeReturn(Request $request, Sale $sale): RedirectResponse
    {
        $stall = $this->stallOf($request, $sale);

        /** @var array{lines: array<int, array{sale_line_id: int, quantity: int|float|string}>, note: string, expected_refund: int} $data */
        $data = $request->validate([
            ...self::returnRules(),
            'note' => ['required', 'string', 'min:2', 'max:500'],
            // Số trả lại khách người bấm đang thấy: đơn hay nợ vừa đổi làm số này khác đi thì không ghi.
            'expected_refund' => ['required', 'integer', 'min:0', 'max:100000000000'],
        ], [], ['note' => 'lý do']);

        $return = $this->returns->create($stall, $this->user($request), $sale->id, $data['lines'], $data['note'], (int) $data['expected_refund']);

        return back()->with('success', 'Đã ghi khách trả hàng đơn '.$sale->code.'.'
            .($return->cash_refund_amount > 0 ? ' Vựa trả lại khách '.self::money($return->cash_refund_amount).'.' : ''));
    }

    /** @return array<string, array<int, string>> */
    private static function returnRules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.sale_line_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:1000000'],
        ];
    }

    /** Vựa của đơn, sau khi kiểm phạm vi. Vựa đã ngừng thì không ghi thêm giao dịch, vì sẽ mở ca mới cho vựa. */
    private function stallOf(Request $request, Sale $sale): Stall
    {
        CrmAccess::assertStall($this->user($request), $sale->stall_id);
        $stall = $sale->stall()->firstOrFail();

        if (! $stall->is_active) {
            throw DomainException::invalid('Vựa đã ngừng. Mở lại vựa rồi mới sửa đơn hay ghi trả hàng được.', 'STALL_INACTIVE');
        }

        return $stall;
    }

    private static function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.').'đ';
    }

    /** @return array<string, mixed> */
    private static function row(Sale $sale): array
    {
        $data = Present::sale($sale);
        unset($data['customer']);

        return $data + [
            'stall' => CrmPresent::stallRef($sale->stall),
            'customer_id' => $sale->customer_id,
            'work_date' => $sale->shift?->work_date->format('Y-m-d'),
        ];
    }

    /**
     * N02 Chi tiết đơn: các dòng hàng, thanh toán và những lần khách trả.
     *
     * @return array<string, mixed>
     */
    private function detail(User $user, int $id): array
    {
        $sale = Sale::query()
            ->with(['seller', 'customer', 'stall', 'shift', 'lines.product', 'lines.lot.supplier', 'returns.lines', 'returns.user', 'returns.shift', 'proofs.uploader'])
            ->findOrFail($id);
        CrmAccess::assertStall($user, $sale->stall_id);

        $data = Present::sale($sale, detail: true);
        // Cùng luật với app của vựa, thêm điều kiện của CRM: chỉ thương lái, và vựa còn hoạt động.
        $canAct = $user->isOwner() && (bool) $sale->stall?->is_active;
        $data['can_edit'] = $canAct && $data['can_edit'];
        $data['can_return'] = $canAct && $data['can_return'];
        $data['returns'] = $sale->returns->map(fn (SaleReturn $r): array => Present::saleReturn($r) + [
            'user_name' => $r->user?->name,
            'shift_label' => $r->shift->label(),
        ])->all();

        return $data + [
            'can_act' => $canAct,
            'stall' => CrmPresent::stallRef($sale->stall),
            'work_date' => $sale->shift->work_date->format('Y-m-d'),
            'shift_label' => $sale->shift->label(),
            'shift_status' => $sale->shift->status->value,
            'edits' => self::edits($sale),
        ];
    }

    /**
     * Các lần sửa đơn, cũ trước: ai sửa, lúc nào, món nào đổi, số tiền của đơn trước và sau.
     * Lấy từ nhật ký `sale.updated` mà SaleService ghi mỗi lần sửa.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function edits(Sale $sale): array
    {
        $logs = ActivityLog::query()
            ->where('action', 'sale.updated')
            ->where('subject_type', $sale->getTable())
            ->where('subject_id', $sale->id)
            ->orderBy('id')
            ->get();
        $editors = User::query()->whereIn('id', $logs->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        $amounts = fn (mixed $value): ?array => is_array($value) ? [
            'total_amount' => (int) ($value['total_amount'] ?? 0),
            'paid_amount' => (int) ($value['paid_amount'] ?? 0),
            'debt_amount' => (int) ($value['debt_amount'] ?? 0),
            // Lần sửa trước 23/12/2026 chưa ghi hai mục này.
            'cash_given' => isset($value['cash_given']) ? (int) $value['cash_given'] : null,
            'payment_method' => $value['payment_method'] ?? null,
        ] : null;

        return $logs->map(function (ActivityLog $log) use ($editors, $amounts): array {
            $p = $log->properties ?? [];

            return [
                'id' => $log->id,
                'at' => MarketTime::iso($log->created_at),
                'user_name' => $log->user_id === null ? null : $editors->get($log->user_id),
                'before' => $amounts($p['before'] ?? null),
                'after' => $amounts($p['after'] ?? null),
                'lines_added' => (int) ($p['lines_added'] ?? 0),
                'lines_removed' => (int) ($p['lines_removed'] ?? 0),
                // Lần sửa trước 24/12/2026 chưa ghi từng món và lý do.
                'line_changes' => is_array($p['line_changes'] ?? null) ? $p['line_changes'] : [],
                'reason' => $p['reason'] ?? null,
                'payment_corrected' => (bool) ($p['payment_corrected'] ?? false),
                'extra_cash' => (int) ($p['extra_cash'] ?? 0),
                'cash_refund' => (int) ($p['cash_refund'] ?? 0),
                'debt_offset' => (int) ($p['debt_offset'] ?? 0),
            ];
        })->all();
    }
}
