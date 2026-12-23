<?php

namespace App\Http\Controllers\Crm;

use App\Enums\ReceiptStatus;
use App\Enums\ShiftStatus;
use App\Exceptions\DomainException;
use App\Http\Presenters\CrmPresent;
use App\Http\Presenters\Present;
use App\Models\Lot;
use App\Models\Shift;
use App\Models\ShiftCount;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Activity;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\PayableService;
use App\Services\LotStats;
use App\Services\Notifier;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\VietText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * T06 Tồn kho: tồn theo vựa và sản phẩm, mở ra từng lô kèm ba giá; N01 chi tiết lô; thẻ Tồn đã chốt.
 * Giá vốn chỉ có trong dữ liệu khi người xem có quyền giá vốn.
 */
class StockController extends CrmController
{
    public function __construct(private readonly LotStats $lotStats) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $stallId = $this->stallFilter($request);
        $productId = $request->integer('product_id');
        $supplierId = $request->integer('supplier_id');
        $q = VietText::fold($request->string('q')->toString());
        $seesCost = CrmAccess::seesCost($user);
        $agingDays = (int) config('market.aging_days', 2);
        $agingBefore = MarketTime::today()->subDays($agingDays)->utc();

        $lots = CrmAccess::scope(Lot::query(), $user)
            ->when($stallId !== null, fn ($b) => $b->where('stall_id', $stallId))
            ->when($productId > 0, fn ($b) => $b->where('product_id', $productId))
            ->when($supplierId > 0, fn ($b) => $b->where('supplier_id', $supplierId))
            ->when($q !== '', fn ($b) => $b->whereHas('product', fn ($p) => $p->where('search_name', 'like', '%'.$q.'%')))
            ->when(! $request->boolean('include_empty'), fn ($b) => $b->where('remaining_qty', '>', 0))
            ->when($request->boolean('aging'), fn ($b) => $b->where('remaining_qty', '>', 0)->where('received_at', '<', $agingBefore))
            ->with(['product', 'stall', 'supplier', 'receipt'])
            ->orderBy('stall_id')
            ->orderBy('product_id')
            ->orderBy('received_at')
            ->orderBy('id')
            ->limit(2000)
            ->get();

        $stats = $this->lotStats->forLots($lots->modelKeys());

        $groups = $lots->groupBy(fn (Lot $lot): string => $lot->stall_id.':'.$lot->product_id)
            ->map(function (Collection $items) use ($stats, $seesCost): array {
                /** @var Lot $first */
                $first = $items->first();
                $rows = $items->map(fn (Lot $lot): array => CrmPresent::lot($lot, $seesCost, $stats[$lot->id]))->values();

                return [
                    'stall' => CrmPresent::stallRef($first->stall),
                    'product_id' => $first->product_id,
                    'product_name' => $first->product->name,
                    'base_unit' => $first->product->base_unit,
                    'lots_count' => $items->count(),
                    'aging_lots_count' => $rows->where('is_aging', true)->where('remaining_qty', '>', 0)->count(),
                    'remaining_qty' => Qty::num((int) $items->sum('remaining_qty')),
                    'lots' => $rows->all(),
                ];
            })->values();

        // Vựa có nhiều lô tồn lâu nhất, để ô chỉ số nói rõ cần xem vựa nào trước.
        $agingByStall = $groups->where('aging_lots_count', '>', 0)
            ->groupBy(fn (array $group): string => (string) ($group['stall']['name'] ?? ''))
            ->map(fn (Collection $items): int => (int) $items->sum('aging_lots_count'))
            ->sortDesc();

        // Tổng tồn quy đổi theo từng đơn vị gốc; giá trị tồn tính theo giá vốn của các lô đã có giá.
        $totals = $groups->groupBy('base_unit')
            ->map(fn (Collection $items, string $unit): array => ['unit' => $unit, 'qty' => round((float) $items->sum('remaining_qty'), 3)])
            ->sortByDesc('qty')->values();
        $rows = $groups->flatMap(fn (array $group): array => $group['lots'])->filter(fn (array $lot): bool => $lot['remaining_qty'] > 0);

        return Inertia::render('crm/stock/Index', [
            'groups' => $groups->all(),
            'summary' => [
                'lots_count' => $lots->count(),
                'stalls_count' => $lots->pluck('stall_id')->unique()->count(),
                'aging_lots_count' => (int) $groups->sum('aging_lots_count'),
                'aging_top' => $agingByStall->isEmpty() ? null : ['stall' => (string) $agingByStall->keys()->first(), 'count' => (int) $agingByStall->first()],
                'products_count' => $lots->pluck('product_id')->unique()->count(),
                'totals' => $totals->all(),
            ] + ($seesCost ? [
                'cost_value' => (int) round($rows->sum(fn (array $lot): float => (float) $lot['remaining_units'] * (int) ($lot['cost_price'] ?? 0))),
                'missing_cost_count' => $rows->whereNull('cost_price')->count(),
            ] : []),
            'aging_days' => $agingDays,
            'updated_at' => now()->toIso8601String(),
            'suppliers' => $this->supplierOptions($supplierId > 0 ? [$supplierId] : []),
            'lot' => $request->integer('lot') > 0 ? $this->lotDetail($user, $request->integer('lot')) : null,
            'products' => Inertia::optional(fn (): array => $this->productOptions()),
            'filters' => $this->filters($request, ['q', 'stall_id', 'product_id', 'supplier_id'])
                + ['aging' => $request->boolean('aging'), 'include_empty' => $request->boolean('include_empty')],
        ]);
    }

    /** Thẻ Tồn đã chốt: số trên sổ, số chốt và hao hụt từng lô của các ca đã chốt trong một ngày. */
    public function closed(Request $request): Response
    {
        $user = $this->user($request);
        $stallId = $this->stallFilter($request);

        $closed = fn () => CrmAccess::scope(Shift::query(), $user)
            ->when($stallId !== null, fn ($b) => $b->where('stall_id', $stallId))
            ->where('status', ShiftStatus::Closed);

        // Không chọn ngày thì lấy ngày của ca chốt gần nhất.
        $date = $this->day($request, 'date')?->toDateString();
        if ($date === null) {
            $latest = $closed()->max('work_date');
            $date = $latest === null ? null : substr((string) $latest, 0, 10);
        }

        $shifts = $date === null
            ? collect()
            : $closed()->whereDate('work_date', $date)->with(['stall', 'closer', 'counts.lot.product'])->orderBy('stall_id')->orderBy('id')->get();

        return Inertia::render('crm/stock/Closed', [
            'date' => $date,
            'shifts' => $shifts->map(fn (Shift $shift): array => [
                'shift' => Present::shift($shift) + ['short_label' => $shift->shortLabel(), 'stall' => CrmPresent::stallRef($shift->stall)],
                'lines' => $shift->counts->map(fn (ShiftCount $count): array => self::count($count))->all(),
            ])->all(),
            'two_shifts' => $this->usesTwoShifts($request),
            'filters' => $this->filters($request, ['stall_id', 'date']),
        ]);
    }

    /** Đổi giá bán mặc định của một lô thay vựa. Vựa nhận thông báo, giá mới áp dụng cho các đơn tạo sau. */
    public function updateDefaultPrice(Request $request, Lot $lot): RedirectResponse
    {
        $user = $this->user($request);
        CrmAccess::assertStall($user, $lot->stall_id);

        $data = $request->validate([
            'default_sale_price' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ]);
        $price = (int) $data['default_sale_price'];

        $changed = DB::transaction(function () use ($lot, $price, $user): bool {
            $model = Lot::query()->whereKey($lot->id)->lockForUpdate()->with(['product', 'receipt'])->firstOrFail();

            if ($model->remaining_qty <= 0) {
                throw DomainException::conflict('Lô đã hết hàng nên không đổi giá bán mặc định nữa.', 'LOT_EMPTY');
            }
            if ($model->default_sale_price === $price) {
                return false;
            }

            $before = $model->default_sale_price;
            $model->default_sale_price = $price;
            $model->save();

            $name = $model->product->name;
            Activity::log($model->stall_id, $user, 'lot.default_price_changed', $model, ['before' => $before, 'after' => $price],
                ($model->code ?? 'Lô '.$model->id).', '.$name, self::money($before), self::money($price));
            Notifier::stall($model->stall_id, 'lot.default_price_changed', 'Thương lái đổi giá bán mặc định',
                sprintf('%s%s: %s thành %s. Giá mới áp dụng cho các đơn tạo sau.', $model->productLabel(),
                    $model->receipt === null ? '' : ', '.$model->receipt->code, self::money($before), self::money($price)),
                ['lot_id' => $model->id, 'receipt_id' => $model->receipt_id]);

            return true;
        });

        return back()->with('success', $changed ? 'Đã đổi giá bán mặc định và báo cho vựa.' : 'Giá bán mặc định không đổi.');
    }

    /**
     * N01 Chi tiết lô: số liệu, ba giá và lịch sử biến động.
     *
     * @return array<string, mixed>
     */
    private function lotDetail(User $user, int $id): array
    {
        $lot = Lot::query()->with(['product', 'stall', 'supplier', 'receipt'])->findOrFail($id);
        CrmAccess::assertStall($user, $lot->stall_id);

        $movements = StockMovement::query()->where('lot_id', $lot->id)->orderByDesc('id')->limit(300)->get();
        $users = User::query()->whereIn('id', $movements->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        $locked = $lot->receipt?->status === ReceiptStatus::Completed
            || ($lot->receipt_id !== null && PayableService::isPaid($lot->receipt_id, $lot->supplier_id));

        return [
            ...CrmPresent::lot($lot, CrmAccess::seesCost($user), $this->lotStats->forLots([$lot->id])[$lot->id]),
            'movements' => $movements->map(fn (StockMovement $m): array => [
                'id' => $m->id,
                'type' => $m->type->value,
                'type_label' => $m->type->label(),
                'qty' => Qty::num($m->qty),
                'balance_after' => Qty::num($m->balance_after),
                'note' => $m->note,
                'user' => $m->user_id === null ? null : ($users[$m->user_id] ?? null),
                'created_at' => MarketTime::iso($m->created_at),
            ])->all(),
            'can' => [
                'change_default_price' => CrmAccess::canAct($user, 'stock') && $lot->remaining_qty > 0,
                // Phiếu đã hoàn tất hoặc khoản nhà cung cấp đã trả thì tồn của lô bị khóa.
                'adjust' => CrmAccess::canAct($user, 'adjustments') && ! $locked,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function count(ShiftCount $count): array
    {
        return [
            'lot_id' => $count->lot_id,
            'lot_code' => $count->lot?->code,
            'product_name' => $count->lot?->product?->name,
            'base_unit' => $count->lot?->product?->base_unit,
            'packaging_label' => $count->lot?->packaging_label,
            'received_at' => $count->lot === null ? null : MarketTime::iso($count->lot->received_at),
            'book_qty' => Qty::num($count->book_qty),
            'counted_qty' => Qty::num($count->counted_qty),
            'shrink_qty' => Qty::num($count->shrink_qty),
            'note' => $count->note,
        ];
    }

    private static function money(?int $value): string
    {
        return $value === null ? 'chưa có' : number_format($value, 0, ',', '.').'đ';
    }
}
