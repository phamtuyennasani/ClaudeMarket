<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductPackaging;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Hai mươi sản phẩm mẫu thêm cho danh mục, cùng bộ ảnh thật ở trang "Ảnh sản phẩm" của Figma.
 * Seeder này chỉ tạo tên và quy cách; hàng về Sạp A1 qua {@see DemoMoreReceiptsSeeder}.
 *
 * {@see MarketDemoSeeder} gọi seeder này ngay sau chín sản phẩm gốc. Máy đã có dữ liệu thì chạy riêng,
 * rồi gắn ảnh và nhập hàng:
 *
 *     php artisan db:seed --class=DemoMoreProductsSeeder
 *     php artisan db:seed --class=DemoProductImagesSeeder
 *     php artisan db:seed --class=DemoMoreReceiptsSeeder
 *
 * Chạy lại không tạo trùng: sản phẩm đã có cùng tên thì để nguyên.
 */
class DemoMoreProductsSeeder extends Seeder
{
    /**
     * Tên sản phẩm => [đơn vị gốc, [nhãn quy cách => [đơn vị, số đơn vị gốc]]].
     *
     * @var array<string, array{0: string, 1: array<string, array{0: string, 1: int}>}>
     */
    public const PRODUCTS = [
        'Dưa leo' => ['kg', ['Bao 20 kg' => ['bao', 20], 'Ký' => ['kg', 1]]],
        'Bí xanh' => ['kg', ['Bao 25 kg' => ['bao', 25], 'Ký' => ['kg', 1]]],
        'Mướp' => ['kg', ['Bịch 10 kg' => ['bịch', 10], 'Ký' => ['kg', 1]]],
        'Đậu cô ve' => ['kg', ['Bịch 5 kg' => ['bịch', 5], 'Ký' => ['kg', 1]]],
        'Đậu bắp' => ['kg', ['Bịch 5 kg' => ['bịch', 5], 'Ký' => ['kg', 1]]],
        'Ớt' => ['kg', ['Bịch 5 kg' => ['bịch', 5], 'Ký' => ['kg', 1]]],
        'Hành tây' => ['kg', ['Bao 25 kg' => ['bao', 25], 'Ký' => ['kg', 1]]],
        'Tỏi' => ['kg', ['Bao 10 kg' => ['bao', 10], 'Ký' => ['kg', 1]]],
        'Gừng' => ['kg', ['Bao 10 kg' => ['bao', 10], 'Ký' => ['kg', 1]]],
        'Khoai tây' => ['kg', ['Bao 25 kg' => ['bao', 25], 'Ký' => ['kg', 1]]],
        'Khoai lang' => ['kg', ['Bao 25 kg' => ['bao', 25], 'Ký' => ['kg', 1]]],
        'Củ cải trắng' => ['kg', ['Bao 20 kg' => ['bao', 20], 'Ký' => ['kg', 1]]],
        'Su hào' => ['kg', ['Bao 20 kg' => ['bao', 20], 'Ký' => ['kg', 1]]],
        'Cải thìa' => ['kg', ['Bịch 10 kg' => ['bịch', 10], 'Ký' => ['kg', 1]]],
        'Rau muống' => ['bó', ['Bó' => ['bó', 1]]],
        'Cải ngọt' => ['kg', ['Bịch 10 kg' => ['bịch', 10], 'Ký' => ['kg', 1]]],
        'Bông cải xanh' => ['kg', ['Thùng 10 kg' => ['thùng', 10], 'Ký' => ['kg', 1]]],
        'Súp lơ trắng' => ['kg', ['Thùng 10 kg' => ['thùng', 10], 'Ký' => ['kg', 1]]],
        'Chanh' => ['kg', ['Bao 20 kg' => ['bao', 20], 'Ký' => ['kg', 1]]],
        'Ngò rí' => ['kg', ['Ký' => ['kg', 1]]],
    ];

    public function run(): void
    {
        $added = [];

        foreach (self::PRODUCTS as $name => [$baseUnit, $packagings]) {
            if (Product::query()->where('name', $name)->exists()) {
                continue;
            }

            DB::transaction(function () use ($name, $baseUnit, $packagings): void {
                $product = Product::create(['name' => $name, 'base_unit' => $baseUnit]);
                $order = 0;

                foreach ($packagings as $label => [$unit, $base]) {
                    ProductPackaging::create([
                        'product_id' => $product->id,
                        'label' => $label,
                        'unit_name' => $unit,
                        'base_qty' => $base * 1000,
                        'sort_order' => $order++,
                    ]);
                }
            });
            $added[] = $name;
        }

        $this->command?->info($added === []
            ? 'Các sản phẩm mẫu thêm đã có sẵn, không tạo gì mới.'
            : 'Đã thêm '.count($added).' sản phẩm mẫu: '.implode(', ', $added).'.');
    }
}
