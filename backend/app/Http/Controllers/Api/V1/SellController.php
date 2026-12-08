<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainException;
use App\Http\Presenters\Present;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ProductPackaging;
use App\Support\Qty;
use App\Support\VietText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Màn Bán hàng: chỉ hiện sản phẩm còn hàng tại sạp, bấm một sản phẩm để chọn lô.
 */
class SellController extends ApiController
{
    public function products(Request $request): JsonResponse
    {
        $stall = $this->stall($request);
        $q = VietText::fold($request->string('q')->toString());

        $lots = Lot::query()
            ->where('stall_id', $stall->id)
            ->where('remaining_qty', '>', 0)
            ->whereHas('product', function ($query) use ($q) {
                $query->where('is_active', true)
                    ->when($q !== '', fn ($p) => $p->where('search_name', 'like', '%'.$q.'%'));
            })
            ->with('product')
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        $products = $lots->groupBy('product_id')
            ->map(fn (Collection $group): array => self::productSummary($group))
            ->sortBy('id')
            ->values();

        return response()->json(['data' => $products->all()]);
    }

    public function product(Request $request, int $product): JsonResponse
    {
        $stall = $this->stall($request);
        $model = Product::query()->with('packagings')->find($product);

        if ($model === null) {
            throw new DomainException('Không tìm thấy sản phẩm này.', 'PRODUCT_NOT_FOUND', 404);
        }

        $lots = Lot::query()
            ->where('stall_id', $stall->id)
            ->where('product_id', $model->id)
            ->where('remaining_qty', '>', 0)
            ->with(['product', 'receipt'])
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        $packagings = $model->packagings->where('is_active', true)->values();

        return response()->json([
            'product' => ['id' => $model->id, 'name' => $model->name, 'base_unit' => $model->base_unit],
            'packagings' => $packagings->map(fn (ProductPackaging $p): array => [
                'id' => $p->id,
                'label' => $p->label,
                'unit_name' => $p->unit_name,
                'base_qty' => Qty::num($p->base_qty),
            ])->all(),
            // Lô xếp cũ trước: lô đầu tiên là lô nên bán trước.
            'lots' => $lots->values()->map(fn (Lot $lot, int $index): array => [
                ...Present::lot($lot),
                'is_oldest' => $index === 0 && $lots->count() > 1,
                'sale_options' => self::saleOptions($lot, $packagings),
            ])->all(),
        ]);
    }

    /**
     * @param  Collection<int, Lot>  $lots  Các lô còn hàng của một sản phẩm, cũ trước.
     * @return array<string, mixed>
     */
    public static function productSummary(Collection $lots): array
    {
        /** @var Lot $first */
        $first = $lots->first();
        $remaining = (int) $lots->sum('remaining_qty');
        $sameUnit = $lots->every(fn (Lot $l): bool => $l->unit_name === $first->unit_name && $l->unit_base_qty === $first->unit_base_qty);

        return [
            'id' => $first->product_id,
            'name' => $first->product->name,
            'base_unit' => $first->product->base_unit,
            'lots_count' => $lots->count(),
            'remaining_qty' => Qty::num($remaining),
            // Khi các lô cùng quy cách thì hiện số theo quy cách, ví dụ 13 thùng.
            'remaining_units' => $sameUnit ? Qty::num(Qty::toUnits($remaining, $first->unit_base_qty)) : null,
            'unit_name' => $sameUnit ? $first->unit_name : $first->product->base_unit,
            'default_sale_price' => $first->default_sale_price,
            'price_unit_name' => $first->unit_name,
        ];
    }

    /**
     * Giá gợi ý và số lượng tối đa của lô theo từng quy cách bán.
     *
     * @param  Collection<int, ProductPackaging>  $packagings
     * @return array<int, array<string, mixed>>
     */
    private static function saleOptions(Lot $lot, Collection $packagings): array
    {
        $options = $packagings->map(fn (ProductPackaging $p): array => [
            'packaging_id' => $p->id,
            'label' => $p->label,
            'unit_name' => $p->unit_name,
            'base_qty' => Qty::num($p->base_qty),
            'suggested_price' => $lot->default_sale_price === null || $lot->unit_base_qty <= 0
                ? null
                : (int) round($lot->default_sale_price * $p->base_qty / $lot->unit_base_qty),
            'max_quantity' => Qty::num(Qty::toUnits($lot->remaining_qty, $p->base_qty)),
            'is_lot_packaging' => $p->id === $lot->packaging_id,
        ]);

        if ($options->where('is_lot_packaging', true)->isEmpty()) {
            $options->prepend([
                'packaging_id' => $lot->packaging_id,
                'label' => $lot->packaging_label,
                'unit_name' => $lot->unit_name,
                'base_qty' => Qty::num($lot->unit_base_qty),
                'suggested_price' => $lot->default_sale_price,
                'max_quantity' => Qty::num(Qty::toUnits($lot->remaining_qty, $lot->unit_base_qty)),
                'is_lot_packaging' => true,
            ]);
        }

        return $options->values()->all();
    }
}
