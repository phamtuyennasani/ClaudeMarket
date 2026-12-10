<?php

namespace Tests\Feature\Api;

use App\Services\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * App sạp nhận đường dẫn ảnh sản phẩm ở màn Bán hàng và tải ảnh kèm token.
 */
class ProductImageTest extends MarketTestCase
{
    public function test_sell_products_carry_image_url_and_image_is_served(): void
    {
        Storage::fake((string) config('market.media.disk'));
        $caTim = $this->products['Cà tím'];
        ProductImage::put($caTim, ProductImage::prepare(UploadedFile::fake()->image('ca-tim.jpg', 1200, 900)));

        $response = $this->getJson('/api/v1/sell/products')->assertOk();
        $rows = collect($response->json('data'))->keyBy('name');
        $url = (string) $rows['Cà tím']['image_url'];
        $this->assertStringContainsString('/api/v1/products/'.$caTim->id.'/image?v=', $url);
        $this->assertNull($rows['Su su']['image_url']);

        $this->getJson('/api/v1/sell/products/'.$caTim->id)->assertOk()->assertJsonPath('product.image_url', $url);

        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->getJson('/api/v1/products/'.$this->products['Su su']->id.'/image')
            ->assertNotFound()
            ->assertJsonPath('code', 'PRODUCT_IMAGE_NOT_FOUND');
        $this->getJson('/api/v1/products/999999/image')->assertNotFound()->assertJsonPath('code', 'PRODUCT_NOT_FOUND');
    }

    /** Các dòng sản phẩm ở đơn, phiếu nhập, đếm tồn chốt ca và báo cáo cũng có ảnh như màn Bán hàng. */
    public function test_order_receipt_count_sheet_and_report_rows_carry_the_product_image(): void
    {
        Storage::fake((string) config('market.media.disk'));
        $caTim = $this->products['Cà tím'];
        ProductImage::put($caTim, ProductImage::prepare(UploadedFile::fake()->image('ca-tim.jpg', 400, 300)));
        $url = (string) ProductImage::url($caTim, 'api.v1.products.image');
        $this->assertStringContainsString('/api/v1/products/'.$caTim->id.'/image?v=', $url);

        $saleId = $this->postJson('/api/v1/sales', $this->designOrder())->assertCreated()->json('data.id');
        $lines = collect($this->getJson('/api/v1/sales/'.$saleId)->assertOk()->json('data.lines'))->keyBy('product_name');
        $this->assertSame($url, $lines['Cà tím']['image_url']);
        $this->assertNull($lines['Su su']['image_url']);

        $receipt = $this->makeReceipt($this->stall, 'PN-101226-01', [['Cà tím', 'Thùng 20 kg', 5], ['Su su', 'Bịch 10 kg', 3]]);
        $this->getJson('/api/v1/receipts/'.$receipt->id)
            ->assertOk()
            ->assertJsonPath('data.lines.0.image_url', $url)
            ->assertJsonPath('data.lines.1.image_url', null);

        $sheet = collect($this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()->json('lines'))->keyBy('product_name');
        $this->assertSame($url, $sheet['Cà tím']['image_url']);
        $this->assertNull($sheet['Su su']['image_url']);

        $report = $this->getJson('/api/v1/reports/summary?range=7d')->assertOk();
        $this->assertSame($url, collect($report->json('profit_by_lot'))->firstWhere('product_name', 'Cà tím')['image_url']);
        $this->assertSame($url, collect($report->json('by_product'))->firstWhere('name', 'Cà tím')['image_url']);
        $this->assertNull(collect($report->json('by_product'))->firstWhere('name', 'Su su')['image_url']);
    }
}
