<?php

namespace App\Http\Controllers\Crm\Catalog;

use App\Exceptions\DomainException;
use App\Http\Controllers\Crm\CrmController;
use App\Models\Product;
use App\Models\ProductPackaging;
use App\Services\Activity;
use App\Services\ProductImage;
use App\Support\MarketTime;
use App\Support\Qty;
use App\Support\VietText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * T21 Sản phẩm và N03 sửa sản phẩm kèm quy cách. Danh mục dùng chung cho mọi sạp.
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
                // Số sạp đang giữ các lô còn hàng, hiện trong hộp X09 Ngừng sản phẩm.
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
        $data = $this->validated($request);
        $image = $this->preparedImage($request);

        $product = $this->withImage(function (callable $wrote) use ($data, $request, $image): Product {
            $product = Product::create(['name' => $data['name'], 'base_unit' => $data['base_unit'], 'note' => $data['note']]);
            $this->syncPackagings($product, $data['packagings']);
            if ($image !== null) {
                ProductImage::put($product, $image);
                $wrote($product);
            }
            Activity::log(null, $this->user($request), 'product.created', $product, [], $product->name);

            return $product;
        });

        return back()->with('success', 'Đã thêm sản phẩm '.$product->name.'.');
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request, $product);
        $image = $this->preparedImage($request);
        $removeImage = $image === null && $request->boolean('remove_image');

        $old = $this->withImage(function (callable $wrote) use ($data, $product, $request, $image, $removeImage): ?array {
            $before = $product->name;
            $product->fill(['name' => $data['name'], 'base_unit' => $data['base_unit'], 'note' => $data['note']])->save();
            $this->syncPackagings($product, $data['packagings']);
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
     * @return array{name: string, base_unit: string, note: string|null, packagings: array<int, array{id: int|null, label: string, unit_name: string, base_qty: int}>}
     */
    private function validated(Request $request, ?Product $product = null): array
    {
        /** @var array{name: string, base_unit: string, note?: string|null, packagings: array<int, array{id?: int|null, label: string, unit_name: string, base_qty: int|float|string}>} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'base_unit' => ['required', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:500'],
            'packagings' => ['required', 'array', 'min:1', 'max:30'],
            'packagings.*.id' => ['nullable', 'integer'],
            'packagings.*.label' => ['required', 'string', 'max:60'],
            'packagings.*.unit_name' => ['required', 'string', 'max:20'],
            'packagings.*.base_qty' => ['required', 'numeric', 'gt:0', 'max:100000'],
        ], [], [
            'packagings.*.label' => 'tên quy cách',
            'packagings.*.unit_name' => 'đơn vị bán',
            'packagings.*.base_qty' => 'hệ số',
        ]);

        $name = trim((string) preg_replace('/\s+/u', ' ', $data['name']));

        // So tên sau khi bỏ dấu và viết thường để "Cà Tím" và "cà tím" không thành hai sản phẩm.
        $twin = Product::query()->where('search_name', VietText::fold($name))
            ->when($product !== null, fn ($b) => $b->whereKeyNot($product->id))->first();
        if ($twin !== null) {
            throw ValidationException::withMessages(['name' => 'Đã có sản phẩm '.$twin->name.'.']);
        }

        $errors = [];
        $labels = [];
        $rows = [];
        foreach (array_values($data['packagings']) as $i => $row) {
            $label = trim($row['label']);
            $key = VietText::fold($label);
            if (isset($labels[$key])) {
                $errors["packagings.$i.label"] = 'Quy cách '.$label.' bị trùng.';
            }
            $labels[$key] = true;
            $rows[] = [
                'id' => isset($row['id']) ? (int) $row['id'] : null,
                'label' => $label,
                'unit_name' => trim($row['unit_name']),
                'base_qty' => Qty::milli($row['base_qty']),
            ];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['name' => $name, 'base_unit' => trim($data['base_unit']), 'note' => $data['note'] ?? null, 'packagings' => $rows];
    }

    /**
     * Ghi danh sách quy cách theo thứ tự trên biểu mẫu. Quy cách bị bỏ khỏi danh sách:
     * chưa dùng thì xóa, đã có chứng từ dùng thì chỉ ngừng để chứng từ cũ còn tra được.
     *
     * @param  array<int, array{id: int|null, label: string, unit_name: string, base_qty: int}>  $rows
     */
    private function syncPackagings(Product $product, array $rows): void
    {
        $existing = $product->packagings()->get()->keyBy('id');
        $kept = [];

        foreach ($rows as $i => $row) {
            $attrs = ['label' => $row['label'], 'unit_name' => $row['unit_name'], 'base_qty' => $row['base_qty'], 'sort_order' => $i, 'is_active' => true];
            /** @var ProductPackaging|null $model */
            $model = $row['id'] === null ? null : $existing->get($row['id']);

            if ($model === null) {
                $model = ProductPackaging::create(['product_id' => $product->id] + $attrs);
            } else {
                $model->fill($attrs)->save();
            }
            $kept[] = $model->id;
        }

        $dropped = $existing->except($kept);
        if ($dropped->isEmpty()) {
            return;
        }

        $used = [];
        foreach (['receipt_lines', 'lots', 'sale_lines'] as $table) {
            $used += DB::table($table)->whereIn('packaging_id', $dropped->modelKeys())->distinct()->pluck('packaging_id')->flip()->all();
        }

        foreach ($dropped as $packaging) {
            isset($used[$packaging->id]) ? $packaging->forceFill(['is_active' => false])->save() : $packaging->delete();
        }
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
