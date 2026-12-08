<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\DebtEntry;
use App\Models\Lot;
use App\Models\StockMovement;
use App\Models\User;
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
}
