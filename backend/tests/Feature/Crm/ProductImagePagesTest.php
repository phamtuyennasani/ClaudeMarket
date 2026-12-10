<?php

namespace Tests\Feature\Crm;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Services\ProductImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use RuntimeException;

/**
 * Ảnh sản phẩm ở T21: tải lên kèm biểu mẫu thêm hoặc sửa sản phẩm, thu nhỏ, đổi ảnh, bỏ ảnh.
 */
class ProductImagePagesTest extends CrmWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('market.media.disk'));
    }

    /** @return array<string, mixed> */
    private function form(string $name, array $extra = []): array
    {
        return [
            'name' => $name,
            'base_unit' => 'kg',
            'packagings' => [['label' => 'Bao 10 kg', 'unit_name' => 'bao', 'base_qty' => 10]],
            ...$extra,
        ];
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('market.media.disk'));
    }

    public function test_image_is_shrunk_served_replaced_and_removed(): void
    {
        $this->signIn($this->admin)
            ->act('post', '/catalog/products', $this->form('Bí xanh', ['image' => UploadedFile::fake()->image('bi-xanh.jpg', 2400, 1600)]))
            ->assertSessionHas('success', 'Đã thêm sản phẩm Bí xanh.');

        $product = Product::query()->where('name', 'Bí xanh')->firstOrFail();
        $first = (string) $product->image_path;
        $this->assertStringEndsWith('.webp', $first);
        $this->assertTrue($this->disk()->exists($first));
        // Thu nhỏ còn cạnh dài 800, giữ tỉ lệ.
        $size = getimagesizefromstring((string) $this->disk()->get($first));
        $this->assertSame([ProductImage::MAX_SIDE, 533], [$size[0] ?? 0, $size[1] ?? 0]);

        $url = '';
        $this->get('/catalog/products?q=bi+xanh')->assertInertia(function (AssertableInertia $page) use (&$url, $product, $first) {
            $page->has('products', 1)->where('image_max_mb', 5);
            $url = (string) $page->toArray()['props']['products'][0]['image_url'];
            $this->assertStringContainsString('/product-images/'.$product->id.'?v=', $url);
            // Ngăn Sửa sản phẩm hiện tên tệp lúc chọn, cỡ và dung lượng của ảnh đã thu nhỏ.
            $page->where('products.0.image', [
                'name' => 'bi-xanh.jpg',
                'width' => ProductImage::MAX_SIDE,
                'height' => 533,
                'bytes' => $this->disk()->size($first),
            ]);
        });

        $this->get($url)->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('Cache-Control', 'immutable, max-age=31536000, private');

        // Đổi ảnh: gửi kèm tệp nên dùng POST giả PUT như trình duyệt.
        $this->act('post', '/catalog/products/'.$product->id, $this->form('Bí xanh', [
            '_method' => 'put',
            'image' => UploadedFile::fake()->image('bi-xanh-moi.png', 300, 200),
        ]))->assertSessionHas('success', 'Đã lưu sản phẩm Bí xanh.');

        $second = (string) $product->refresh()->image_path;
        $this->assertNotSame($first, $second);
        $this->assertFalse($this->disk()->exists($first));
        $this->assertTrue($this->disk()->exists($second));
        // Ảnh nhỏ hơn 800 thì giữ nguyên cỡ.
        $this->assertSame(300, getimagesizefromstring((string) $this->disk()->get($second))[0] ?? 0);
        $this->assertSame(['bi-xanh-moi.png', 300, 200], [$product->image_name, $product->image_width, $product->image_height]);
        $this->assertNotSame($url, ProductImage::url($product, 'crm.product-images.show'));

        // Sửa mà không gửi ảnh thì giữ ảnh.
        $this->act('put', '/catalog/products/'.$product->id, $this->form('Bí xanh', ['note' => 'Hàng Đà Lạt']))->assertSessionHas('success');
        $this->assertSame($second, $product->refresh()->image_path);

        $this->act('put', '/catalog/products/'.$product->id, $this->form('Bí xanh', ['remove_image' => true]))->assertSessionHas('success');
        $product->refresh();
        $this->assertNull($product->image_path);
        $this->assertNull($product->image_disk);
        $this->assertNull($product->image_name);
        $this->assertNull($product->image_bytes);
        $this->assertNull(ProductImage::meta($product));
        $this->assertFalse($this->disk()->exists($second));
        $this->get('/product-images/'.$product->id)->assertNotFound();
    }

    public function test_bad_image_is_rejected_without_saving(): void
    {
        $this->signIn($this->admin)
            ->act('post', '/catalog/products', $this->form('Bí xanh', ['image' => UploadedFile::fake()->create('bi-xanh.pdf', 20, 'application/pdf')]))
            ->assertSessionHasErrors(['image' => 'Ảnh sản phẩm không đúng loại tệp cho phép.']);

        // Tệp mang đuôi ảnh nhưng không đọc được.
        $this->act('post', '/catalog/products', $this->form('Bí xanh', ['image' => UploadedFile::fake()->createWithContent('bi-xanh.jpg', "\xFF\xD8\xFFhỏng")]))
            ->assertSessionHasErrors('image');

        // Quá 5 MB (N03 ghi "tối đa 5 MB").
        $this->act('post', '/catalog/products', $this->form('Bí xanh', ['image' => UploadedFile::fake()->image('to.jpg')->size(5 * 1024 + 1)]))
            ->assertSessionHasErrors(['image' => 'Ảnh sản phẩm tối đa 5 MB.']);

        // Tệp nhỏ nhưng khai kích thước quá lớn: từ chối trước khi giải nén.
        $this->act('post', '/catalog/products', $this->form('Bí xanh', ['image' => UploadedFile::fake()->image('dai.png', ProductImage::MAX_INPUT_SIDE + 1, 4)]))
            ->assertSessionHasErrors(['image' => 'Ảnh có kích thước quá lớn. Chọn ảnh nhỏ hơn 50 triệu điểm ảnh.']);

        $this->assertFalse(Product::query()->where('name', 'Bí xanh')->exists());
        $this->assertSame([], $this->disk()->allFiles());
    }

    public function test_failed_save_leaves_no_orphan_file(): void
    {
        // Trùng tên sản phẩm có sẵn: lỗi kiểm tra trước khi ghi ảnh.
        $this->signIn($this->admin)
            ->act('post', '/catalog/products', $this->form('Cà tím', ['image' => UploadedFile::fake()->image('ca-tim.jpg', 400, 300)]))
            ->assertSessionHasErrors('name');
        $this->assertSame([], $this->disk()->allFiles());

        $suSu = $this->products['Su su'];
        ProductImage::put($suSu, ProductImage::prepare(UploadedFile::fake()->image('su-su.jpg', 400, 300)));
        $kept = (string) $suSu->image_path;

        // Lỗi giữa giao dịch, sau khi đã ghi ảnh mới (ghi nhật ký hỏng): tệp mới bị xóa, ảnh cũ còn nguyên.
        ActivityLog::creating(fn () => throw new RuntimeException('ghi nhật ký hỏng'));
        $this->withoutExceptionHandling();
        try {
            $this->act('post', '/catalog/products/'.$suSu->id, $this->form('Su su', [
                '_method' => 'put',
                'image' => UploadedFile::fake()->image('su-su-moi.jpg', 400, 300),
            ]));
            $this->fail('Giao dịch phải lỗi.');
        } catch (RuntimeException $e) {
            $this->assertSame('ghi nhật ký hỏng', $e->getMessage());
        }

        $this->assertSame([$kept], $this->disk()->allFiles());
        $this->assertSame($kept, $suSu->refresh()->image_path);
    }

    public function test_deleting_product_removes_its_image(): void
    {
        $this->signIn($this->admin)
            ->act('post', '/catalog/products', $this->form('Bí xanh', ['image' => UploadedFile::fake()->image('bi-xanh.jpg', 400, 300)]));
        $product = Product::query()->where('name', 'Bí xanh')->firstOrFail();
        $path = (string) $product->image_path;

        $this->act('delete', '/catalog/products/'.$product->id)->assertSessionHas('success');
        $this->assertFalse($this->disk()->exists($path));
    }

    public function test_image_needs_crm_sign_in_and_act_permission_to_change(): void
    {
        $product = $this->products['Cà tím'];
        ProductImage::put($product, ProductImage::prepare(UploadedFile::fake()->image('ca-tim.jpg', 400, 300)));

        $this->get('/product-images/'.$product->id)->assertRedirect('/login');

        // Kho chỉ xem danh mục: thấy ảnh, không đổi được ảnh.
        $this->signIn($this->makeWholesale('warehouse'))->get('/product-images/'.$product->id)->assertOk();
        $this->act('put', '/catalog/products/'.$product->id, $this->form('Cà tím', ['remove_image' => true]))->assertForbidden();
        $this->assertNotNull($product->refresh()->image_path);
    }
}
