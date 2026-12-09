<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainException;
use App\Http\Presenters\Present;
use App\Models\Sale;
use App\Models\Shift;
use App\Services\MetricsService;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Support\Qty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SaleController extends ApiController
{
    public function __construct(
        private readonly SaleService $sales,
        private readonly ReturnService $returns,
        private readonly ShiftService $shifts,
        private readonly MetricsService $metrics,
    ) {}

    /** Đơn trong ca: mặc định là ca đang mở, truyền shift_id để xem ca trước. */
    public function index(Request $request): JsonResponse
    {
        $stall = $this->stall($request);

        $shift = $request->filled('shift_id')
            ? Shift::query()->where('stall_id', $stall->id)->find($request->integer('shift_id'))
            : $this->shifts->current($stall);

        if ($shift === null) {
            throw new DomainException('Không tìm thấy ca này.', 'SHIFT_NOT_FOUND', 404);
        }

        $page = Sale::query()
            ->where('stall_id', $stall->id)
            ->where('shift_id', $shift->id)
            ->with(['customer', 'seller'])
            ->withCount('lines')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        $stats = $this->metrics->forShift($shift);

        return response()->json([
            'shift' => Present::shift($shift, $shift->isOpen() ? $stats : null),
            'summary' => [
                'orders_count' => $stats['orders_count'],
                'debt_orders_count' => $stats['debt_orders_count'],
                'revenue' => $stats['revenue'],
                'collected' => $stats['collected'],
                'debt_collected' => $stats['debt_collected'],
                'new_debt' => $stats['new_debt'],
                'debt_customers_count' => $stats['debt_customers_count'],
            ],
            'data' => collect($page->items())->map(fn (Sale $s): array => Present::sale($s))->all(),
            'meta' => Present::meta($page),
        ]);
    }

    public function show(Request $request, int $sale): JsonResponse
    {
        return response()->json(['data' => Present::sale($this->find($request, $sale), detail: true)]);
    }

    /** Tính thử màn Thanh toán: kết quả, ghi nợ từ đơn, nợ của khách sau đơn. */
    public function quote(Request $request): JsonResponse
    {
        $data = $this->validated($request, requireCash: false);
        $quote = $this->sales->quote($this->stall($request), $data);

        return response()->json([
            'total_amount' => $quote['total_amount'],
            'cash_given' => $quote['cash_given'],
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
            'data' => Present::sale($sale, detail: true),
            'debt_after' => $sale->customer?->debt_balance,
        ], 201);
    }

    public function update(Request $request, int $sale): JsonResponse
    {
        // Dòng có `id` là dòng đang có của đơn. Dòng không có `id` là dòng thêm mới,
        // chọn lô và cách bán như lúc tạo đơn.
        /** @var array{lines: array<int, array<string, mixed>>, extra_cash?: int|null} $data */
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.id' => ['nullable', 'integer', 'distinct'],
            'lines.*.lot_id' => ['required_without:lines.*.id', 'nullable', 'integer'],
            'lines.*.packaging_id' => ['nullable', 'integer'],
            'lines.*.by_base_unit' => ['nullable', 'boolean'],
            'lines.*.unit_base_qty' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'lines.*.unit_price' => ['required_without:lines.*.id', 'nullable', 'integer', 'min:1', 'max:1000000000'],
            'extra_cash' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
        ]);

        $result = $this->sales->update($this->stall($request), $this->user($request), $sale, $data);
        $fresh = $this->find($request, $result['sale']->id);

        return response()->json([
            'data' => Present::sale($fresh, detail: true),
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
        $return = $this->returns->create($this->stall($request), $this->user($request), $sale, $data['lines'], $data['note'] ?? null);

        return response()->json([
            'data' => Present::saleReturn($return->load('lines')),
            'sale' => Present::sale($this->find($request, $sale), detail: true),
        ], 201);
    }

    private function find(Request $request, int $id): Sale
    {
        $sale = Sale::query()
            ->where('stall_id', $this->stall($request)->id)
            ->with(['customer', 'seller', 'shift', 'lines.product', 'lines.lot', 'returns.lines'])
            ->find($id);

        if ($sale === null) {
            throw new DomainException('Không tìm thấy đơn này.', 'SALE_NOT_FOUND', 404);
        }

        return $sale;
    }

    /**
     * @return array{customer_id?: int|null, cash_given: int, lines: array<int, array<string, mixed>>}
     */
    private function validated(Request $request, bool $requireCash): array
    {
        /** @var array{customer_id?: int|null, cash_given: int, lines: array<int, array<string, mixed>>} $data */
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'cash_given' => [$requireCash ? 'required' : 'nullable', 'integer', 'min:0', 'max:100000000000'],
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
     * @return array{lines: array<int, array{sale_line_id: int, quantity: int|float|string}>, note?: string|null}
     */
    private function validatedReturn(Request $request): array
    {
        /** @var array{lines: array<int, array{sale_line_id: int, quantity: int|float|string}>, note?: string|null} $data */
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.sale_line_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        return $data;
    }
}
