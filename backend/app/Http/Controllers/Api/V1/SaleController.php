<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PaymentMethod;
use App\Exceptions\DomainException;
use App\Http\Presenters\Present;
use App\Models\Sale;
use App\Services\BankTransferService;
use App\Services\MetricsService;
use App\Services\PeriodService;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Support\CustomerFilter;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SaleController extends ApiController
{
    public function __construct(
        private readonly SaleService $sales,
        private readonly ReturnService $returns,
        private readonly PeriodService $periods,
        private readonly MetricsService $metrics,
    ) {}

    /**
     * Đơn trong khoảng đang xem (PeriodService; mặc định là ca đang mở), mới nhất trước.
     * Lọc được theo mã đơn (q, khớp một phần), khách (customer: retail, wholesale hoặc id khách sỉ)
     * thanh toán (payment: paid, partial, debt) và hình thức trả (method: cash, transfer).
     */
    public function index(Request $request): JsonResponse
    {
        $stall = $this->stall($request);
        $period = $this->periods->fromRequest($request, $stall);

        /** @var array{q?: string|null, customer?: string|null, payment?: string|null, method?: string|null} $input */
        $input = $request->validate([
            'q' => ['nullable', 'string', 'max:50'],
            'customer' => ['nullable', 'string', 'max:20'],
            'payment' => ['nullable', 'in:paid,partial,debt'],
            'method' => ['nullable', 'in:cash,transfer'],
        ], [], ['q' => 'mã đơn', 'customer' => 'khách', 'payment' => 'thanh toán', 'method' => 'hình thức trả']);

        // Mã đơn chỉ có chữ, số và gạch ngang: bỏ ký tự đại diện của LIKE.
        $code = mb_strtoupper(str_replace(['%', '_'], '', trim((string) ($input['q'] ?? ''))));
        $customer = CustomerFilter::parse($stall, [$input['customer'] ?? null], 'customer');
        $payment = $input['payment'] ?? null;
        $method = $input['method'] ?? null;
        $filtered = $code !== '' || $customer !== null || $payment !== null || $method !== null;
        $ids = $period->shiftIds();

        $query = Sale::query()
            ->where('stall_id', $stall->id)
            ->whereIn('shift_id', $ids)
            ->when($code !== '', fn (Builder $q) => $q->whereRaw('UPPER(code) LIKE ?', ['%'.$code.'%']))
            ->when($payment !== null, fn (Builder $q) => $q->where('payment_status', $payment))
            // Đơn ghi nợ hết (khách không đưa đồng nào) không thuộc hình thức nào.
            ->when($method !== null, fn (Builder $q) => $q->where('payment_method', $method)->where('cash_given', '>', 0));
        $customer?->apply($query);

        $page = (clone $query)
            ->with(['customer', 'seller', 'shift'])
            ->withCount('lines')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        $per = $filtered ? [] : $this->metrics->perShift($ids);
        $shift = $period->shift;
        $stats = $shift !== null && $shift->isOpen() ? ($per[$shift->id] ?? $this->metrics->forShift($shift)) : null;

        return response()->json([
            // Ca đang xem khi xem đúng một ca; khoảng nhiều ca thì null.
            'shift' => $shift === null ? null : Present::shift($shift, $stats),
            'period' => $period->toArray(),
            'filtered' => $filtered,
            'summary' => $filtered ? $this->filteredSummary($query) : $this->periodSummary($per),
            'data' => collect($page->items())->map(fn (Sale $s): array => [
                ...Present::sale($s),
                'shift' => Present::shiftRef($s->shift),
            ])->all(),
            'meta' => Present::meta($page),
        ]);
    }

    public function show(Request $request, int $sale): JsonResponse
    {
        return response()->json(['data' => $this->detail($this->find($request, $sale))]);
    }

    /**
     * Tiền chuyển khoản về của đơn (SePay báo qua webhook). App hỏi vài giây một lần khi đang hiện
     * mã QR, có tiền thì chuyển sang màn đã nhận. Đơn không trả bằng chuyển khoản thì `data` là null.
     */
    public function transfer(Request $request, int $sale): JsonResponse
    {
        $model = Sale::query()->where('stall_id', $this->stall($request)->id)->find($sale);
        if ($model === null) {
            throw new DomainException('Không tìm thấy đơn này.', 'SALE_NOT_FOUND', 404);
        }

        return response()->json(['data' => BankTransferService::forSale($model)]);
    }

    /** Tính thử màn Thanh toán: kết quả, ghi nợ từ đơn, nợ của khách sau đơn. */
    public function quote(Request $request): JsonResponse
    {
        $data = $this->validated($request, requireCash: false);
        $quote = $this->sales->quote($this->stall($request), $data);

        return response()->json([
            'total_amount' => $quote['total_amount'],
            'cash_given' => $quote['cash_given'],
            'payment_method' => $quote['payment_method']->value,
            'paid_amount' => $quote['payment']['paid'],
            'debt_amount' => $quote['payment']['debt'],
            'debt_payment_amount' => $quote['payment']['debt_payment'],
            'change_amount' => $quote['payment']['change'],
            'payment_status' => $quote['payment']['status']->value,
            'payment_status_label' => $quote['payment']['status']->label(),
            'debt_before' => $quote['debt_before'],
            'debt_after' => $quote['debt_after'],
            'lines' => array_map(fn (array $l): array => [
                'lot_id' => $l['lot_id'],
                'product_name' => $l['product_name'],
                'packaging_id' => $l['packaging_id'],
                'packaging_label' => $l['packaging_label'],
                'unit_name' => $l['unit_name'],
                'unit_base_qty' => Qty::num($l['unit_base_qty']),
                'quantity' => Qty::num($l['quantity']),
                'base_qty' => Qty::num($l['base_qty']),
                'unit_price' => $l['unit_price'],
                'amount' => $l['amount'],
            ], $quote['lines']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, requireCash: true);
        $sale = $this->sales->create($this->stall($request), $this->user($request), $data);
        $sale = $this->find($request, $sale->id);

        return response()->json([
            'data' => $this->detail($sale),
            'debt_after' => $sale->customer?->debt_balance,
        ], 201);
    }

    /**
     * Tính thử màn Sửa đơn: nhận đúng nội dung của `PUT /sales/{id}`, trả tiền và nợ sau khi sửa, không lưu.
     * Lỗi nghiệp vụ trả về giống lúc lưu, để app báo trước khi người bán bấm Lưu.
     */
    public function quoteUpdate(Request $request, int $sale): JsonResponse
    {
        $quote = $this->sales->quoteUpdate($this->stall($request), $this->user($request), $sale, $this->validatedUpdate($request));

        return response()->json([
            'total_before' => $quote['total_before'],
            'total_amount' => $quote['total_amount'],
            'paid_amount' => $quote['paid_amount'],
            'debt_amount' => $quote['debt_amount'],
            'payment_status' => $quote['payment_status']->value,
            'payment_status_label' => $quote['payment_status']->label(),
            'cash_refund_amount' => $quote['cash_refund'],
            'debt_offset_amount' => $quote['debt_offset'],
            'change_amount' => $quote['change'],
            'debt_change' => $quote['debt_change'],
            'debt_before' => $quote['debt_before'],
            'debt_after' => $quote['debt_after'],
        ]);
    }

    /**
     * Nội dung của lệnh sửa đơn. Dòng có `id` là dòng đang có của đơn. Dòng không có `id` là dòng thêm mới,
     * chọn lô và cách bán như lúc tạo đơn. `paid_amount` là tổng số khách sỉ đã trả cho đơn (sửa lúc bán
     * bấm nhầm), không gửi chung với `extra_cash` là tiền đưa thêm.
     *
     * @return array{lines: array<int, array<string, mixed>>, extra_cash?: int|null, paid_amount?: int|null, payment_method?: string|null}
     */
    private function validatedUpdate(Request $request): array
    {
        /** @var array{lines: array<int, array<string, mixed>>, extra_cash?: int|null, paid_amount?: int|null, payment_method?: string|null} $data */
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.id' => ['nullable', 'integer', 'distinct'],
            'lines.*.lot_id' => ['required_without:lines.*.id', 'nullable', 'integer'],
            'lines.*.packaging_id' => ['nullable', 'integer'],
            'lines.*.by_base_unit' => ['nullable', 'boolean'],
            'lines.*.unit_base_qty' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'lines.*.unit_price' => ['required_without:lines.*.id', 'nullable', 'integer', 'min:1', 'max:1000000000'],
            'extra_cash' => ['nullable', 'integer', 'min:0', 'max:100000000000', 'prohibits:paid_amount'],
            'paid_amount' => ['nullable', 'required_with:payment_method', 'integer', 'min:0', 'max:100000000000'],
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
        ]);

        return $data;
    }

    public function update(Request $request, int $sale): JsonResponse
    {
        $data = $this->validatedUpdate($request);

        $result = $this->sales->update($this->stall($request), $this->user($request), $sale, $data);
        $fresh = $this->find($request, $result['sale']->id);

        return response()->json([
            'data' => $this->detail($fresh),
            'cash_refund_amount' => $result['cash_refund'],
            'debt_offset_amount' => $result['debt_offset'],
            'change_amount' => $result['change'],
            'debt_change' => $result['debt_change'],
            'debt_after' => $fresh->customer?->debt_balance,
        ]);
    }

    /** Tính thử màn Khách trả hàng: trừ vào nợ bao nhiêu, trả lại tiền mặt bao nhiêu. */
    public function quoteReturn(Request $request, int $sale): JsonResponse
    {
        $lines = $this->validatedReturn($request)['lines'];
        $quote = $this->returns->quote($this->find($request, $sale), $lines);

        return response()->json([
            'total_amount' => $quote['total_amount'],
            'debt_offset_amount' => $quote['debt_offset_amount'],
            'cash_refund_amount' => $quote['cash_refund_amount'],
            'debt_before' => $quote['debt_before'],
            'debt_after' => $quote['debt_after'],
            'lines' => array_map(fn (array $r): array => [
                'sale_line_id' => $r['line']->id,
                'quantity' => Qty::num($r['quantity']),
                'amount' => $r['amount'],
            ], $quote['lines']),
        ]);
    }

    public function storeReturn(Request $request, int $sale): JsonResponse
    {
        $data = $this->validatedReturn($request);
        $return = $this->returns->create(
            $this->stall($request),
            $this->user($request),
            $sale,
            $data['lines'],
            $data['note'] ?? null,
            isset($data['expected_refund']) ? (int) $data['expected_refund'] : null,
        );

        return response()->json([
            'data' => Present::saleReturn($return->load('lines')),
            'sale' => $this->detail($this->find($request, $sale)),
        ], 201);
    }

    private function find(Request $request, int $id): Sale
    {
        $sale = Sale::query()
            ->where('stall_id', $this->stall($request)->id)
            ->with(['customer', 'seller', 'shift.closer', 'lines.product', 'lines.lot.supplier', 'returns.lines'])
            ->find($id);

        if ($sale === null) {
            throw new DomainException('Không tìm thấy đơn này.', 'SALE_NOT_FOUND', 404);
        }

        return $sale;
    }

    /**
     * Chi tiết đơn kèm ca của đơn (ngày, đang mở hay đã chốt, ai chốt).
     *
     * @return array<string, mixed>
     */
    private function detail(Sale $sale): array
    {
        return [...Present::sale($sale, detail: true), 'shift' => Present::shiftRef($sale->shift, detail: true)];
    }

    /**
     * Không lọc: cộng số liệu theo ca của các ca trong khoảng (một ca thì đúng bằng số của ca đó).
     *
     * Tiền đã thu chia thành tiền mặt và chuyển khoản như ở màn Báo cáo (tiền mặt đã trừ tiền trả lại khách).
     *
     * @param  array<int, array{orders_count: int, revenue: int, sales_paid: int, new_debt: int, debt_orders_count: int, debt_customers_count: int, debt_collected: int, cash_refunded: int, collected: int, cash_collected: int, transfer_collected: int, profit: int, lots_missing_bao_price: int}>  $per
     * @return array<string, int>
     */
    private function periodSummary(array $per): array
    {
        $sum = ['orders_count' => 0, 'debt_orders_count' => 0, 'revenue' => 0, 'collected' => 0, 'cash_collected' => 0, 'transfer_collected' => 0, 'debt_collected' => 0, 'new_debt' => 0, 'debt_customers_count' => 0];
        $paid = 0;

        foreach ($per as $row) {
            foreach (array_keys($sum) as $key) {
                $sum[$key] += $row[$key];
            }
            $paid += $row['sales_paid'];
        }

        // Nhiều ca: một khách nợ ở hai ca vẫn chỉ là một khách.
        if (count($per) > 1) {
            $sum['debt_customers_count'] = Sale::query()
                ->whereIn('shift_id', array_keys($per))
                ->where('debt_amount', '>', 0)
                ->distinct()
                ->count('customer_id');
        }

        return [...$sum, 'paid_amount' => $paid];
    }

    /**
     * Có lọc: tính trên mọi đơn khớp lọc (không chỉ trang đang xem). Tiền đã thu và thu nợ
     * không chia được theo đơn nên để null.
     *
     * @param  Builder<Sale>  $query
     * @return array<string, int|null>
     */
    private function filteredSummary(Builder $query): array
    {
        $row = (clone $query)->toBase()
            ->selectRaw('COUNT(*) as c, SUM(CASE WHEN debt_amount > 0 THEN 1 ELSE 0 END) as dc')
            ->selectRaw('SUM(total_amount - returned_amount) as r, SUM(paid_amount) as p, SUM(debt_amount) as d')
            ->selectRaw('COUNT(DISTINCT CASE WHEN debt_amount > 0 THEN customer_id END) as dcust')
            ->first();

        return [
            'orders_count' => (int) ($row->c ?? 0),
            'debt_orders_count' => (int) ($row->dc ?? 0),
            'revenue' => (int) ($row->r ?? 0),
            'collected' => null,
            'cash_collected' => null,
            'transfer_collected' => null,
            'debt_collected' => null,
            'new_debt' => (int) ($row->d ?? 0),
            'debt_customers_count' => (int) ($row->dcust ?? 0),
            'paid_amount' => (int) ($row->p ?? 0),
        ];
    }

    /**
     * @return array{customer_id?: int|null, cash_given: int, payment_method?: string|null, offline_at?: string|null, expected_change?: int|null, note?: string|null, lines: array<int, array<string, mixed>>}
     */
    private function validated(Request $request, bool $requireCash): array
    {
        /** @var array{customer_id?: int|null, cash_given: int, payment_method?: string|null, offline_at?: string|null, expected_change?: int|null, note?: string|null, lines: array<int, array<string, mixed>>} $data */
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            // Đơn app lưu lúc mất mạng rồi gửi bù: giờ máy tạo đơn.
            'offline_at' => ['nullable', 'date'],
            // Tiền trả lại khách app đã hiện cho vựa. Nợ của khách đổi làm số này khác đi thì không lưu.
            'expected_change' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'cash_given' => [$requireCash ? 'required' : 'nullable', 'integer', 'min:0', 'max:100000000000'],
            // Hình thức của tiền khách đưa. Không gửi thì là tiền mặt, như app cũ.
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.lot_id' => ['required', 'integer'],
            'lines.*.packaging_id' => ['nullable', 'integer'],
            'lines.*.by_base_unit' => ['nullable', 'boolean'],
            'lines.*.unit_base_qty' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'lines.*.unit_price' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ]);

        return $data;
    }

    /**
     * @return array{lines: array<int, array{sale_line_id: int, quantity: int|float|string}>, note?: string|null, expected_refund?: int|string|null}
     */
    private function validatedReturn(Request $request): array
    {
        /** @var array{lines: array<int, array{sale_line_id: int, quantity: int|float|string}>, note?: string|null, expected_refund?: int|string|null} $data */
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.sale_line_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:500'],
            // Tiền mặt vựa đã trả lại khách (app ghi lúc mất mạng): máy chủ tính ra khác thì không lưu.
            'expected_refund' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
        ]);

        return $data;
    }
}
