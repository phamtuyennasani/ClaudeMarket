<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DebtEntryType;
use App\Exceptions\DomainException;
use App\Http\Presenters\Present;
use App\Models\Customer;
use App\Models\DebtCollection;
use App\Models\DebtEntry;
use App\Services\Activity;
use App\Services\DebtService;
use App\Services\ShiftService;
use App\Support\VietText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends ApiController
{
    public function __construct(
        private readonly DebtService $debts,
        private readonly ShiftService $shifts,
    ) {}

    /**
     * Khách sỉ của sạp. filter=owing chỉ lấy khách đang nợ (xếp nợ nhiều trước),
     * filter=all lấy mọi khách đang hoạt động (dùng cho màn Chọn khách).
     */
    public function index(Request $request): JsonResponse
    {
        $stall = $this->stall($request);
        $q = VietText::fold($request->string('q')->toString());
        $digits = VietText::phone($request->string('q')->toString());
        $owing = $request->string('filter')->toString() === 'owing';

        $base = Customer::query()->where('stall_id', $stall->id);

        $page = (clone $base)
            ->when(! $request->boolean('include_inactive'), fn ($b) => $b->where('is_active', true))
            ->when($owing, fn ($b) => $b->where('debt_balance', '>', 0))
            ->when($q !== '', function ($b) use ($q, $digits) {
                $b->where(function ($w) use ($q, $digits) {
                    $w->where('search_name', 'like', '%'.$q.'%');

                    if ($digits !== null) {
                        $w->orWhere('phone', 'like', '%'.$digits.'%');
                    }
                });
            })
            ->orderByDesc($owing ? 'debt_balance' : 'is_active')
            ->orderByDesc('debt_balance')
            ->orderBy('name')
            ->paginate($this->perPage($request, 50));

        return response()->json([
            'summary' => [
                'owing_count' => (clone $base)->where('debt_balance', '>', 0)->count(),
                'all_count' => (clone $base)->where('is_active', true)->count(),
                'total_debt' => (int) (clone $base)->sum('debt_balance'),
            ],
            'data' => collect($page->items())->map(fn (Customer $c): array => Present::customer($c))->all(),
            'meta' => Present::meta($page),
        ]);
    }

    /** Thêm khách sỉ của sạp. Khách mới bắt đầu với nợ bằng 0. */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $name = $request->string('name')->squish()->toString();
        $stall = $this->stall($request);
        $this->assertPhoneFree($stall->id, $data['phone'] ?? null);

        $customer = Customer::create([
            'stall_id' => $stall->id,
            'name' => $name,
            'phone' => $data['phone'] ?? null,
            'note' => $data['note'] ?? null,
            'created_by' => $this->user($request)->id,
        ]);

        Activity::log($stall->id, $this->user($request), 'customer.created', $customer, ['name' => $customer->name]);

        return response()->json(['data' => Present::customer($customer->refresh())], 201);
    }

    /** Sổ nợ một khách: số dư, số liệu trong ca đang mở và các dòng sổ mới nhất trước. */
    public function show(Request $request, int $customer): JsonResponse
    {
        $model = $this->find($request, $customer);
        $shift = $this->shifts->current($this->stall($request));

        $saleDebt = DebtEntry::query()
            ->where('customer_id', $model->id)
            ->where('shift_id', $shift->id)
            ->where('type', DebtEntryType::Sale);

        $collections = DebtCollection::query()
            ->where('customer_id', $model->id)
            ->where('shift_id', $shift->id)
            ->whereNull('reversed_at');

        $page = DebtEntry::query()
            ->where('customer_id', $model->id)
            ->with(['sale', 'collection.collector', 'user'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return response()->json([
            'data' => Present::customer($model),
            'shift' => [
                'id' => $shift->id,
                'new_debt' => (int) (clone $saleDebt)->sum('amount'),
                'debt_orders_count' => (clone $saleDebt)->count(),
                'collected' => (int) (clone $collections)->sum('amount'),
                'collections_count' => (clone $collections)->count(),
            ],
            'ledger' => collect($page->items())->map(fn (DebtEntry $e): array => Present::debtEntry($e, $shift->id))->all(),
            'meta' => Present::meta($page),
        ]);
    }

    /** Sửa tên, điện thoại, ghi chú hoặc ngừng khách. Khách đã có giao dịch thì chỉ ngừng, không xóa. */
    public function update(Request $request, int $customer): JsonResponse
    {
        $model = $this->find($request, $customer);
        $data = $this->validated($request, partial: true);

        if (array_key_exists('phone', $data)) {
            $this->assertPhoneFree($model->stall_id, $data['phone'], $model->id);
        }

        if (($data['is_active'] ?? true) === false && $model->debt_balance > 0) {
            throw DomainException::conflict('Khách còn nợ nên chưa ngừng được.', 'CUSTOMER_HAS_DEBT', ['debt_balance' => $model->debt_balance]);
        }

        $model->fill(array_intersect_key($data, array_flip(['name', 'phone', 'note', 'is_active'])))->save();

        Activity::log($model->stall_id, $this->user($request), 'customer.updated', $model, ['changes' => array_keys($data)]);

        return response()->json(['data' => Present::customer($model->refresh())]);
    }

    public function storeCollection(Request $request, int $customer): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $collection = $this->debts->collect($this->stall($request), $this->user($request), $customer, (int) $data['amount'], $data['note'] ?? null);

        return $this->collectionResponse($request, $collection, 201);
    }

    public function updateCollection(Request $request, int $collection): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $model = $this->debts->updateCollection($this->stall($request), $this->user($request), $collection, (int) $data['amount'], $data['note'] ?? null);

        return $this->collectionResponse($request, $model);
    }

    public function reverseCollection(Request $request, int $collection): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:500'],
        ]);

        $model = $this->debts->reverseCollection($this->stall($request), $this->user($request), $collection, $data['reason']);

        return $this->collectionResponse($request, $model);
    }

    private function collectionResponse(Request $request, DebtCollection $collection, int $status = 200): JsonResponse
    {
        $shift = $this->shifts->current($this->stall($request));
        $customer = $this->find($request, $collection->customer_id);

        return response()->json([
            'data' => Present::collection($collection->load('collector'), $shift->id),
            'customer' => Present::customer($customer),
        ], $status);
    }

    private function find(Request $request, int $id): Customer
    {
        $customer = Customer::query()->where('stall_id', $this->stall($request)->id)->find($id);

        if ($customer === null) {
            throw new DomainException('Không tìm thấy khách này ở sạp.', 'CUSTOMER_NOT_FOUND', 404);
        }

        return $customer;
    }

    /**
     * @return array{name?: string, phone?: string|null, note?: string|null, is_active?: bool}
     */
    private function validated(Request $request, bool $partial = false): array
    {
        /** @var array{name?: string, phone?: string|null, note?: string|null, is_active?: bool} $data */
        $data = $request->validate([
            'name' => [$partial ? 'sometimes' : 'required', 'string', 'min:2', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[0-9+().\s-]{8,30}$/'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('phone', $data)) {
            $data['phone'] = VietText::phone($data['phone']);
        }

        return $data;
    }

    private function assertPhoneFree(int $stallId, ?string $phone, ?int $exceptId = null): void
    {
        if ($phone === null) {
            return;
        }

        $taken = Customer::query()
            ->where('stall_id', $stallId)
            ->where('phone', $phone)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->first();

        if ($taken !== null) {
            throw DomainException::invalid(
                'Số điện thoại này đã có ở khách '.$taken->name.'.',
                'CUSTOMER_PHONE_TAKEN',
                ['customer_id' => $taken->id],
            );
        }
    }
}
