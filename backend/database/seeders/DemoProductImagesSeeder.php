<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Services\ProductImage;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * Ảnh mẫu của các sản phẩm trong dữ liệu mẫu, lấy từ trang "Ảnh sản phẩm" của Figma.
 * Ảnh đi qua đúng đường tải lên ở CRM (thu nhỏ, lưu WebP vào ổ riêng tư), nên CRM và app sạp hiện như ảnh thật.
 *
 * {@see MarketDemoSeeder} gọi seeder này sau khi tạo danh mục. Máy đã có dữ liệu thì chạy riêng để gắn
 * hoặc thay ảnh cho các sản phẩm cùng tên:
 *
 *     php artisan db:seed --class=DemoProductImagesSeeder
 */
class DemoProductImagesSeeder extends Seeder
{
    /** Tên sản phẩm và tệp ảnh trong `database/seeders/images/products`. */
    public const IMAGES = [
        'Cà tím' => 'ca-tim.jpg',
        'Su su' => 'su-su.jpg',
        'Bắp cải' => 'bap-cai.jpg',
        'Cà rốt' => 'ca-rot.jpg',
        'Xà lách' => 'xa-lach.jpg',
        'Hành lá' => 'hanh-la.jpg',
        'Cà chua' => 'ca-chua.jpg',
        'Khổ qua' => 'kho-qua.jpg',
        'Bí đỏ' => 'bi-do.jpg',
        // Sản phẩm của DemoMoreProductsSeeder.
        'Dưa leo' => 'dua-leo.jpg',
        'Bí xanh' => 'bi-xanh.jpg',
        'Mướp' => 'muop.jpg',
        'Đậu cô ve' => 'dau-co-ve.jpg',
        'Đậu bắp' => 'dau-bap.jpg',
        'Ớt' => 'ot.jpg',
        'Hành tây' => 'hanh-tay.jpg',
        'Tỏi' => 'toi.jpg',
        'Gừng' => 'gung.jpg',
        'Khoai tây' => 'khoai-tay.jpg',
        'Khoai lang' => 'khoai-lang.jpg',
        'Củ cải trắng' => 'cu-cai-trang.jpg',
        'Su hào' => 'su-hao.jpg',
        'Cải thìa' => 'cai-thia.jpg',
        'Rau muống' => 'rau-muong.jpg',
        'Cải ngọt' => 'cai-ngot.jpg',
        'Bông cải xanh' => 'bong-cai-xanh.jpg',
        'Súp lơ trắng' => 'sup-lo-trang.jpg',
        'Chanh' => 'chanh.jpg',
        'Ngò rí' => 'ngo-ri.jpg',
    ];

    public function run(): void
    {
        $done = [];

        foreach (self::IMAGES as $name => $file) {
            $product = Product::query()->where('name', $name)->first();
            if ($product === null) {
                continue;
            }

            $path = database_path('seeders/images/products/'.$file);
            $upload = new UploadedFile($path, $file, 'image/jpeg', null, true);
            // Ảnh cũ (nếu có) chỉ xóa sau khi đã ghi xong ảnh mới.
            ProductImage::delete(ProductImage::put($product, ProductImage::prepare($upload)));
            $done[] = $name;
        }

        $this->command?->info($done === []
            ? 'Không có sản phẩm mẫu nào để gắn ảnh.'
            : 'Đã gắn ảnh cho '.count($done).' sản phẩm: '.implode(', ', $done).'.');
    }
}
