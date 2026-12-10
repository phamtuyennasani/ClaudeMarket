<?php

namespace Tests\Feature\Api;

use App\Enums\DebtEntryType;
use App\Enums\ReceiptStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\DebtEntry;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\HubProfitService;
use App\Services\Crm\PayableService;
use App\Services\Crm\TodoService;
use App\Support\Qty;
use Database\Seeders\MarketDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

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
        $this->getJson('/api/v1/receipts?tab=done')->assertOk()->assertJsonPath('counts.done', 2);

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

        // Phiếu nào cũng do đầu mối lập, có mã và dòng nào cũng có nhà cung cấp.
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

        // Chủ đầu mối và ba nhân viên theo ba mẫu quyền.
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
        $this->assertSame(['waiting', 'short', 'bao_overdue', 'missing_cost', 'unclosed_shifts', 'unconfirmed_shifts'], array_keys($counts));
        $this->assertGreaterThanOrEqual(1, $counts['waiting']);
        $this->assertGreaterThanOrEqual(1, $counts['short']);

        // Lợi nhuận đầu mối tính được trên dữ liệu mẫu, có lô đủ giá.
        $report = app(HubProfitService::class)->report($admin);
        $this->assertGreaterThan(0, $report['summary']['lots_count']);
        $this->assertNotNull($report['summary']['profit']);
    }
}
