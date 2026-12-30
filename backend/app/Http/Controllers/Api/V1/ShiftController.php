<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ShiftExpenseKind;
use App\Enums\ShiftStatus;
use App\Http\Presenters\Present;
use App\Models\Lot;
use App\Models\Sale;
use App\Models\Shift;
use App\Services\MetricsService;
use App\Services\ProductImage;
use App\Services\ShiftService;
use App\Support\MarketTime;
use App\Support\Qty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
            ->with(['closer', 'counts.lot.product', 'spoils.lot.product', 'expenses'])
            ->orderByDesc('work_date')
            ->orderByDesc('id')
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
            ->with(['product', 'supplier'])
            ->orderBy('product_id')
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        $stats = $this->metrics->forShift($shift);
        $next = $this->shifts->upcoming($stall);

        return response()->json([
            'shift' => Present::shift($shift, $stats),
            'stats' => [
                'orders_count' => $stats['orders_count'],
                'revenue' => $stats['revenue'],
                // Tiền đã thu là số vựa nộp về thương lái: tiền bán hàng cộng thu nợ cũ, trừ tiền trả lại khách.
                'collected' => $stats['collected'],
                'sales_paid' => $stats['sales_paid'],
                'debt_collected' => $stats['debt_collected'],
                'cash_refunded' => $stats['cash_refunded'],
                // Hai phần của tiền đã thu: tiền mặt vựa cầm và tiền khách chuyển khoản.
                'cash_collected' => $stats['cash_collected'],
                'transfer_collected' => $stats['transfer_collected'],
            ],
            'lines' => $lots->map(fn (Lot $lot): array => [
                'lot_id' => $lot->id,
                'product_id' => $lot->product_id,
                'product_name' => $lot->product->name,
                'supplier_name' => $lot->supplier?->name,
                'image_url' => ProductImage::urlFor($lot->product),
                'base_unit' => $lot->product->base_unit,
                'received_at' => MarketTime::iso($lot->received_at),
                'packaging_label' => $lot->packaging_label,
                'book_qty' => Qty::num($lot->remaining_qty),
            ])->all(),
            // Đơn còn món chưa chốt giá: app liệt kê để vựa nhập giá trước khi chốt.
            'unpriced_sales' => $this->shifts->unpricedSales($shift)->map(fn (Sale $s): array => Present::unpricedSale($s))->all(),
            // Khoản chi đã lưu nháp trong ca (máy nào lưu cũng được), để app điền sẵn.
            'expense_draft' => Present::expenseDraft($shift->loadMissing('draftSaver')),
            // Ca sẽ tự mở nếu chốt lúc này.
            'next_shift' => [
                'work_date' => $next->work_date->format('Y-m-d'),
                'slot' => $next->slot->value,
                'label' => $next->label(),
            ],
        ]);
    }

    /**
     * Lưu nháp các khoản chi và ghi chú của ca đang mở, chưa chốt. App gửi đủ các khoản đang nhập (cùng dạng
     * `expenses` của lệnh chốt), lần lưu sau thay cả bản nháp; gửi rỗng là bỏ hết.
     */
    public function saveExpenseDraft(Request $request): JsonResponse
    {
        /** @var array{expenses: array<int, array{kind: string, name?: string|null, amount: int, note?: string|null}>, note?: string|null} $data */
        $data = $request->validate([
            'expenses' => ['present', 'array', 'max:50'],
            'expenses.*.kind' => ['required', Rule::enum(ShiftExpenseKind::class)],
            // Nháp chưa bắt tên khoản khác: lúc chốt mới bắt.
            'expenses.*.name' => ['nullable', 'string', 'max:100'],
            'expenses.*.amount' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'expenses.*.note' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $shift = $this->shifts->saveExpenseDraft($this->stall($request), $this->user($request), $data['expenses'], self::sentNote($data));

        return response()->json(['data' => Present::expenseDraft($shift)]);
    }

    /**
     * Chốt ca. App gửi cho mỗi lô số trên sổ đã thấy (book_qty) và số đếm được, cùng các khoản vựa chi trong ca
     * và ghi chú của vựa cho cả ca (không bắt buộc).
     * Nếu sổ đã đổi vì có đơn mới, máy chủ trả 409 STOCK_CHANGED kèm các lô cần đếm lại.
     */
    public function close(Request $request): JsonResponse
    {
        /** @var array{shift_id?: int|string|null, lines: array<int, array{lot_id: int, book_qty: int|float|string, counted_qty: int|float|string, note?: string|null}>, expenses?: array<int, array{kind: string, name?: string|null, amount: int, note?: string|null}>|null, note?: string|null} $data */
        $data = $request->validate([
            // Ca app đang đếm. App bản cũ không gửi thì chốt ca đang mở như trước.
            'shift_id' => ['nullable', 'integer'],
            'lines' => ['present', 'array', 'max:1000'],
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
            // Ghi chú của vựa cho cả ca, về CRM cùng ca đã chốt.
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->shifts->close(
            $this->stall($request),
            $this->user($request),
            $data['lines'],
            $data['expenses'] ?? [],
            isset($data['shift_id']) ? (int) $data['shift_id'] : null,
            self::sentNote($data),
        );

        return response()->json([
            'closed' => Present::shift($result['closed']->load(['closer', 'counts.lot.product', 'spoils.lot.product', 'expenses'])),
            'current' => Present::shift($result['next']->refresh()),
        ]);
    }

    /**
     * Ghi chú app gửi: ô để trống tới đây là null nên đổi lại thành chuỗi rỗng (vựa bỏ ghi chú). App bản cũ không
     * gửi trường này thì null.
     *
     * @param  array<string, mixed>  $data
     */
    private static function sentNote(array $data): ?string
    {
        return array_key_exists('note', $data) ? (string) $data['note'] : null;
    }
}
