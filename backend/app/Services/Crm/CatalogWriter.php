<?php

namespace App\Services\Crm;

use App\Models\Product;
use App\Models\ProductPackaging;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Activity;
use App\Support\Qty;
use App\Support\VietText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Biểu mẫu và trợ lý dùng chung quy tắc danh mục. Bên gọi mở giao dịch khi ghi. */
final class CatalogWriter
{
    /** @param array<string,mixed> $data */
    public static function createProduct(User $actor, array $data): Product
    {
        $product = Product::create(['name' => $data['name'], 'base_unit' => $data['base_unit'], 'note' => $data['note']]);
        self::syncPackagings($product, $data['packagings']);
        Activity::log(null, $actor, 'product.created', $product, [], $product->name);

        return $product;
    }

    /** @param array<string,mixed> $data */
    public static function createSupplier(User $actor, array $data): Supplier
    {
        $supplier = Supplier::create(['code' => Supplier::nextCode()] + $data);
        Activity::log(null, $actor, 'supplier.created', $supplier, [], $supplier->code.', '.$supplier->name);

        return $supplier;
    }

    /**
     * @return array{name: string, base_unit: string, note: string|null, packagings: array<int, array{id: int|null, label: string, unit_name: string, base_qty: int}>}
     */
    public static function productInput(Request $request, ?Product $product = null): array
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
    public static function syncPackagings(Product $product, array $rows): void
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

    /** @return array{name: string, phone: string|null, address: string|null, note: string|null} */
    public static function supplierInput(Request $request, ?Supplier $supplier = null): array
    {
        /** @var array{name: string, phone?: string|null, address?: string|null, note?: string|null} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+().\s-]{8,30}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $name = trim((string) preg_replace('/\s+/u', ' ', $data['name']));
        $twin = Supplier::query()->where('search_name', VietText::fold($name))
            ->when($supplier !== null, fn ($b) => $b->whereKeyNot($supplier->id))->first();
        if ($twin !== null) {
            throw ValidationException::withMessages(['name' => 'Đã có nhà cung cấp '.$twin->name.' ('.$twin->code.').']);
        }

        return [
            'name' => $name,
            'phone' => VietText::phone($data['phone'] ?? null),
            'address' => $data['address'] ?? null,
            'note' => $data['note'] ?? null,
        ];
    }
}
