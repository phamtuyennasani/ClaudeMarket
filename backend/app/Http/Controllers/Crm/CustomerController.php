<?php

namespace App\Http\Controllers\Crm;

use App\Enums\DebtEntryType;
use App\Enums\PaymentMethod;
use App\Exceptions\DomainException;
use App\Http\Presenters\CrmPresent;
use App\Http\Presenters\Present;
use App\Models\Customer;
use App\Models\DebtCollection;
use App\Models\DebtEntry;
use App\Models\Stall;
use App\Services\Crm\CrmAccess;
use App\Services\CustomerImage;
use App\Services\CustomerService;
use App\Services\DebtService;
use App\Support\MarketTime;
use App\Support\VietText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * T12 Công nợ khách của vựa, H18 thêm và sửa khách sỉ thay vựa, T13 Sổ nợ.
 * Thương lái thu nợ, điều chỉnh sổ nợ và đảo lần thu ở đây; nhân viên thương lái chỉ xem sổ.
 */
class CustomerController extends CrmController
{
    public function __construct(
        private readonly CustomerService $customers,
        private readonly DebtService $debts,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $stallId = $this->stallFilter($request);
        $raw = $request->string('q')->toString();
        $q = VietText::fold($raw);
        $digits = VietText::phone($raw);

        $scoped = fn () => CrmAccess::scope(Customer::query(), $user);

        $page = $scoped()
            ->when($stallId !== null, fn ($b) => $b->where('stall_id', $stallId))
            ->when(! $request->boolean('include_inactive'), fn ($b) => $b->where('is_active', true))
            ->when($request->boolean('owing'), fn ($b) => $b->where('debt_balance', '>', 0))
            ->when($q !== '', fn ($b) => $b->where(function ($w) use ($q, $digits) {
                $w->where('search_name', 'like', '%'.$q.'%');
                if ($digits !== null) {
                    $w->orWhere('phone', 'like', '%'.$digits.'%');
                }
            }))
            ->with('stall')
            ->withExists(['debtEntries as has_transactions' => fn ($b) => $b->where('type', '!=', DebtEntryType::Opening->value)])
            ->orderByDesc('debt_balance')
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        // Tổng nợ của từng vựa trong phạm vi, không phụ thuộc ô lọc.
        $totals = $scoped()->toBase()->groupBy('stall_id')
            ->selectRaw('stall_id, COUNT(*) as c, SUM(CASE WHEN debt_balance > 0 THEN 1 ELSE 0 END) as o, SUM(debt_balance) as d')
            ->get()->keyBy('stall_id');

        return Inertia::render('crm/customers/Index', [
            'customers' => $this->paged($page, fn (Customer $c): array => Present::customer($c) + [
                'stall' => CrmPresent::stallRef($c->stall),
                'opening_locked' => (bool) $c->getAttribute('has_transactions'),
            ]),
            'stall_totals' => collect(CrmAccess::stalls($user))->map(fn (array $stall): array => $stall + [
                'customers_count' => (int) ($totals->get($stall['id'])->c ?? 0),
                'owing_count' => (int) ($totals->get($stall['id'])->o ?? 0),
                'total_debt' => (int) ($totals->get($stall['id'])->d ?? 0),
            ])->all(),
            'filters' => $this->filters($request, ['q', 'stall_id'])
                + ['owing' => $request->boolean('owing'), 'include_inactive' => $request->boolean('include_inactive')],
        ]);
    }

    /** Tạo khách sỉ thay vựa, kèm nợ ban đầu nếu có: khách hiện ngay trên app của vựa đó. */
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['stall_id' => ['required', 'integer']]);
        $stall = Stall::query()->findOrFail($request->integer('stall_id'));
        CrmAccess::assertStall($this->user($request), $stall->id);

        if (! $stall->is_active) {
            throw ValidationException::withMessages(['stall_id' => 'Vựa này đã ngừng, không thêm khách được.']);
        }

        $customer = $this->customers->create($stall, $this->user($request), $this->customers->validate($request));

        return back()->with('success', 'Đã thêm khách '.$customer->name.' cho '.$stall->name.'.');
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        CrmAccess::assertStall($this->user($request), $customer->stall_id);

        $data = $this->customers->validate($request, partial: true);
        $customer = $this->customers->update($customer, $this->user($request), $data);

        return back()->with('success', (($data['is_active'] ?? null) === false ? 'Đã ngừng khách ' : 'Đã lưu khách ').$customer->name.'.');
    }

    /** Thương lái thu nợ trực tiếp: tiền thương lái giữ, không vào ca của vựa. */
    public function collect(Request $request, Customer $customer): RedirectResponse
    {
        $this->assertActive($request, $customer);

        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $collection = $this->debts->collectByWholesaler(
            $this->user($request), $customer, (int) $data['amount'], PaymentMethod::from($data['payment_method']), $data['note'] ?? null,
        );

        return back()->with('success', 'Đã thu nợ '.$customer->name.', mã '.$collection->code.'.');
    }

    /** Điều chỉnh sổ nợ: tăng hoặc giảm số nợ kèm lý do, không phải tiền thu. */
    public function adjust(Request $request, Customer $customer): RedirectResponse
    {
        $this->assertActive($request, $customer);

        $data = $request->validate([
            'direction' => ['required', Rule::in(['increase', 'decrease'])],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'reason' => ['required', 'string', 'min:2', 'max:500'],
        ]);

        $this->debts->adjust(
            $this->user($request), $customer, $data['direction'] === 'increase' ? (int) $data['amount'] : -(int) $data['amount'], $data['reason'],
        );

        return back()->with('success', 'Đã điều chỉnh nợ của '.$customer->name.'.');
    }

    /** Đảo một lần thu. Lần thu của vựa thì trừ vào ca đang mở của vựa, như khi vựa tự đảo trên app. */
    public function reverse(Request $request, DebtCollection $collection): RedirectResponse
    {
        CrmAccess::assertStall($this->user($request), $collection->stall_id);

        $data = $request->validate(['reason' => ['required', 'string', 'min:2', 'max:500']]);

        $stall = Stall::query()->findOrFail($collection->stall_id);
        $this->debts->reverseCollection($stall, $this->user($request), $collection->id, $data['reason']);

        return back()->with('success', 'Đã đảo lần thu '.$collection->code.'.');
    }

    private function assertActive(Request $request, Customer $customer): void
    {
        CrmAccess::assertStall($this->user($request), $customer->stall_id);

        if (! $customer->is_active) {
            throw DomainException::invalid('Khách đã ngừng. Mở lại khách rồi mới ghi sổ nợ được.', 'CUSTOMER_INACTIVE');
        }
    }

    /** Ảnh khách vựa tải lên ở app, cho trang Công nợ và Sổ nợ. */
    public function image(Request $request, Customer $customer): StreamedResponse
    {
        CrmAccess::assertStall($this->user($request), $customer->stall_id);

        return CustomerImage::response($customer);
    }

    /** T13 Sổ nợ của một khách, dòng mới nhất trước. */
    public function show(Request $request, Customer $customer): Response
    {
        $user = $this->user($request);
        CrmAccess::assertStall($user, $customer->stall_id);
        $customer->load('stall');

        $page = DebtEntry::query()
            ->where('customer_id', $customer->id)
            ->with(['sale', 'collection.collector', 'collection.proofs.uploader', 'user'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        // Bốn ô chỉ số đầu trang tính từ đầu tháng theo giờ nghiệp vụ.
        $since = MarketTime::today()->startOfMonth();
        $sums = DebtEntry::query()->toBase()
            ->where('customer_id', $customer->id)
            ->where('occurred_at', '>=', $since->utc())
            ->selectRaw('type, COUNT(*) as entries, SUM(amount) as total, MAX(occurred_at) as last_at')
            ->groupBy('type')
            ->get()
            ->keyBy('type');
        $sum = fn (string $type, string $key): int => (int) ($sums->get($type)->{$key} ?? 0);
        $lastReturn = $sums->get('sale_return')?->last_at;

        return Inertia::render('crm/customers/Show', [
            'summary' => [
                'since' => $since->toDateString(),
                'debt_added' => $sum('sale', 'total'),
                'debt_orders' => $sum('sale', 'entries'),
                // Số đã thu là số ròng: lần thu bị đảo được cộng trả lại vào nợ nên trừ ra ở đây.
                'collected' => -($sum('collection', 'total') + $sum('collection_reversal', 'total')),
                'collections_count' => $sum('collection', 'entries'),
                'reversals_count' => $sum('collection_reversal', 'entries'),
                'returned' => -$sum('sale_return', 'total'),
                'returns_count' => $sum('sale_return', 'entries'),
                'adjusted' => $sum('adjustment', 'total'),
                'adjustments_count' => $sum('adjustment', 'entries'),
                'last_return_at' => $lastReturn === null ? null : MarketTime::iso(new \DateTimeImmutable($lastReturn.' UTC')),
            ],
            'customer' => Present::customer($customer) + [
                'stall' => CrmPresent::stallRef($customer->stall),
                'opening_locked' => CustomerService::hasTransactions($customer),
            ],
            'ledger' => $this->paged($page, function (DebtEntry $entry) use ($user): array {
                $row = Present::debtEntry($entry);
                // Sửa lần thu chỉ có trên app của vựa. Đảo thì thương lái đảo được mọi lần thu còn hiệu lực.
                if ($row['collection'] !== null) {
                    unset($row['collection']['can_edit']);
                    $row['collection']['can_reverse'] = $user->isOwner() && $entry->type === DebtEntryType::Collection && ! $row['collection']['is_reversed'];
                }

                return $row;
            }),
            'can_edit' => CrmAccess::canAct($user, 'customers'),
            // Thu nợ và điều chỉnh sổ nợ: chỉ thương lái.
            'can_adjust' => $user->isOwner(),
        ]);
    }
}
