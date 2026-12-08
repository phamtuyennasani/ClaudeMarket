<?php

namespace Tests\Feature\Api;

use App\Models\DebtCollection;
use App\Models\Sale;
use App\Models\Stall;

class SaleTest extends MarketTestCase
{
    public function test_sell_screen_lists_only_products_in_stock_and_searches_without_diacritics(): void
    {
        $this->lots['Bắp cải']->forceFill(['remaining_qty' => 0])->save();

        $this->getJson('/api/v1/sell/products')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Cà tím')
            ->assertJsonPath('data.0.remaining_units', 4)
            ->assertJsonPath('data.0.unit_name', 'thùng')
            ->assertJsonPath('data.0.default_sale_price', 340000);

        $this->getJson('/api/v1/sell/products?q=ca tim')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/sell/products?q=bap')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_lot_picker_orders_oldest_first_with_price_per_packaging(): void
    {
        $this->makeLot($this->stall, 'Cà tím', 'Thùng 20 kg', 9, 340000, '2026-12-07 21:40');

        $response = $this->getJson('/api/v1/sell/products/'.$this->products['Cà tím']->id)->assertOk();

        $response->assertJsonCount(2, 'lots')
            ->assertJsonPath('lots.0.id', $this->lots['Cà tím']->id)
            ->assertJsonPath('lots.0.is_oldest', true)
            ->assertJsonPath('lots.0.age_days', 3)
            ->assertJsonPath('lots.0.is_aging', true)
            ->assertJsonPath('lots.0.remaining_units', 4)
            ->assertJsonPath('lots.1.is_oldest', false);

        $options = collect($response->json('lots.0.sale_options'))->keyBy('unit_name');
        $this->assertSame(340000, $options['thùng']['suggested_price']);
        $this->assertSame(4, $options['thùng']['max_quantity']);
        $this->assertSame(17000, $options['kg']['suggested_price']);
        $this->assertSame(80, $options['kg']['max_quantity']);
    }

    public function test_wholesale_customer_paying_part_gets_the_rest_recorded_as_debt(): void
    {
        $response = $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();

        $response->assertJsonPath('data.code', 'DB-A1-081226-001')
            ->assertJsonPath('data.total_amount', 1515000)
            ->assertJsonPath('data.paid_amount', 1000000)
            ->assertJsonPath('data.debt_amount', 515000)
            ->assertJsonPath('data.payment_status', 'partial')
            ->assertJsonPath('data.payment_status_label', 'Trả một phần')
            ->assertJsonPath('debt_after', 18915000)
            ->assertJsonCount(3, 'data.lines');

        $this->assertSame(40000, $this->remaining('Cà tím'));
        $this->assertSame(70000, $this->remaining('Su su'));
        $this->assertSame(112000, $this->remaining('Bắp cải'));
        $this->assertSame(18915000, $this->customer->refresh()->debt_balance);

        $this->assertDatabaseHas('debt_entries', ['customer_id' => $this->customer->id, 'type' => 'sale', 'amount' => 515000, 'balance_after' => 18915000]);
        $this->assertDatabaseCount('stock_movements', 3);
    }

    public function test_quote_matches_what_the_payment_screen_shows(): void
    {
        $this->postJson('/api/v1/sales/quote', $this->designOrder(1000000))
            ->assertOk()
            ->assertJsonPath('total_amount', 1515000)
            ->assertJsonPath('debt_amount', 515000)
            ->assertJsonPath('debt_before', 18400000)
            ->assertJsonPath('debt_after', 18915000)
            ->assertJsonPath('payment_status_label', 'Trả một phần');

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_retail_customer_must_pay_in_full(): void
    {
        $order = $this->designOrder(1000000);
        $order['customer_id'] = null;

        $this->postJson('/api/v1/sales', $order)->assertStatus(422)->assertJsonPath('code', 'RETAIL_MUST_PAY_FULL');

        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(80000, $this->remaining('Cà tím'));

        $order['cash_given'] = 1600000;
        $this->postJson('/api/v1/sales', $order)
            ->assertCreated()
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.customer_label', 'Khách lẻ')
            ->assertJsonPath('data.change_amount', 85000);
    }

    public function test_surplus_cash_pays_old_debt_first_then_becomes_change(): void
    {
        $small = $this->makeCustomer($this->stall, 'Chị Hạnh', '0939555472', 1000000);

        $response = $this->postJson('/api/v1/sales', [
            'customer_id' => $small->id,
            'cash_given' => 2000000,
            'lines' => [['lot_id' => $this->lots['Cà tím']->id, 'quantity' => 2, 'unit_price' => 340000]],
        ])->assertCreated();

        $response->assertJsonPath('data.paid_amount', 680000)
            ->assertJsonPath('data.debt_amount', 0)
            ->assertJsonPath('data.change_amount', 320000)
            ->assertJsonPath('debt_after', 0);

        $collection = DebtCollection::query()->where('customer_id', $small->id)->firstOrFail();
        $this->assertSame(1000000, $collection->amount);
        $this->assertSame($response->json('data.id'), $collection->sale_id);
    }

    public function test_selling_by_another_packaging_converts_to_the_lot_base_unit(): void
    {
        $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => 127500,
            'lines' => [[
                'lot_id' => $this->lots['Cà tím']->id,
                'packaging_id' => $this->packagings['Cà tím|Ký']->id,
                'quantity' => 7.5,
                'unit_price' => 17000,
            ]],
        ])->assertCreated()->assertJsonPath('data.total_amount', 127500)->assertJsonPath('data.lines.0.unit_name', 'kg');

        $this->assertSame(72500, $this->remaining('Cà tím'));
    }

    public function test_cannot_sell_more_than_the_lot_holds_or_from_another_stall(): void
    {
        $order = $this->designOrder(0);
        $order['lines'][0]['quantity'] = 5;

        $this->postJson('/api/v1/sales', $order)->assertStatus(409)->assertJsonPath('code', 'LOT_INSUFFICIENT');
        $this->assertSame(70000 + 50000, $this->remaining('Su su'));
        $this->assertDatabaseCount('sales', 0);

        $other = Stall::create(['code' => 'A2', 'name' => 'Sạp A2']);
        $foreign = $this->makeLot($other, 'Cà tím', 'Thùng 20 kg', 10, 340000, '2026-12-07 21:00');

        $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => 340000,
            'lines' => [['lot_id' => $foreign->id, 'quantity' => 1, 'unit_price' => 340000]],
        ])->assertStatus(422)->assertJsonPath('code', 'LOT_NOT_FOUND');

        $this->assertSame(200000, $foreign->refresh()->remaining_qty);
    }

    public function test_resending_with_the_same_idempotency_key_does_not_create_a_second_order(): void
    {
        $headers = ['Idempotency-Key' => 'don-15-lan-1'];

        $first = $this->postJson('/api/v1/sales', $this->designOrder(), $headers)->assertCreated();
        $second = $this->postJson('/api/v1/sales', $this->designOrder(), $headers)->assertCreated();

        $second->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, Sale::query()->count());
        $this->assertSame(40000, $this->remaining('Cà tím'));

        $this->postJson('/api/v1/sales', $this->designOrder(500000), $headers)
            ->assertStatus(422)->assertJsonPath('code', 'IDEMPOTENCY_KEY_REUSED');
    }

    public function test_orders_in_shift_list_shows_totals_for_the_shift(): void
    {
        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();

        $retail = $this->designOrder(1515000);
        $retail['customer_id'] = null;
        $retail['lines'] = [['lot_id' => $this->lots['Bắp cải']->id, 'quantity' => 10, 'unit_price' => 12000]];
        $retail['cash_given'] = 120000;
        $this->postJson('/api/v1/sales', $retail)->assertCreated()->assertJsonPath('data.code', 'DB-A1-081226-002');

        $this->getJson('/api/v1/sales')
            ->assertOk()
            ->assertJsonPath('summary.orders_count', 2)
            ->assertJsonPath('summary.debt_orders_count', 1)
            ->assertJsonPath('summary.revenue', 1635000)
            ->assertJsonPath('summary.collected', 1120000)
            ->assertJsonPath('summary.new_debt', 515000)
            ->assertJsonPath('data.0.code', 'DB-A1-081226-002')
            ->assertJsonPath('data.1.lines_count', 3);
    }
}
