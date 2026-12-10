<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ShiftStatus;
use App\Http\Presenters\Present;
use App\Models\Lot;
use App\Models\Shift;
use App\Services\MetricsService;
use App\Services\ProductImage;
use App\Services\ShiftService;
use App\Support\MarketTime;
use App\Support\Qty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftController extends ApiController
{
    public function __construct(
        private readonly ShiftService $shifts,
        private readonly MetricsService $metrics,
    ) {}

    /** Ca đang mở kèm số đơn, doanh thu, tiền đã thu và lợi nhuận tính tới lúc này. */
    public function current(Request $request): JsonResponse
    {
        $shift = $this->shifts->current($this->stall($request));

        $stats = $this->metrics->forShift($shift);

        return response()->json([
            'data' => Present::shift($shift, $stats),
            'stats' => $stats,
        ]);
    }

    /** Các ca trước, mới nhất trước. */
    public function index(Request $request): JsonResponse
    {
        $page = Shift::query()
            ->where('stall_id', $this->stall($request)->id)
            ->where('status', ShiftStatus::Closed)
            ->with(['closer', 'counts.lot.product'])
            ->orderByDesc('work_date')
            ->paginate($this->perPage($request, 20));

        return response()->json([
            'data' => collect($page->items())->map(fn (Shift $s): array => Present::shift($s))->all(),
            'meta' => Present::meta($page),
        ]);
    }

    /** Bảng đếm tồn để chốt ca: mọi lô còn hàng kèm số trên sổ lúc này. */
    public function countSheet(Request $request): JsonResponse
    {
        $stall = $this->stall($request);
        $shift = $this->shifts->current($stall);

        $lots = Lot::query()
            ->where('stall_id', $stall->id)
            ->where('remaining_qty', '>', 0)
            ->with('product')
            ->orderBy('product_id')
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        $stats = $this->metrics->forShift($shift);

        return response()->json([
            'shift' => Present::shift($shift, $stats),
            'stats' => [
                'orders_count' => $stats['orders_count'],
                'revenue' => $stats['revenue'],
                // Tiền đã thu là số sạp nộp về đầu mối: tiền bán hàng cộng thu nợ cũ, trừ tiền trả lại khách.
                'collected' => $stats['collected'],
                'sales_paid' => $stats['sales_paid'],
                'debt_collected' => $stats['debt_collected'],
                'cash_refunded' => $stats['cash_refunded'],
                // Hai phần của tiền đã thu: tiền mặt sạp cầm và tiền khách chuyển khoản.
                'cash_collected' => $stats['cash_collected'],
                'transfer_collected' => $stats['transfer_collected'],
            ],
            'lines' => $lots->map(fn (Lot $lot): array => [
                'lot_id' => $lot->id,
                'product_id' => $lot->product_id,
                'product_name' => $lot->product->name,
                'image_url' => ProductImage::urlFor($lot->product),
                'base_unit' => $lot->product->base_unit,
                'received_at' => MarketTime::iso($lot->received_at),
                'packaging_label' => $lot->packaging_label,
                'book_qty' => Qty::num($lot->remaining_qty),
            ])->all(),
        ]);
    }

    /**
     * Chốt ca. App gửi cho mỗi lô số trên sổ đã thấy (book_qty) và số đếm được.
     * Nếu sổ đã đổi vì có đơn mới, máy chủ trả 409 STOCK_CHANGED kèm các lô cần đếm lại.
     */
    public function close(Request $request): JsonResponse
    {
        /** @var array{lines: array<int, array{lot_id: int, book_qty: int|float|string, counted_qty: int|float|string, note?: string|null}>} $data */
        $data = $request->validate([
            'lines' => ['present', 'array', 'max:1000'],
            'lines.*.lot_id' => ['required', 'integer', 'distinct'],
            'lines.*.book_qty' => ['required', 'numeric', 'min:0'],
            'lines.*.counted_qty' => ['required', 'numeric', 'min:0'],
            'lines.*.note' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->shifts->close($this->stall($request), $this->user($request), $data['lines']);

        return response()->json([
            'closed' => Present::shift($result['closed']->load(['closer', 'counts.lot.product'])),
            'current' => Present::shift($result['next']->refresh()),
        ]);
    }
}
