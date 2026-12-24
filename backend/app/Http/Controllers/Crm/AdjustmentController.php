<?php

namespace App\Http\Controllers\Crm;

use App\Enums\AdjustmentMode;
use App\Enums\ReceiptStatus;
use App\Http\Presenters\CrmPresent;
use App\Models\Lot;
use App\Models\StockAdjustment;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Crm\AdjustmentService;
use App\Services\Crm\CrmAccess;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\VietText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
                'mode' => $a->mode->value,
                'mode_label' => $a->mode->label(),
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

    /**
     * Số chênh tính theo quy cách nhập của lô: dương là tăng, âm là giảm.
     * mode: supplier (tính lại tiền nhà cung cấp, mặc định) hoặc stock (chỉ đổi tồn).
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lot_id' => ['required', 'integer'],
            'delta' => ['required', 'numeric', 'not_in:0', 'min:-1000000', 'max:1000000'],
            'note' => ['required', 'string', 'min:2', 'max:500'],
            'mode' => ['nullable', Rule::enum(AdjustmentMode::class)],
        ]);
        $mode = AdjustmentMode::from($data['mode'] ?? AdjustmentMode::Supplier->value);

        $this->adjustments->create($this->user($request), (int) $data['lot_id'], $data['delta'], trim($data['note']), $mode);

        return back()->with('success', $mode === AdjustmentMode::StockOnly
            ? 'Đã điều chỉnh tồn. Tiền nhà cung cấp và lợi nhuận thương lái giữ nguyên.'
            : 'Đã điều chỉnh tồn.');
    }

    /**
     * Các lô để điều chỉnh, kể cả lô của phiếu đã hoàn tất; lô còn hàng đứng trước. `payable_paid` cho biết khoản nhà
     * cung cấp đã trả, chỉ đổi được tồn. Giá chỉ trả khi người xem có quyền giá vốn.
     *
     * @return array<int, array<string, mixed>>
     */
    private function lotOptions(User $user, ?int $stallId): array
    {
        $lots = CrmAccess::scope(Lot::query(), $user)
            ->when($stallId !== null, fn ($b) => $b->where('stall_id', $stallId))
            ->with(['product', 'stall', 'receipt', 'supplier'])
            ->orderByRaw('CASE WHEN remaining_qty > 0 THEN 0 ELSE 1 END')
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit(500)
            ->get();
        $paid = SupplierPayment::query()->whereIn('receipt_id', $lots->pluck('receipt_id')->filter()->unique())
            ->get(['receipt_id', 'supplier_id'])
            ->mapWithKeys(fn (SupplierPayment $p): array => [$p->receipt_id.'-'.$p->supplier_id => true]);
        $seesCost = CrmAccess::seesCost($user);

        return $lots
            ->map(fn (Lot $lot): array => [
                'id' => $lot->id,
                'code' => $lot->code,
                'stall' => CrmPresent::stallRef($lot->stall),
                'product_name' => $lot->product->name,
                'packaging_label' => $lot->packaging_label,
                'unit_name' => $lot->unit_name,
                'receipt_code' => $lot->receipt?->code,
                'receipt_completed' => $lot->receipt?->status === ReceiptStatus::Completed,
                'supplier_name' => $lot->supplier?->name,
                'payable_paid' => $paid->has($lot->receipt_id.'-'.$lot->supplier_id),
                'received_at' => MarketTime::iso($lot->received_at),
                'remaining_units' => Qty::num(Qty::toUnits($lot->remaining_qty, $lot->unit_base_qty)),
                'net_received_units' => Qty::num(Qty::toUnits($lot->netReceivedQty(), $lot->unit_base_qty)),
            ] + ($seesCost ? ['cost_price' => $lot->cost_price, 'bao_price' => $lot->bao_price] : []))->all();
    }
}
