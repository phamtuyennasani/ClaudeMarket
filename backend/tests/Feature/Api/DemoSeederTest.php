<?php

namespace Tests\Feature\Api;

use App\Enums\DebtEntryType;
use App\Enums\ReceiptStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\DebtEntry;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ProductPackaging;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\Stall;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\HubProfitService;
use App\Services\Crm\PayableService;
use App\Services\Crm\TodoService;
use App\Services\ProductImage;
use App\Support\Qty;
use Database\Seeders\DemoMoreProductsSeeder;
use Database\Seeders\DemoMoreReceiptsSeeder;
use Database\Seeders\DemoProductImagesSeeder;
use Database\Seeders\MarketDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Dữ liệu mẫu ghi ảnh sản phẩm: ghi vào ổ giả để không để lại tệp thật.
        Storage::fake((string) config('market.media.disk'));
    }

    public function test_every_demo_product_gets_its_figma_photo_and_rerun_replaces_it(): void
    {
        $this->seed(MarketDemoSeeder::class);

        $disk = Storage::disk((string) config('market.media.disk'));
        $products = Product::query()->orderBy('id')->get();
        $this->assertCount(count(DemoProductImagesSeeder::IMAGES), $products);

        foreach ($products as $product) {
            $this->assertSame(DemoProductImagesSeeder::IMAGES[$product->name], $product->image_name, $product->name);
            $this->assertTrue($disk->exists((string) $product->image_path), $product->name);
            $this->assertSame(['width' => 336, 'height' => 336], [
                'width' => ProductImage::meta($product)['width'] ?? null,
                'height' => ProductImage::meta($product)['height'] ?? null,
            ]);
        }

        // Chạy riêng lần nữa (máy đã có dữ liệu): thay ảnh mới, xóa tệp cũ, không để tệp thừa.
        $before = $products->pluck('image_path')->all();
        $this->seed(DemoProductImagesSeeder::class);
        $after = Product::query()->orderBy('id')->pluck('image_path')->all();

        $this->assertCount(count(DemoProductImagesSeeder::IMAGES), array_diff($after, $before));
        $this->assertSame(count($after), count($disk->allFiles()));
    }

    public function test_extra_demo_products_come_with_completed_receipts_and_rerun_adds_nothing(): void
    {
        $this->seed(MarketDemoSeeder::class);

        $this->assertSame(9 + count(DemoMoreProductsSeeder::PRODUCTS), Product::query()->count());
        // Mỗi sản phẩm mẫu có một tệp ảnh, mỗi tên chỉ một sản phẩm.
        $this->assertEqualsCanonicalizing(array_keys(DemoProductImagesSeeder::IMAGES), Product::query()->pluck('name')->all());
        foreach (DemoProductImagesSeeder::IMAGES as $file) {
            $this->assertFileExists(database_path('seeders/images/products/'.$file));
        }

        $muong = Product::query()->where('name', 'Rau muống')->with('packagings')->firstOrFail();
        $this->assertSame('bó', $muong->base_unit);
        $this->assertSame([['Bó', 'bó', Qty::SCALE]], $muong->packagings->map(fn ($k) => [$k->label, $k->unit_name, $k->base_qty])->all());

        $leo = Product::query()->where('name', 'Dưa leo')->with('packagings')->firstOrFail();
        $this->assertSame(['Bao 20 kg' => 20 * Qty::SCALE, 'Ký' => Qty::SCALE], $leo->packagings->pluck('base_qty', 'label')->all());

        // Mỗi sản phẩm thêm có đúng một lô ở Sạp A1, nhận đủ, thuộc một trong hai phiếu đã hoàn tất, đủ giá cho lái và giá vốn.
        $a1 = Stall::query()->where('code', 'A1')->firstOrFail();
        $planned = array_merge(...array_values(DemoMoreReceiptsSeeder::RECEIPTS));
        $this->assertEqualsCanonicalizing(array_keys(DemoMoreProductsSeeder::PRODUCTS), array_keys($planned));

        $receipts = Receipt::query()->whereIn('note', array_keys(DemoMoreReceiptsSeeder::RECEIPTS))->get();
        $this->assertCount(2, $receipts);
        foreach ($receipts as $receipt) {
            $this->assertSame(ReceiptStatus::Completed, $receipt->status, (string) $receipt->code);
            $this->assertSame($a1->id, $receipt->stall_id);
        }

        foreach ($planned as $name => [$label, $qty, , $bao]) {
            $lots = Lot::query()->where('product_id', Product::query()->where('name', $name)->value('id'))->get();
            $this->assertCount(1, $lots, $name);
            $line = ReceiptLine::query()->findOrFail($lots[0]->receipt_line_id);
            $base = ProductPackaging::query()->where('product_id', $lots[0]->product_id)->where('label', $label)->value('base_qty');
            $this->assertSame($qty * $base, $lots[0]->remaining_qty, $name);
            $this->assertSame([$bao, (int) round($bao * 0.85, -2)], [$line->bao_price, $line->cost_price], $name);
        }

        // Có hàng nên hiện ở màn Bán hàng của app vựa.
        Sanctum::actingAs(User::query()->where('phone', '0935555447')->firstOrFail());
        $sellable = array_column($this->getJson('/api/v1/sell/products')->assertOk()->json('data'), 'name');
        foreach (array_keys($planned) as $name) {
            $this->assertContains($name, $sellable);
        }

        // Chạy riêng lần nữa (máy đã có dữ liệu): không thêm sản phẩm, quy cách, phiếu hay lô nào.
        $counts = fn (): array => [Product::query()->count(), ProductPackaging::query()->count(), Receipt::query()->count(), Lot::query()->count()];
        $before = $counts();
        $this->seed(DemoMoreProductsSeeder::class);
        $this->seed(DemoMoreReceiptsSeeder::class);
        $this->assertSame($before, $counts());
    }

    public function test_demo_data_is_consistent_and_every_screen_endpoint_answers(): void
    {
        $this->seed(MarketDemoSeeder::class);

        // Sổ kho: tồn của mỗi lô bằng tổng các dòng sổ của lô đó.
        foreach (Lot::query()->get() as $lot) {
            $sum = StockMovement::query()->where('lot_id', $lot->id)->get()->sum('qty');
            $this->assertSame($lot->remaining_qty, (int) $sum, 'Lệch sổ kho ở lô '.$lot->id);
            $this->assertGreaterThanOrEqual(0, $lot->remaining_qty);
        }

        // Sổ nợ: số dư của mỗi khách bằng tổng các dòng sổ và bằng số dư dòng cuối.
        foreach (Customer::query()->get() as $customer) {
            $entries = DebtEntry::query()->where('customer_id', $customer->id)->orderBy('occurred_at')->orderBy('id')->get();
            $this->assertSame($customer->debt_balance, (int) $entries->sum('amount'), 'Lệch sổ nợ của '.$customer->name);

            if ($entries->isNotEmpty()) {
                $this->assertSame($customer->debt_balance, $entries->last()->balance_after);
            }
        }

        $mai = User::query()->where('phone', '0935555447')->firstOrFail();
        Sanctum::actingAs($mai, ['stall-app']);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('stall.code', 'A1')
            ->assertJsonPath('badges.receipts_todo', 2)
            ->assertJsonPath('badges.notifications_unread', 2);

        $products = $this->getJson('/api/v1/sell/products')->assertOk()->json('data');
        $this->assertContains('Cà tím', array_column($products, 'name'));
        $this->getJson('/api/v1/sell/products/'.$products[0]['id'])->assertOk();

        $sales = $this->getJson('/api/v1/sales')->assertOk()->json();
        $this->assertSame(6, $sales['summary']['orders_count']);
        $this->getJson('/api/v1/sales/'.$sales['data'][0]['id'])->assertOk();

        $receipts = $this->getJson('/api/v1/receipts?tab=todo')->assertOk()->assertJsonPath('counts.todo', 2)->json('data');
        $this->assertSame('needs_receive', $receipts[0]['app_state']);
        $this->assertSame('needs_bao_price', $receipts[1]['app_state']);
        $this->getJson('/api/v1/receipts/'.$receipts[0]['id'])->assertOk();
        $this->getJson('/api/v1/receipts/'.$receipts[1]['id'].'/bao-prices')->assertOk()->assertJsonPath('data.bao_missing_count', 2);
        // Hai phiếu gốc đã xong cùng hai phiếu của 20 sản phẩm thêm.
        $this->getJson('/api/v1/receipts?tab=done')->assertOk()->assertJsonPath('counts.done', 4);

        $stock = $this->getJson('/api/v1/stock')->assertOk()->json();
        $this->assertGreaterThan(0, $stock['summary']['lots_count']);
        $this->getJson('/api/v1/lots/'.$stock['data'][0]['lots'][0]['id'])->assertOk();

        $customers = $this->getJson('/api/v1/customers?filter=owing')->assertOk()->json();
        $this->assertSame('Quán cơm Út Mười', $customers['data'][0]['name']);
        $this->getJson('/api/v1/customers/'.$customers['data'][0]['id'])->assertOk()->assertJsonPath('shift.collections_count', 1);

        $this->getJson('/api/v1/shifts/current')->assertOk()->assertJsonPath('data.status', 'open');
        $this->getJson('/api/v1/shifts')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.shrink_qty', Qty::num(6000));
        $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk();
        $this->getJson('/api/v1/reports/summary?range=7d')->assertOk()->assertJsonPath('shifts_count', 3);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('unread_count', 2);
    }

    public function test_demo_data_covers_every_crm_case(): void
    {
        $this->seed(MarketDemoSeeder::class);

        // Đủ sáu trạng thái phiếu để mỗi trang CRM đều có dữ liệu.
        $statuses = Receipt::query()->get()->map(fn (Receipt $r): string => $r->status->value)->unique()->sort()->values()->all();
        $expected = array_map(fn (ReceiptStatus $s): string => $s->value, ReceiptStatus::cases());
        sort($expected);
        $this->assertSame($expected, $statuses);

        // Phiếu nào cũng do thương lái lập, có mã và dòng nào cũng có nhà cung cấp.
        $this->assertSame(0, Receipt::query()->whereNull('code')->count());
        $this->assertSame(0, ReceiptLine::query()->whereNull('supplier_id')->count());
        $this->assertGreaterThanOrEqual(2, Supplier::query()->count());
        // Lô nào cũng đi qua phiếu nhập, không có tồn đầu kỳ tạo tay.
        $this->assertSame(0, Lot::query()->whereNull('receipt_id')->count());
        $this->assertGreaterThan(0, Lot::query()->whereNotNull('cost_price')->count());

        // Không có nợ đầu kỳ: mọi khoản nợ đều sinh từ đơn bán.
        $this->assertSame(0, DebtEntry::query()->where('type', DebtEntryType::Opening)->count());
        $this->assertGreaterThan(0, DebtEntry::query()->count());

        // Một khoản công nợ nhà cung cấp đã trả, số tiền khớp số thực nhận nhân giá vốn.
        $payment = SupplierPayment::query()->sole();
        $this->assertGreaterThan(0, $payment->amount);
        $row = collect(app(PayableService::class)->forReceipt($payment->receipt))->firstWhere('supplier_id', $payment->supplier_id);
        $this->assertSame('paid', $row['status']);
        $this->assertSame($payment->amount, $row['amount']);

        // Một lần điều chỉnh tồn, có ghi chú và khớp sổ kho.
        $adjustment = StockAdjustment::query()->sole();
        $this->assertNotSame('', trim((string) $adjustment->note));
        $this->assertSame($adjustment->before_qty + $adjustment->delta_qty, $adjustment->after_qty);
        $this->assertSame($adjustment->delta_qty, $adjustment->lot->adjusted_qty);

        // Thương lái và ba nhân viên theo ba mẫu quyền.
        $admin = User::query()->where('role', UserRole::Admin)->sole();
        $this->assertSame(CrmAccess::ACT, CrmAccess::level($admin, 'receipts'));

        $staff = User::query()->where('role', UserRole::WholesaleStaff)->get()->keyBy('permission_template');
        $this->assertSame(['accountant', 'viewer', 'warehouse'], $staff->keys()->sort()->values()->all());

        foreach ($staff as $template => $member) {
            $this->assertSame($template, CrmAccess::templateOf(CrmAccess::levels($member), CrmAccess::seesCost($member)), $member->name);
            $this->assertNotNull($member->phone);
        }

        $this->assertTrue(CrmAccess::seesCost($staff['accountant']));
        $this->assertFalse(CrmAccess::seesCost($staff['warehouse']));

        // Tổng quan của chủ có đủ các nhóm việc, không lỗi với dữ liệu mẫu.
        $counts = app(TodoService::class)->counts($admin);
        $this->assertSame(['waiting', 'short', 'over', 'bao_overdue', 'missing_cost', 'unclosed_shifts', 'unconfirmed_shifts'], array_keys($counts));
        $this->assertGreaterThanOrEqual(1, $counts['waiting']);
        $this->assertGreaterThanOrEqual(1, $counts['short']);

        // Lợi nhuận thương lái tính được trên dữ liệu mẫu, có lô đủ giá.
        $report = app(HubProfitService::class)->report($admin);
        $this->assertGreaterThan(0, $report['summary']['lots_count']);
        $this->assertNotNull($report['summary']['profit']);
    }
}
