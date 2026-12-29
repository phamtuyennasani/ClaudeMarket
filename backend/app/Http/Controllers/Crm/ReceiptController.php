<?php

namespace App\Http\Controllers\Crm;

use App\Enums\ReceiptStatus;
use App\Http\Presenters\CrmPresent;
use App\Models\ActivityLog;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\ReceiptExpense;
use App\Models\ReceiptLine;
use App\Models\ReceiptLineMedia;
use App\Models\StockAdjustment;
use App\Models\SupplierPayment;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\PayableService;
use App\Services\Crm\ReceiptAdminService;
use App\Services\Crm\TodoService;
use App\Services\LotStats;
use App\Support\Qty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * T03 danh sách, T04 tạo và sửa, T05 chi tiết phiếu nhập cùng các thao tác trên phiếu.
 * Luật nghiệp vụ nằm ở ReceiptAdminService; controller chỉ kiểm dữ liệu gửi lên và dựng dữ liệu cho trang.
 */
class ReceiptController extends CrmController
{
    private const PRICE = ['nullable', 'integer', 'min:0', 'max:1000000000'];

    /** Giá trị của ô lọc trạng thái cho thẻ "Nhận dư hàng". */
    private const OVER = 'over';

    public function __construct(
        private readonly ReceiptAdminService $receipts,
        private readonly PayableService $payables,
        private readonly LotStats $lotStats,
        private readonly TodoService $todo,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $stallId = $this->stallFilter($request);
        $code = $request->string('q')->trim()->toString();
        $supplierId = $request->integer('supplier_id');
        $from = $this->day($request, 'from');
        $to = $this->day($request, 'to');

        $base = CrmAccess::scope(Receipt::query(), $user)
            ->when($stallId !== null, fn ($q) => $q->where('stall_id', $stallId))
            ->when($code !== '', fn ($q) => $q->where('code', 'like', '%'.$code.'%'))
            ->when($supplierId > 0, fn ($q) => $q->whereHas('lines', fn ($l) => $l->where('supplier_id', $supplierId)))
            ->when($from !== null, fn ($q) => $q->whereDate('receipt_date', '>=', $from->toDateString()))
            ->when($to !== null, fn ($q) => $q->whereDate('receipt_date', '<=', $to->toDateString()))
            ->when($request->boolean('overdue'), fn ($q) => $q->whereIn('id', $this->todo->receiptQuery('bao_overdue', $user)->select('receipts.id')));

        // Số đếm trên các thẻ trạng thái theo đúng bộ lọc đang chọn, trừ chính ô trạng thái.
        $counts = (clone $base)->toBase()->groupBy('status')->selectRaw('status, COUNT(*) as c')->pluck('c', 'status');
        // Thẻ "Nhận dư hàng" không phải trạng thái riêng: phiếu nhận thiếu hay đã nhận đều có thể còn phần dư chờ xử lý.
        $onlyOver = $request->string('status')->toString() === self::OVER;
        $status = $onlyOver ? null : ReceiptStatus::tryFrom($request->string('status')->toString());
        $over = fn ($q) => $q->whereIn('id', $this->todo->receiptQuery('over', $user)->select('receipts.id'));
        $overCount = (clone $base)->tap($over)->count();

        $page = $base
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->when($onlyOver, $over)
            ->with(['stall', 'creator', 'parent', 'stallPaidConfirmer', 'lines.supplier', 'lots'])
            ->orderByDesc('receipt_date')
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('crm/receipts/Index', [
            'receipts' => $this->paged($page, fn (Receipt $r): array => CrmPresent::receiptRow($r, CrmAccess::seesCost($user))),
            'counts' => collect(ReceiptStatus::cases())
                ->mapWithKeys(fn (ReceiptStatus $s): array => [$s->value => (int) ($counts[$s->value] ?? 0)])->all(),
            'over_count' => $overCount,
            'statuses' => CrmPresent::receiptStatuses(),
            'suppliers' => $this->supplierOptions($supplierId > 0 ? [$supplierId] : []),
            'filters' => $this->filters($request, ['q', 'status', 'supplier_id', 'stall_id', 'from', 'to']) + ['overdue' => $request->boolean('overdue')],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('crm/receipts/Form', [
            'receipt' => null,
            'products' => $this->productOptions(),
            'suppliers' => $this->supplierOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $receipt = $this->receipts->save($this->user($request), null, $data, $request->boolean('send'));

        return $this->afterSave($receipt);
    }

    public function show(Request $request, Receipt $receipt): Response|RedirectResponse
    {
        $user = $this->user($request);
        CrmAccess::assertStall($user, $receipt->stall_id);
        $canAct = CrmAccess::canAct($user, 'receipts');

        // Phiếu nháp chưa có gì để theo dõi: người được thao tác vào thẳng màn sửa.
        if ($receipt->status === ReceiptStatus::Draft && $canAct) {
            return redirect()->route('crm.receipts.edit', $receipt);
        }

        $receipt->load([
            'stall', 'creator', 'receiver', 'canceller', 'parent', 'stallPaidConfirmer', 'lines.product', 'lines.supplier', 'lines.media',
            'lines.overReceipt', 'lines.overResolver', 'lots',
        ]);
        $seesCost = CrmAccess::seesCost($user);
        $status = $receipt->status;
        $paid = SupplierPayment::query()->where('receipt_id', $receipt->id)->pluck('supplier_id')->map(fn ($id): int => (int) $id)->all();

        return Inertia::render('crm/receipts/Show', [
            'receipt' => CrmPresent::receiptDetail($receipt, $seesCost, $this->lotStats->forLots($receipt->lots->modelKeys()), $paid),
            // Khoản phải trả nhà cung cấp của phiếu: cần quyền Công nợ nhà cung cấp, vốn đã gồm quyền giá vốn.
            'payables' => $status->isReceived() && CrmAccess::canView($user, 'payables') ? $this->payables->forReceipt($receipt) : null,
            // Chi phí phát sinh là chi phí của thương lái: chỉ người có quyền giá vốn mới thấy.
            'expenses' => $seesCost ? $this->expenses($receipt) : null,
            'history' => $this->history($receipt, $seesCost),
            'can' => [
                'edit' => $canAct && $status->isEditable(),
                'cancel' => $canAct && $status->isEditable(),
                'receive' => $canAct && $status === ReceiptStatus::Waiting,
                'confirm_short' => $canAct && $status === ReceiptStatus::Short,
                'resolve_over' => $canAct && $status->isPricing() && $receipt->lines->contains(fn (ReceiptLine $l): bool => $l->isOverPending()),
                'set_prices' => $canAct && $status->isPricing(),
                'set_cost' => $canAct && $seesCost && $status->isPricing(),
                'delete_line' => $canAct && $status->isPricing(),
                'complete' => $canAct && $status === ReceiptStatus::Received,
                'expenses' => $canAct && $seesCost && $status !== ReceiptStatus::Cancelled,
            ],
        ]);
    }

    public function edit(Request $request, Receipt $receipt): Response|RedirectResponse
    {
        $user = $this->user($request);
        CrmAccess::assertStall($user, $receipt->stall_id);

        if (! $receipt->status->isEditable()) {
            return redirect()->route('crm.receipts.show', $receipt)
                ->with('error', 'Vựa đã nhận hàng nên không sửa toàn bộ phiếu được nữa. Giá vẫn nhập được ngay trên chi tiết phiếu.');
        }

        $receipt->load('lines');
        $seesCost = CrmAccess::seesCost($user);

        return Inertia::render('crm/receipts/Form', [
            'receipt' => [
                'id' => $receipt->id,
                'code' => $receipt->code,
                'status' => $receipt->status->value,
                'status_label' => $receipt->status->crmLabel(),
                'stall_id' => $receipt->stall_id,
                'receipt_date' => $receipt->receipt_date->format('Y-m-d'),
                'note' => $receipt->note,
                'sent_at' => $receipt->sent_at?->toIso8601String(),
                'updated_at' => $receipt->updated_at?->toIso8601String(),
                'lines' => $receipt->lines->map(fn (ReceiptLine $line): array => [
                    'id' => $line->id,
                    'product_id' => $line->product_id,
                    'supplier_id' => $line->supplier_id,
                    'packaging_id' => $line->packaging_id,
                    'unit_base_qty' => Qty::num($line->unit_base_qty),
                    'expected_qty' => Qty::num($line->expected_qty),
                    'default_sale_price' => $line->default_sale_price,
                    'bao_price' => $line->bao_price,
                    'note' => $line->note,
                ] + ($seesCost ? ['cost_price' => $line->cost_price] : []))->all(),
            ],
            'products' => $this->productOptions($receipt->lines->pluck('product_id')->all()),
            'suppliers' => $this->supplierOptions($receipt->lines->pluck('supplier_id')->filter()->all()),
        ]);
    }

    public function update(Request $request, Receipt $receipt): RedirectResponse
    {
        $data = $this->validated($request);
        $receipt = $this->receipts->save($this->user($request), $receipt, $data, $request->boolean('send'));

        return $this->afterSave($receipt);
    }

    public function cancel(Request $request, Receipt $receipt): RedirectResponse
    {
        CrmAccess::assertStall($this->user($request), $receipt->stall_id);

        // Phiếu đã gửi thì vựa đang thấy: phải có lý do để vựa và người khác biết vì sao hủy.
        $data = $request->validate([
            'reason' => [Rule::requiredIf($receipt->status === ReceiptStatus::Waiting), 'nullable', 'string', 'max:500'],
        ]);
        $reason = trim((string) ($data['reason'] ?? ''));

        $this->receipts->cancel($this->user($request), $receipt, $reason === '' ? null : $reason);

        return redirect()->route('crm.receipts.show', $receipt)->with('success', 'Đã hủy phiếu '.$receipt->code.'.');
    }

    /** H14 Nhận hàng thay vựa. */
    public function receive(Request $request, Receipt $receipt): RedirectResponse
    {
        /** @var array{lines: array<int, array{line_id: int, received_qty: int|float|string}>, note?: string|null} $data */
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.line_id' => ['required', 'integer', 'distinct'],
            'lines.*.received_qty' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $receipt = $this->receipts->receiveOnBehalf($this->user($request), $receipt, $data['lines'], $data['note'] ?? null);

        $message = $receipt->status === ReceiptStatus::Short
            ? 'Đã nhận hàng thay vựa. Phiếu có dòng thiếu, cần xác nhận phần thiếu.'
            : 'Đã nhận hàng thay vựa. Tồn kho của vựa đã tăng.';
        $over = $receipt->lines()->where('over_qty', '>', 0)->exists();

        return back()->with('success', $message.($over ? ' Có dòng nhận dư, cần lập phiếu cho phần dư.' : ''));
    }

    /** Lập phiếu mới cho phần hàng nhận dư của các dòng đã chọn; phiếu mới tự vào kho. */
    public function overReceipt(Request $request, Receipt $receipt): RedirectResponse
    {
        /** @var array{line_ids: array<int, int>} $data */
        $data = $request->validate([
            'line_ids' => ['required', 'array', 'min:1', 'max:200'],
            'line_ids.*' => ['integer', 'distinct'],
        ]);

        $child = $this->receipts->createOverReceipt($this->user($request), $receipt, $data['line_ids']);

        return back()->with('success', 'Đã lập phiếu '.$child->code.' cho phần nhận dư. Hàng đã vào kho, chờ vựa về giá cho lái.');
    }

    /** Bỏ qua phần nhận dư, bắt buộc có lý do vì vựa nhận thông báo. */
    public function dismissOver(Request $request, Receipt $receipt): RedirectResponse
    {
        /** @var array{line_ids: array<int, int>, reason: string} $data */
        $data = $request->validate([
            'line_ids' => ['required', 'array', 'min:1', 'max:200'],
            'line_ids.*' => ['integer', 'distinct'],
            'reason' => ['required', 'string', 'max:300'],
        ]);

        $this->receipts->dismissOver($this->user($request), $receipt, $data['line_ids'], trim($data['reason']));

        return back()->with('success', 'Đã bỏ qua phần nhận dư và báo cho vựa.');
    }

    /** H06 Xác nhận phiếu thiếu hàng, kèm xóa các dòng không về hàng nếu có chọn. */
    public function confirmShort(Request $request, Receipt $receipt): RedirectResponse
    {
        /** @var array{delete_line_ids?: array<int, int>} $data */
        $data = $request->validate([
            'delete_line_ids' => ['nullable', 'array', 'max:200'],
            'delete_line_ids.*' => ['integer', 'distinct'],
        ]);

        $this->receipts->confirmShort($this->user($request), $receipt, $data['delete_line_ids'] ?? []);

        return back()->with('success', 'Đã xác nhận phiếu thiếu hàng.');
    }

    public function destroyLine(Request $request, Receipt $receipt, int $line): RedirectResponse
    {
        $this->receipts->deleteLine($this->user($request), $receipt, $line);

        return back()->with('success', 'Đã xóa dòng không về hàng.');
    }

    /** Nhập giá tại chỗ trên chi tiết phiếu đã nhận: chỉ các ô có gửi lên mới được ghi. */
    public function prices(Request $request, Receipt $receipt): RedirectResponse
    {
        /** @var array{lines: array<int, array{line_id: int, default_sale_price?: int|null, bao_price?: int|null, cost_price?: int|null}>} $data */
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.line_id' => ['required', 'integer', 'distinct'],
            'lines.*.default_sale_price' => ['sometimes', ...self::PRICE],
            'lines.*.bao_price' => ['sometimes', ...self::PRICE],
            'lines.*.cost_price' => ['sometimes', ...self::PRICE],
        ]);

        $this->receipts->setPrices($this->user($request), $receipt, $data['lines']);

        return back()->with('success', 'Đã lưu giá.');
    }

    /** H07 Hoàn tất phiếu. */
    public function complete(Request $request, Receipt $receipt): RedirectResponse
    {
        $this->receipts->complete($this->user($request), $receipt);

        return back()->with('success', 'Đã hoàn tất phiếu '.$receipt->code.'.');
    }

    /** Xác nhận vựa đã trả tiền lấy hàng của phiếu: chỉ thương lái, không kèm số tiền. */
    public function markStallPaid(Request $request, Receipt $receipt): RedirectResponse
    {
        $this->receipts->markStallPaid($this->user($request), $receipt);

        return back()->with('success', 'Đã xác nhận vựa thanh toán phiếu '.$receipt->code.'.');
    }

    public function unmarkStallPaid(Request $request, Receipt $receipt): RedirectResponse
    {
        $this->receipts->unmarkStallPaid($this->user($request), $receipt);

        return back()->with('success', 'Đã bỏ xác nhận thanh toán của phiếu '.$receipt->code.'.');
    }

    /** H13 Ảnh và video vựa chụp lúc nhận hàng. */
    public function media(Request $request, ReceiptLineMedia $media): StreamedResponse
    {
        $media->load('line.receipt');
        abort_if($media->line?->receipt === null, 404);
        CrmAccess::assertStall($this->user($request), $media->line->receipt->stall_id);

        return Storage::disk($media->disk)->response($media->path, $media->original_name);
    }

    /**
     * @return array{stall_id: int, receipt_date: string, note?: string|null, lines?: array<int, array<string, mixed>>}
     */
    private function validated(Request $request): array
    {
        /** @var array{stall_id: int, receipt_date: string, note?: string|null, lines?: array<int, array<string, mixed>>} $data */
        $data = $request->validate([
            'stall_id' => ['required', 'integer', 'exists:stalls,id'],
            'receipt_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
            'send' => ['sometimes', 'boolean'],
            'lines' => ['nullable', 'array', 'max:200'],
            'lines.*.id' => ['nullable', 'integer'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.supplier_id' => ['nullable', 'integer'],
            'lines.*.packaging_id' => ['nullable', 'integer'],
            'lines.*.unit_base_qty' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'lines.*.expected_qty' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'lines.*.default_sale_price' => self::PRICE,
            'lines.*.bao_price' => self::PRICE,
            'lines.*.cost_price' => self::PRICE,
            'lines.*.note' => ['nullable', 'string', 'max:500'],
        ]);

        return $data;
    }

    private function afterSave(Receipt $receipt): RedirectResponse
    {
        if ($receipt->status === ReceiptStatus::Draft) {
            return redirect()->route('crm.receipts.edit', $receipt)->with('success', 'Đã lưu nháp phiếu '.$receipt->code.'.');
        }

        return redirect()->route('crm.receipts.show', $receipt)
            ->with('success', $receipt->wasChanged('status') ? 'Đã gửi phiếu '.$receipt->code.' cho vựa.' : 'Đã lưu phiếu '.$receipt->code.'.');
    }

    /**
     * Chi phí phát sinh của phiếu cùng gợi ý loại chi đã dùng (nhiều lần trước).
     *
     * @return array{rows: array<int, array<string, mixed>>, total: int, kinds: array<int, string>}
     */
    private function expenses(Receipt $receipt): array
    {
        $rows = $receipt->expenses()->with('creator')->get();

        return [
            'rows' => $rows->map(fn (ReceiptExpense $e): array => [
                'id' => $e->id,
                'kind' => $e->kind,
                'amount' => $e->amount,
                'note' => $e->note,
                'created_by' => $e->creator?->name,
                'created_at' => $e->created_at?->toIso8601String(),
            ])->all(),
            'total' => (int) $rows->sum('amount'),
            'kinds' => ReceiptExpense::query()
                ->toBase()
                ->select('kind')
                ->groupBy('kind')
                ->orderByRaw('COUNT(*) DESC')
                ->orderBy('kind')
                ->limit(30)
                ->pluck('kind')
                ->map(fn ($kind): string => (string) $kind)
                ->all(),
        ];
    }

    /**
     * N04 Lịch sử thay đổi của phiếu, mới nhất trước. Dòng về giá vốn chỉ hiện với người có quyền giá vốn.
     *
     * @return array<int, array<string, mixed>>
     */
    private function history(Receipt $receipt, bool $seesCost): array
    {
        $logs = ActivityLog::query()
            ->where(fn ($q) => $q
                ->where(fn ($b) => $b->where('subject_type', $receipt->getTable())->where('subject_id', $receipt->id))
                // Các lần điều chỉnh tồn lô của phiếu, kể cả sau khi phiếu hoàn tất.
                ->orWhere(fn ($b) => $b->where('subject_type', (new StockAdjustment)->getTable())
                    ->whereIn('subject_id', StockAdjustment::query()->select('id')
                        ->whereIn('lot_id', Lot::query()->select('id')->where('receipt_id', $receipt->id)))))
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->reject(fn (ActivityLog $log): bool => ! $seesCost && CrmPresent::activityNeedsCost($log));

        return CrmPresent::activities($logs);
    }
}
