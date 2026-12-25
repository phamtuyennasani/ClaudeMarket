<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainException;
use App\Http\Presenters\Present;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ProductPackaging;
use App\Services\ProductImage;
use App\Services\SaleService;
use App\Support\Qty;
use App\Support\VietText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Màn Bán hàng: chỉ hiện sản phẩm còn hàng tại vựa, bấm một sản phẩm để chọn lô.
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
            ->with(['product', 'supplier', 'packagings'])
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
            ->with(['product', 'receipt', 'supplier', 'packagings'])
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();

        $packagings = $model->packagings->where('is_active', true)->values();

        return response()->json([
            'product' => [
                'id' => $model->id,
                'name' => $model->name,
                'base_unit' => $model->base_unit,
                'image_url' => ProductImage::url($model, 'api.v1.products.image'),
            ],
            'packagings' => $packagings->map(fn (ProductPackaging $p): array => [
                'id' => $p->id,
                'label' => $p->label,
                'unit_name' => $p->unit_name,
                'base_qty' => Qty::num($p->base_qty),
            ])->all(),
            'lots' => self::lotEntries($lots, $packagings),
        ]);
    }

    /**
     * Các lô còn hàng của một sản phẩm như hộp Chọn lô cần: thông tin lô, lô nên bán trước
     * và các cách bán. Dùng cho `GET /sell/products/{id}` và bản chụp `GET /offline/snapshot`.
     *
     * @param  Collection<int, Lot>  $lots  Lô xếp cũ trước: lô đầu tiên là lô nên bán trước.
     * @param  Collection<int, ProductPackaging>  $packagings  Quy cách đang dùng của sản phẩm.
     * @return array<int, array<string, mixed>>
     */
    public static function lotEntries(Collection $lots, Collection $packagings): array
    {
        return $lots->values()->map(fn (Lot $lot, int $index): array => [
            ...Present::lot($lot),
            'is_oldest' => $index === 0 && $lots->count() > 1,
            'sale_options' => self::saleOptions($lot, $packagings),
        ])->all();
    }

    /** Ảnh sản phẩm cho app. Danh mục dùng chung nên nhân viên vựa nào cũng xem được. */
    public function productImage(int $product): StreamedResponse
    {
        $model = Product::query()->find($product);

        if ($model === null) {
            throw new DomainException('Không tìm thấy sản phẩm này.', 'PRODUCT_NOT_FOUND', 404);
        }

        return ProductImage::response($model);
    }

    /**
     * @param  Collection<int, Lot>  $lots  Các lô còn hàng của một sản phẩm, cũ trước; nạp sẵn `product` và `supplier`.
     * @return array<string, mixed>
     */
    public static function productSummary(Collection $lots): array
    {
        /** @var Lot $first */
        $first = $lots->first();
        $remaining = (int) $lots->sum('remaining_qty');
        // Lô đã phân lại hàng thì tính theo quy cách đang bày bán, không theo quy cách nhập.
        $unit = $first->saleUnit();
        $sameUnit = $lots->every(fn (Lot $l): bool => array_diff_key($l->saleUnit(), ['price' => 0]) === array_diff_key($unit, ['price' => 0]));

        return [
            'id' => $first->product_id,
            'name' => $first->product->name,
            'base_unit' => $first->product->base_unit,
            // Ảnh do thương lái tải lên ở CRM; tải kèm token như các lệnh API khác.
            'image_url' => ProductImage::url($first->product, 'api.v1.products.image'),
            // Nhà cung cấp của các lô còn hàng, lô cũ trước, không lặp.
            'supplier_names' => $lots->map(fn (Lot $l): ?string => $l->supplier?->name)->filter()->unique()->values()->all(),
            'lots_count' => $lots->count(),
            'remaining_qty' => Qty::num($remaining),
            // Khi các lô cùng quy cách thì hiện số theo quy cách, ví dụ 13 thùng. Các lô khác quy cách
            // thì `unit_name` là đơn vị gốc nên số cũng theo đơn vị gốc (app vựa bản cũ cần số này, gửi null là lỗi).
            'remaining_units' => Qty::num($sameUnit ? Qty::toUnits($remaining, $unit['unit_base_qty']) : $remaining),
            'unit_name' => $sameUnit ? $unit['unit_name'] : $first->product->base_unit,
            'default_sale_price' => $unit['price'],
            'price_unit_name' => $unit['unit_name'],
        ];
    }

    /**
     * Các cách bán của một lô: theo quy cách nhập của lô (hệ số của lô), theo quy cách khác
     * của sản phẩm (hệ số mặc định, vựa sửa được trên dòng bán) và theo đơn vị gốc.
     * Đơn vị gốc luôn có, kể cả khi thương lái không khai quy cách hệ số 1.
     * Lô đã phân lại hàng có thêm quy cách riêng của nó kèm giá riêng; phân hết thì quy cách đó đứng đầu và là
     * cách bán chọn sẵn (`is_default`).
     *
     * @param  Collection<int, ProductPackaging>  $packagings  Quy cách đang dùng của sản phẩm.
     * @return array<int, array<string, mixed>>
     */
    private static function saleOptions(Lot $lot, Collection $packagings): array
    {
        $default = $lot->salePackaging()?->id;
        $option = function (?int $id, string $label, string $unit, int $factor, bool $isLot, ?int $price = null) use ($lot, $default): array {
            $isBase = $factor === Qty::SCALE;

            return [
                'packaging_id' => $id,
                'label' => $label,
                'unit_name' => $unit,
                'base_qty' => Qty::num($factor),
                'suggested_price' => $price ?? ($lot->default_sale_price === null || $lot->unit_base_qty <= 0
                    ? null
                    : (int) round($lot->default_sale_price * $factor / $lot->unit_base_qty)),
                'max_quantity' => Qty::num(Qty::toUnits($lot->remaining_qty, $factor)),
                'is_lot_packaging' => $isLot,
                'is_default' => $default === null ? $isLot : $id === $default,
                'is_base_unit' => $isBase,
                'factor_editable' => ! $isLot && ! $isBase,
            ];
        };

        // Quy cách nhập của lô dùng hệ số của lần nhập, không dùng hệ số mặc định của sản phẩm.
        $ofLot = $option($lot->packaging_id, $lot->packaging_label, $lot->unit_name, $lot->unit_base_qty, true);

        // Quy cách riêng thay cho quy cách chung cùng tên, cùng hệ số của sản phẩm (và cho đơn vị gốc nếu hệ số là 1).
        $own = $lot->packagings->toBase();
        $options = $packagings
            ->reject(fn (ProductPackaging $p): bool => $p->id !== $lot->packaging_id && $own->contains(
                fn (ProductPackaging $o): bool => $o->base_qty === $p->base_qty
                    && ($p->base_qty === Qty::SCALE || mb_strtolower($o->unit_name) === mb_strtolower($p->unit_name)),
            ))
            ->map(fn (ProductPackaging $p): array => $p->id === $lot->packaging_id
                ? $ofLot
                : $option($p->id, $p->label, $p->unit_name, $p->base_qty, false))
            ->values();

        if ($options->where('is_lot_packaging', true)->isEmpty()) {
            $options->prepend($ofLot);
        }

        [$first, $rest] = $own->map(fn (ProductPackaging $p): array => $option($p->id, $p->label, $p->unit_name, $p->base_qty, false, $p->sale_price))
            ->partition('is_default', true);
        $options = $first->concat($options)->concat($rest)->values();

        if ($options->where('is_base_unit', true)->isEmpty()) {
            $base = SaleService::baseUnitOf($lot, $packagings);
            $options->push($option($base['packaging_id'], $base['label'], $base['unit_name'], Qty::SCALE, false));
        }

        return $options->values()->all();
    }
}
