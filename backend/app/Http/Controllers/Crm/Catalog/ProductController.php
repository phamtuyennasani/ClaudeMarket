<?php

namespace App\Http\Controllers\Crm\Catalog;

use App\Exceptions\DomainException;
use App\Http\Controllers\Crm\CrmController;
use App\Models\Product;
use App\Models\ProductPackaging;
use App\Services\Activity;
use App\Services\Crm\CatalogWriter;
use App\Services\ProductImage;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\VietText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * T21 Sản phẩm và N03 sửa sản phẩm kèm quy cách. Danh mục dùng chung cho mọi vựa.
 * Sản phẩm đã có giao dịch thì chỉ ngừng, không xóa; quy cách đã dùng cũng chỉ ngừng.
 */
class ProductController extends CrmController
{
    public function index(Request $request): Response
    {
        $q = VietText::fold($request->string('q')->toString());
        $status = $request->string('status')->toString();

        $products = Product::query()
            ->when($q !== '', fn ($b) => $b->where('search_name', 'like', '%'.$q.'%'))
            ->when($status === 'active', fn ($b) => $b->where('is_active', true))
            ->when($status === 'stopped', fn ($b) => $b->where('is_active', false))
            ->with('packagings')
            ->orderBy('name')
            ->get();

        $used = self::usedProductIds($products->modelKeys());
        $lots = DB::table('lots')->whereIn('product_id', $products->modelKeys())->where('remaining_qty', '>', 0)
            ->groupBy('product_id')->selectRaw('product_id, COUNT(*) as c, COUNT(DISTINCT stall_id) as s')->get()->keyBy('product_id');

        return Inertia::render('crm/catalog/Products', [
            'products' => $products->map(fn (Product $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'base_unit' => $p->base_unit,
                'note' => $p->note,
                'image_url' => ProductImage::url($p, 'crm.product-images.show'),
                'image' => ProductImage::meta($p),
                'is_active' => $p->is_active,
                'in_use' => isset($used[$p->id]),
                'lots_count' => (int) ($lots->get($p->id)->c ?? 0),
                // Số vựa đang giữ các lô còn hàng, hiện trong hộp X09 Ngừng sản phẩm.
                'lots_stalls_count' => (int) ($lots->get($p->id)->s ?? 0),
                'updated_at' => MarketTime::iso($p->updated_at),
                'packagings' => $p->packagings->map(fn (ProductPackaging $k): array => [
                    'id' => $k->id,
                    'label' => $k->label,
                    'unit_name' => $k->unit_name,
                    'base_qty' => Qty::num($k->base_qty),
                    'is_active' => $k->is_active,
                ])->all(),
            ])->all(),
            'filters' => $this->filters($request, ['q', 'status']),
            'image_max_mb' => intdiv((int) config('market.media.product_image_max_kb'), 1024),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = CatalogWriter::productInput($request);
        $image = $this->preparedImage($request);

        $product = $this->withImage(function (callable $wrote) use ($data, $request, $image): Product {
            $product = CatalogWriter::createProduct($this->user($request), $data);
            if ($image !== null) {
                ProductImage::put($product, $image);
                $wrote($product);
            }

            return $product;
        });

        return back()->with('success', 'Đã thêm sản phẩm '.$product->name.'.');
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = CatalogWriter::productInput($request, $product);
        $image = $this->preparedImage($request);
        $removeImage = $image === null && $request->boolean('remove_image');

        $old = $this->withImage(function (callable $wrote) use ($data, $product, $request, $image, $removeImage): ?array {
            $before = $product->name;
            $product->fill(['name' => $data['name'], 'base_unit' => $data['base_unit'], 'note' => $data['note']])->save();
            CatalogWriter::syncPackagings($product, $data['packagings']);
            $old = null;
            if ($image !== null) {
                $old = ProductImage::put($product, $image);
                $wrote($product);
            } elseif ($removeImage) {
                $old = ProductImage::clear($product);
            }
            Activity::log(null, $this->user($request), 'product.updated', $product, [], $product->name, $before, $product->name);

            return $old;
        });

        // Ảnh cũ chỉ xóa khi đã lưu xong ảnh mới.
        if ($old !== null) {
            ProductImage::delete($old);
        }

        return back()->with('success', 'Đã lưu sản phẩm '.$product->name.'.');
    }

    /** Ngừng sản phẩm: không chọn được trên phiếu mới, lô đang còn hàng vẫn bán bình thường. */
    public function stop(Request $request, Product $product): RedirectResponse
    {
        return $this->setActive($request, $product, false);
    }

    public function reopen(Request $request, Product $product): RedirectResponse
    {
        return $this->setActive($request, $product, true);
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        if (self::usedProductIds([$product->id]) !== []) {
            throw DomainException::conflict('Sản phẩm đã có giao dịch nên chỉ ngừng được, không xóa.', 'PRODUCT_IN_USE');
        }

        $name = $product->name;
        $image = ['disk' => $product->image_disk, 'path' => $product->image_path];
        DB::transaction(function () use ($product, $request, $name): void {
            Activity::log(null, $this->user($request), 'product.deleted', $product, [], $name);
            $product->delete();
        });
        ProductImage::delete($image);

        return back()->with('success', 'Đã xóa sản phẩm '.$name.'.');
    }

    /** Ảnh sản phẩm cho trang CRM. Ai vào được CRM cũng xem được, như danh mục dùng chung. */
    public function image(Product $product): StreamedResponse
    {
        return ProductImage::response($product);
    }

    /**
     * Ảnh tải lên kèm biểu mẫu, đã thu nhỏ; `null` khi không chọn ảnh mới.
     *
     * @return array{bytes: string, ext: string, name: string, width: int|null, height: int|null}|null
     */
    private function preparedImage(Request $request): ?array
    {
        $maxKb = (int) config('market.media.product_image_max_kb');
        $request->validate([
            'image' => ['nullable', 'file', 'mimetypes:'.ProductImage::MIMES, 'max:'.$maxKb],
            'remove_image' => ['nullable', 'boolean'],
        ], ['image.max' => 'Ảnh sản phẩm tối đa '.intdiv($maxKb, 1024).' MB.'], ['image' => 'ảnh sản phẩm']);

        $file = $request->file('image');

        return $file === null ? null : ProductImage::prepare($file);
    }

    /**
     * Chạy giao dịch có ghi ảnh: giao dịch lỗi thì xóa tệp ảnh vừa ghi để không bỏ lại tệp mồ côi.
     *
     * @template T
     *
     * @param  callable(callable(Product): void): T  $work  Nhận hàm báo "đã ghi ảnh cho sản phẩm này".
     * @return T
     */
    private function withImage(callable $work): mixed
    {
        $written = null;
        $wrote = function (Product $product) use (&$written): void {
            $written = ['disk' => $product->image_disk, 'path' => $product->image_path];
        };

        try {
            return DB::transaction(fn () => $work($wrote));
        } catch (Throwable $e) {
            if ($written !== null) {
                ProductImage::delete($written);
            }

            throw $e;
        }
    }

    private function setActive(Request $request, Product $product, bool $active): RedirectResponse
    {
        if ($product->is_active !== $active) {
            $product->forceFill(['is_active' => $active])->save();
            Activity::log(null, $this->user($request), $active ? 'product.reopened' : 'product.stopped', $product, [], $product->name,
                $active ? 'Đã ngừng' : 'Đang dùng', $active ? 'Đang dùng' : 'Đã ngừng');
        }

        return back()->with('success', ($active ? 'Đã mở lại sản phẩm ' : 'Đã ngừng sản phẩm ').$product->name.'.');
    }

    /**
     * Sản phẩm đã có trên phiếu nhập, lô hàng hoặc đơn bán.
     *
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private static function usedProductIds(array $ids): array
    {
        $used = [];
        foreach (['receipt_lines', 'lots', 'sale_lines'] as $table) {
            $used += DB::table($table)->whereIn('product_id', $ids)->distinct()->pluck('product_id')->flip()->all();
        }

        return $used;
    }
}
