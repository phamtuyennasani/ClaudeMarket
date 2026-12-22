<?php

namespace App\Http\Controllers\Crm;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Presenters\CrmPresent;
use App\Http\Presenters\Present;
use App\Models\ActivityLog;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SaleReturnLine;
use App\Models\Shift;
use App\Models\User;
use App\Services\Crm\CrmAccess;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\VietText;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * T08 Đơn bán, N02 Chi tiết đơn và T09 Khách trả hàng. CRM chỉ xem:
 * tạo đơn, sửa đơn, thu nợ và trả hàng đều làm trên app của vựa.
 */
class SaleController extends CrmController
{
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
            ->withCount('lines')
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
            ->with(['seller', 'customer', 'stall', 'shift', 'lines.product', 'lines.lot', 'returns.lines', 'returns.user'])
            ->findOrFail($id);
        CrmAccess::assertStall($user, $sale->stall_id);

        $data = Present::sale($sale, detail: true);
        // Hai cờ này dành cho app của vựa; trên CRM đơn chỉ để xem.
        unset($data['can_edit'], $data['can_return']);

        return $data + [
            'stall' => CrmPresent::stallRef($sale->stall),
            'work_date' => $sale->shift->work_date->format('Y-m-d'),
            'shift_label' => $sale->shift->label(),
            'shift_status' => $sale->shift->status->value,
            'edits' => self::edits($sale),
        ];
    }

    /**
     * Các lần vựa sửa đơn, cũ trước: ai sửa, lúc nào, số tiền của đơn trước và sau.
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
                'payment_corrected' => (bool) ($p['payment_corrected'] ?? false),
                'extra_cash' => (int) ($p['extra_cash'] ?? 0),
                'cash_refund' => (int) ($p['cash_refund'] ?? 0),
                'debt_offset' => (int) ($p['debt_offset'] ?? 0),
            ];
        })->all();
    }
}
