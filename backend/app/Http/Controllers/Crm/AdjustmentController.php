<?php

namespace App\Http\Controllers\Crm;

use App\Enums\ReceiptStatus;
use App\Http\Presenters\CrmPresent;
use App\Models\Lot;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Services\Crm\AdjustmentService;
use App\Services\Crm\CrmAccess;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\VietText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** T07 Điều chỉnh tồn và H05 Tạo điều chỉnh. */
class AdjustmentController extends CrmController
{
    public function __construct(private readonly AdjustmentService $adjustments) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $stallId = $this->stallFilter($request);
        $q = VietText::fold($request->string('q')->toString());

        $query = CrmAccess::scope(StockAdjustment::query(), $user)
            ->when($stallId !== null, fn ($b) => $b->where('stall_id', $stallId))
            ->when($q !== '', fn ($b) => $b->whereHas('lot.product', fn ($p) => $p->where('search_name', 'like', '%'.$q.'%')))
            ->when($request->string('direction')->toString() === 'up', fn ($b) => $b->where('delta_qty', '>', 0))
            ->when($request->string('direction')->toString() === 'down', fn ($b) => $b->where('delta_qty', '<', 0));

        $page = $this->betweenDays($query, $request, 'created_at')
            ->with(['stall', 'user', 'lot.product', 'lot.receipt'])
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('crm/adjustments/Index', [
            'adjustments' => $this->paged($page, fn (StockAdjustment $a): array => [
                'id' => $a->id,
                'stall' => CrmPresent::stallRef($a->stall),
                'lot_id' => $a->lot_id,
                'lot_code' => $a->lot?->code,
                'product_name' => $a->lot?->product?->name,
                'base_unit' => $a->lot?->product?->base_unit,
                'packaging_label' => $a->lot?->packaging_label,
                'unit_name' => $a->lot?->unit_name,
                'unit_base_qty' => $a->lot === null ? null : Qty::num($a->lot->unit_base_qty),
                'receipt_id' => $a->lot?->receipt_id,
                'receipt_code' => $a->lot?->receipt?->code,
                'before_qty' => Qty::num($a->before_qty),
                'delta_qty' => Qty::num($a->delta_qty),
                'after_qty' => Qty::num($a->after_qty),
                'note' => $a->note,
                'user' => $a->user?->name,
                'created_at' => MarketTime::iso($a->created_at),
            ]),
            // Ô chọn lô của hộp Tạo điều chỉnh, chỉ tải khi hộp mở.
            'lots' => Inertia::optional(fn (): array => $this->lotOptions($user, $stallId)),
            'can_create' => CrmAccess::canAct($user, 'adjustments'),
            'filters' => $this->filters($request, ['q', 'stall_id', 'direction', 'from', 'to']),
        ]);
    }

    /** Số chênh tính theo quy cách nhập của lô: dương là tăng, âm là giảm. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lot_id' => ['required', 'integer'],
            'delta' => ['required', 'numeric', 'not_in:0', 'min:-1000000', 'max:1000000'],
            'note' => ['required', 'string', 'min:2', 'max:500'],
        ]);

        $this->adjustments->create($this->user($request), (int) $data['lot_id'], $data['delta'], trim($data['note']));

        return back()->with('success', 'Đã điều chỉnh tồn.');
    }

    /**
     * Các lô còn điều chỉnh được: thuộc phiếu chưa hoàn tất. Khoản nhà cung cấp đã trả thì dịch vụ chặn lúc lưu.
     *
     * @return array<int, array<string, mixed>>
     */
    private function lotOptions(User $user, ?int $stallId): array
    {
        return CrmAccess::scope(Lot::query(), $user)
            ->when($stallId !== null, fn ($b) => $b->where('stall_id', $stallId))
            ->where(fn ($b) => $b->whereNull('receipt_id')
                ->orWhereHas('receipt', fn ($r) => $r->where('status', '!=', ReceiptStatus::Completed)))
            ->with(['product', 'stall', 'receipt'])
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit(500)
            ->get()
            ->map(fn (Lot $lot): array => [
                'id' => $lot->id,
                'code' => $lot->code,
                'stall' => CrmPresent::stallRef($lot->stall),
                'product_name' => $lot->product->name,
                'packaging_label' => $lot->packaging_label,
                'unit_name' => $lot->unit_name,
                'receipt_code' => $lot->receipt?->code,
                'received_at' => MarketTime::iso($lot->received_at),
                'remaining_units' => Qty::num(Qty::toUnits($lot->remaining_qty, $lot->unit_base_qty)),
            ])->all();
    }
}
