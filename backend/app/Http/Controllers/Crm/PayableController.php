<?php

namespace App\Http\Controllers\Crm;

use App\Enums\PaymentMethod;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\PayableService;
use App\Support\MarketTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * T14 Công nợ nhà cung cấp: mỗi khoản là một cặp phiếu nhập và nhà cung cấp, trả xong một lần (có thể được bớt).
 * Cả trang cần quyền Công nợ nhà cung cấp, vốn chỉ có khi tài khoản được xem giá vốn.
 */
class PayableController extends CrmController
{
    public function __construct(private readonly PayableService $payables) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $stallId = $this->stallFilter($request);
        $supplierId = $request->integer('supplier_id');
        $tab = match ($request->string('tab')->toString()) {
            'paid' => 'paid',
            'all' => 'all',
            default => 'unpaid',
        };
        $code = $request->string('q')->trim()->toString();
        $from = $this->day($request, 'from');
        $to = $this->day($request, 'to');

        $base = fn () => CrmAccess::scope($this->payables->query(), $user, 'receipts.stall_id')
            ->when($stallId !== null, fn ($b) => $b->where('receipts.stall_id', $stallId))
            ->when($supplierId > 0, fn ($b) => $b->where('lots.supplier_id', $supplierId))
            ->when($code !== '', fn ($b) => $b->where('receipts.code', 'like', '%'.$code.'%'));

        // Khoản chưa trả lọc theo ngày nhận hàng, khoản đã trả lọc theo ngày trả.
        $unpaid = $this->betweenDays($base(), $request, 'receipts.received_at')
            ->whereNull('sp.id')->orderBy('receipts.received_at')->orderBy('lots.receipt_id')->limit(1000)->get();
        $paid = $base()->whereNotNull('sp.id')
            ->when($from !== null, fn ($b) => $b->whereDate('sp.paid_on', '>=', $from->toDateString()))
            ->when($to !== null, fn ($b) => $b->whereDate('sp.paid_on', '<=', $to->toDateString()))
            ->orderByDesc('sp.paid_on')->orderByDesc('sp.id')->limit(1000)->get();
        $ready = $unpaid->filter(fn (\stdClass $row): bool => (int) $row->missing_cost === 0);

        $unpaidRows = $this->present($unpaid, $user);
        $paidRows = $tab === 'unpaid' ? [] : $this->present($paid, $user);
        $oldest = $unpaidRows[0] ?? null;

        return Inertia::render('crm/payables/Index', [
            'tab' => $tab,
            'payables' => match ($tab) {
                'paid' => $paidRows,
                'all' => [...$unpaidRows, ...$paidRows],
                default => $unpaidRows,
            },
            'summary' => [
                'unpaid_count' => $ready->count(),
                'unpaid_amount' => (int) round((float) $ready->sum('amount')),
                'unpaid_suppliers' => $ready->pluck('supplier_id')->unique()->count(),
                // Khoản còn dòng thiếu giá vốn chưa tính được tiền nên chưa đánh dấu trả được.
                'waiting_count' => $unpaid->count() - $ready->count(),
                'paid_count' => $paid->count(),
                'paid_amount' => (int) $paid->sum('paid_amount'),
                'discount_amount' => (int) $paid->sum('discount_amount'),
                'paid_from' => $from?->toDateString(),
                'oldest' => $oldest === null || $unpaid[0]->received_at === null ? null : [
                    'days' => MarketTime::ageDays(new \DateTimeImmutable($unpaid[0]->received_at.' UTC')),
                    'receipt_code' => $oldest['receipt_code'],
                    'supplier_name' => $oldest['supplier_name'],
                ],
            ],
            'suppliers' => $this->supplierOptions($supplierId > 0 ? [$supplierId] : []),
            'today' => MarketTime::today()->toDateString(),
            'can_pay' => CrmAccess::canAct($user, 'payables'),
            'filters' => $this->filters($request, ['q', 'stall_id', 'supplier_id', 'from', 'to']),
        ]);
    }

    /** H09 Đánh dấu đã trả một hoặc nhiều khoản trong một lần. */
    public function pay(Request $request): RedirectResponse
    {
        /** @var array{items: array<int, array{receipt_id: int, supplier_id: int, paid_amount?: int|null, owed_amount?: int|null}>, paid_on: string, payment_method?: string, note?: string|null} $data */
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.receipt_id' => ['required', 'integer'],
            'items.*.supplier_id' => ['required', 'integer'],
            // Số thực trả khi nhà cung cấp bớt tiền; bỏ trống là trả đúng số phải trả (owed_amount, số đang thấy).
            'items.*.paid_amount' => ['nullable', 'integer', 'min:1', 'max:999999999999'],
            'items.*.owed_amount' => ['nullable', 'integer'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.MarketTime::today()->toDateString()],
            // Bỏ trống thì coi là tiền mặt, như các lần trả ghi trước khi có ô này.
            'payment_method' => ['sometimes', Rule::enum(PaymentMethod::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['payment_method' => 'hình thức trả', 'items.*.paid_amount' => 'số thực trả']);

        $payments = $this->payables->markPaid(
            $this->user($request),
            $data['items'],
            $data['paid_on'],
            $data['note'] ?? null,
            PaymentMethod::from($data['payment_method'] ?? PaymentMethod::Cash->value),
        );

        $discount = array_sum(array_map(fn (SupplierPayment $p): int => $p->discount_amount, $payments));

        return back()->with('success', sprintf(
            'Đã đánh dấu trả %d khoản, tổng %sđ%s.',
            count($payments),
            number_format(array_sum(array_map(fn (SupplierPayment $p): int => $p->amount, $payments)), 0, ',', '.'),
            $discount > 0 ? ', được bớt '.number_format($discount, 0, ',', '.').'đ' : '',
        ));
    }

    /** H10 Bỏ đánh dấu đã trả: phải có lý do, giá vốn và số thực nhận của các lô liên quan sửa lại được. */
    public function unmark(Request $request, SupplierPayment $payment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:2', 'max:500']]);

        $this->payables->unmark($this->user($request), $payment, trim($data['reason']));

        return back()->with('success', 'Đã bỏ đánh dấu đã trả.');
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function present(Collection $rows, User $user): array
    {
        $suppliers = Supplier::query()->whereIn('id', $rows->pluck('supplier_id')->unique())->pluck('name', 'id');
        $payers = User::query()->whereIn('id', $rows->pluck('paid_by')->filter()->unique())->pluck('name', 'id');
        $stalls = collect(CrmAccess::stalls($user))->keyBy('id');

        return $rows->map(function (\stdClass $row) use ($suppliers, $payers, $stalls): array {
            $stall = $stalls->get((int) $row->stall_id);

            return PayableService::present(
                $row,
                (string) ($suppliers[$row->supplier_id] ?? ''),
                $row->paid_by === null ? null : ($payers[$row->paid_by] ?? null),
            ) + ['stall' => $stall === null ? null : ['id' => $stall['id'], 'code' => $stall['code'], 'name' => $stall['name']]];
        })->values()->all();
    }
}
