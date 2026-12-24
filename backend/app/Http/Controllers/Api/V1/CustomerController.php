<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DebtEntryType;
use App\Enums\PaymentMethod;
use App\Exceptions\DomainException;
use App\Http\Presenters\Present;
use App\Models\Customer;
use App\Models\DebtCollection;
use App\Models\DebtEntry;
use App\Services\BankTransferService;
use App\Services\CustomerImage;
use App\Services\CustomerService;
use App\Services\DebtService;
use App\Services\PaymentProofService;
use App\Services\ShiftService;
use App\Support\MarketTime;
use App\Support\VietText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends ApiController
{
    public function __construct(
        private readonly DebtService $debts,
        private readonly ShiftService $shifts,
        private readonly CustomerService $customers,
    ) {}

    /**
     * Khách sỉ của vựa. filter=owing chỉ lấy khách đang nợ (xếp nợ nhiều trước),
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
            ->with(['lastDebtSale', 'lastCollection'])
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

    /** Thêm khách sỉ của vựa. Khách mới bắt đầu với nợ bằng 0. */
    public function store(Request $request): JsonResponse
    {
        $customer = $this->customers->create($this->stall($request), $this->user($request), $this->customers->validate($request));

        return response()->json(['data' => Present::customer($customer)], 201);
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
            ->with(['sale', 'collection.collector', 'collection.proofs.uploader', 'collection.proofs.shift', 'user'])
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
        $model = $this->customers->update(
            $this->find($request, $customer),
            $this->user($request),
            $this->customers->validate($request, partial: true),
        );

        return response()->json(['data' => Present::customer($model)]);
    }

    /** Đặt hoặc thay ảnh của khách (multipart, ô `image`). Ảnh được thu nhỏ trước khi lưu. */
    public function storeImage(Request $request, int $customer): JsonResponse
    {
        $model = $this->find($request, $customer);
        $prepared = $this->customers->prepareImage($request);

        return response()->json(['data' => Present::customer($this->customers->setImage($model, $this->user($request), $prepared))]);
    }

    /** Bỏ ảnh của khách. */
    public function destroyImage(Request $request, int $customer): JsonResponse
    {
        $model = $this->find($request, $customer);

        return response()->json(['data' => Present::customer($this->customers->setImage($model, $this->user($request), null))]);
    }

    /** Tệp ảnh của khách, tải kèm token. */
    public function image(Request $request, int $customer): StreamedResponse
    {
        return CustomerImage::response($this->find($request, $customer));
    }

    public function storeCollection(Request $request, int $customer): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'note' => ['nullable', 'string', 'max:500'],
            // Không gửi thì là tiền mặt, như app cũ.
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            // Lần thu app ghi lúc mất mạng rồi gửi bù: giờ máy ghi lần thu.
            'offline_at' => ['nullable', 'date'],
        ]);

        $collection = $this->debts->collect(
            $this->stall($request),
            $this->user($request),
            $customer,
            (int) $data['amount'],
            $data['note'] ?? null,
            PaymentMethod::tryFrom((string) ($data['payment_method'] ?? '')) ?? PaymentMethod::Cash,
            MarketTime::fromClient($data['offline_at'] ?? null),
        );

        return $this->collectionResponse($request, $collection, 201);
    }

    /** Tiền chuyển khoản về của một lần thu nợ, như `GET /sales/{id}/transfer`. */
    public function collectionTransfer(Request $request, int $collection): JsonResponse
    {
        $model = DebtCollection::query()->where('stall_id', $this->stall($request)->id)->find($collection);
        if ($model === null) {
            throw new DomainException('Không tìm thấy lần thu nợ này.', 'COLLECTION_NOT_FOUND', 404);
        }

        return response()->json(['data' => BankTransferService::forCollection($model)]);
    }

    public function updateCollection(Request $request, int $collection): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'note' => ['nullable', 'string', 'max:500'],
            // Không gửi thì giữ hình thức cũ của lần thu. Ghi chú cũng vậy; gửi để trống thì bỏ ghi chú.
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
        ]);

        $model = $this->debts->updateCollection(
            $this->stall($request),
            $this->user($request),
            $collection,
            (int) $data['amount'],
            array_key_exists('note', $data) ? (string) $data['note'] : null,
            PaymentMethod::tryFrom((string) ($data['payment_method'] ?? '')),
        );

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
            'data' => Present::collection($collection->load(['collector', ...PaymentProofService::WITH]), $shift->id),
            'customer' => Present::customer($customer),
        ], $status);
    }

    private function find(Request $request, int $id): Customer
    {
        $customer = Customer::query()->where('stall_id', $this->stall($request)->id)->find($id);

        if ($customer === null) {
            throw new DomainException('Không tìm thấy khách này ở vựa.', 'CUSTOMER_NOT_FOUND', 404);
        }

        return $customer;
    }
}
