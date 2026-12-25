<?php

namespace Tests\Feature\Api;

use App\Models\DebtCollection;
use App\Models\ProductPackaging;
use App\Models\Sale;
use App\Models\Stall;
use App\Models\Supplier;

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

    public function test_an_order_keeps_the_note_typed_when_it_was_created(): void
    {
        $id = $this->postJson('/api/v1/sales', [...$this->designOrder(), 'note' => '  Giao trước 6 giờ sáng  '])
            ->assertCreated()
            ->assertJsonPath('data.note', 'Giao trước 6 giờ sáng')
            ->json('data.id');

        $this->getJson('/api/v1/sales/'.$id)->assertOk()->assertJsonPath('data.note', 'Giao trước 6 giờ sáng');
        $this->getJson('/api/v1/sales')->assertOk()->assertJsonPath('data.0.note', 'Giao trước 6 giờ sáng');

        // App cũ không gửi ghi chú, hoặc để trống ô: đơn không có ghi chú.
        $small = ['cash_given' => 95000, 'lines' => [['lot_id' => $this->lots['Su su']->id, 'quantity' => 1, 'unit_price' => 95000]]];
        $this->postJson('/api/v1/sales', $small)->assertCreated()->assertJsonPath('data.note', null);
        $this->postJson('/api/v1/sales', [...$small, 'note' => ''])->assertCreated()->assertJsonPath('data.note', null);
        $this->postJson('/api/v1/sales', [...$small, 'note' => str_repeat('a', 501)])
            ->assertStatus(422)->assertJsonValidationErrors('note');
    }

    /** Hộp Chọn lô hiện nhà cung cấp hàng của từng lô dưới mã phiếu; bản chụp mất mạng cũng có. */
    public function test_lot_picker_shows_the_supplier_of_each_lot(): void
    {
        $supplier = Supplier::create(['code' => 'NCC-001', 'name' => 'Vườn rau Đà Lạt']);
        $this->lots['Cà tím']->forceFill(['supplier_id' => $supplier->id])->save();
        $this->makeLot($this->stall, 'Cà tím', 'Thùng 20 kg', 9, 340000, '2026-12-07 21:40');

        $this->getJson('/api/v1/sell/products/'.$this->products['Cà tím']->id)
            ->assertOk()
            ->assertJsonPath('lots.0.supplier_name', 'Vườn rau Đà Lạt')
            ->assertJsonPath('lots.1.supplier_name', null);

        $lots = collect($this->getJson('/api/v1/offline/snapshot')->assertOk()->json('products'))
            ->firstWhere('name', 'Cà tím')['lots'];
        $this->assertSame(['Vườn rau Đà Lạt', null], array_column($lots, 'supplier_name'));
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
            ->assertJsonPath('data.debt_payment_amount', 0)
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
            ->assertJsonPath('data.debt_payment_amount', 1000000)
            ->assertJsonPath('debt_after', 0);

        $this->getJson('/api/v1/sales/'.$response->json('data.id'))->assertJsonPath('data.debt_payment_amount', 1000000);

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

    public function test_every_lot_can_be_sold_by_the_base_unit_even_without_a_factor_one_packaging(): void
    {
        // Thương lái chỉ khai "Bịch 10 kg", không khai quy cách hệ số 1.
        $this->makeProduct('Cà rốt', 'kg', ['Bịch 10 kg' => ['bịch', 10]]);
        $lot = $this->makeLot($this->stall, 'Cà rốt', 'Bịch 10 kg', 5, 100000, '2026-12-07 21:00', 80000);

        $options = $this->getJson('/api/v1/sell/products/'.$this->products['Cà rốt']->id)->assertOk()->json('lots.0.sale_options');

        $this->assertCount(2, $options);
        $this->assertTrue($options[0]['is_lot_packaging']);
        $this->assertFalse($options[0]['is_base_unit']);
        $this->assertSame([
            'packaging_id' => null,
            'label' => 'kg',
            'unit_name' => 'kg',
            'base_qty' => 1,
            'suggested_price' => 10000,
            'max_quantity' => 50,
            'is_lot_packaging' => false,
            'is_default' => false,
            'is_base_unit' => true,
            'factor_editable' => false,
        ], $options[1]);

        $this->postJson('/api/v1/sales', [
            'cash_given' => 150000,
            'lines' => [['lot_id' => $lot->id, 'by_base_unit' => true, 'quantity' => 15, 'unit_price' => 10000]],
        ])->assertCreated()
            ->assertJsonPath('data.total_amount', 150000)
            ->assertJsonPath('data.lines.0.packaging_id', null)
            ->assertJsonPath('data.lines.0.packaging_label', 'kg')
            ->assertJsonPath('data.lines.0.unit_name', 'kg')
            ->assertJsonPath('data.lines.0.unit_base_qty', 1)
            ->assertJsonPath('data.lines.0.base_qty', 15);

        $this->assertSame(35000, $lot->refresh()->remaining_qty);

        // Lợi nhuận tính theo giá cho lái quy về đơn vị gốc: 15 kg × (10.000đ − 8.000đ).
        $this->getJson('/api/v1/reports/summary')->assertOk()->assertJsonPath('summary.profit', 30000);
    }

    public function test_selling_by_base_unit_uses_the_factor_one_packaging_when_the_product_has_one(): void
    {
        $options = collect($this->getJson('/api/v1/sell/products/'.$this->products['Cà tím']->id)->assertOk()->json('lots.0.sale_options'));

        // Sản phẩm đã có quy cách "Ký" thì không thêm lựa chọn đơn vị gốc thứ hai.
        $this->assertCount(2, $options);
        $this->assertSame($this->packagings['Cà tím|Ký']->id, $options->firstWhere('is_base_unit', true)['packaging_id']);

        $this->postJson('/api/v1/sales', [
            'cash_given' => 51000,
            'lines' => [['lot_id' => $this->lots['Cà tím']->id, 'by_base_unit' => true, 'quantity' => 3, 'unit_price' => 17000]],
        ])->assertCreated()
            ->assertJsonPath('data.lines.0.packaging_id', $this->packagings['Cà tím|Ký']->id)
            ->assertJsonPath('data.lines.0.packaging_label', 'Ký')
            ->assertJsonPath('data.lines.0.base_qty', 3);
    }

    public function test_the_lots_own_packaging_uses_the_factor_of_that_receipt(): void
    {
        // Lần nhập này thùng chỉ nặng 18 kg, trong khi hệ số mặc định của sản phẩm là 20 kg.
        $this->lots['Cà tím']->forceFill(['unit_base_qty' => 18000, 'received_qty' => 72000, 'remaining_qty' => 72000])->save();

        $options = collect($this->getJson('/api/v1/sell/products/'.$this->products['Cà tím']->id)->assertOk()->json('lots.0.sale_options'))
            ->keyBy('unit_name');

        $this->assertSame(18, $options['thùng']['base_qty']);
        $this->assertSame(340000, $options['thùng']['suggested_price']);
        $this->assertSame(4, $options['thùng']['max_quantity']);
        $this->assertTrue($options['thùng']['is_lot_packaging']);
        $this->assertFalse($options['thùng']['factor_editable']);
        $this->assertSame(18889, $options['kg']['suggested_price']);
        $this->assertSame(72, $options['kg']['max_quantity']);

        $this->postJson('/api/v1/sales', [
            'cash_given' => 340000,
            'lines' => [['lot_id' => $this->lots['Cà tím']->id, 'quantity' => 1, 'unit_price' => 340000]],
        ])->assertCreated()->assertJsonPath('data.lines.0.base_qty', 18);

        $this->assertSame(54000, $this->remaining('Cà tím'));
    }

    public function test_the_factor_can_be_changed_on_a_line_sold_by_another_packaging(): void
    {
        // Lô Su su nhập theo bịch; thêm quy cách thùng 20 kg để bán theo quy cách khác.
        $crate = ProductPackaging::create([
            'product_id' => $this->products['Su su']->id, 'label' => 'Thùng 20 kg', 'unit_name' => 'thùng', 'base_qty' => 20000,
        ]);

        $options = collect($this->getJson('/api/v1/sell/products/'.$this->products['Su su']->id)->assertOk()->json('lots.0.sale_options'))
            ->keyBy('unit_name');
        $this->assertTrue($options['thùng']['factor_editable']);
        $this->assertFalse($options['bịch']['factor_editable']);
        $this->assertFalse($options['kg']['factor_editable']);

        // Thùng thực tế chỉ 18,5 kg: vựa sửa hệ số ngay trên dòng bán.
        $line = ['lot_id' => $this->lots['Su su']->id, 'packaging_id' => $crate->id, 'unit_base_qty' => 18.5, 'quantity' => 2, 'unit_price' => 180000];

        $this->postJson('/api/v1/sales/quote', ['lines' => [$line]])
            ->assertOk()
            ->assertJsonPath('lines.0.unit_base_qty', 18.5)
            ->assertJsonPath('lines.0.base_qty', 37);

        $this->postJson('/api/v1/sales', ['cash_given' => 360000, 'lines' => [$line]])
            ->assertCreated()
            ->assertJsonPath('data.lines.0.packaging_label', 'Thùng 20 kg')
            ->assertJsonPath('data.lines.0.unit_base_qty', 18.5)
            ->assertJsonPath('data.lines.0.base_qty', 37)
            ->assertJsonPath('data.total_amount', 360000);

        $this->assertSame(83000, $this->remaining('Su su'));

        // Giá mua của phần đã bán: 37 kg × 8.000đ một kg (giá cho lái 80.000đ một bịch 10 kg).
        $this->getJson('/api/v1/reports/summary')->assertOk()->assertJsonPath('summary.profit', 360000 - 296000);
    }

    public function test_the_factor_of_the_lots_packaging_and_of_the_base_unit_cannot_be_changed(): void
    {
        $lot = $this->lots['Su su']->id;

        // Quy cách nhập của lô dùng hệ số của lô.
        $this->postJson('/api/v1/sales', [
            'cash_given' => 95000,
            'lines' => [['lot_id' => $lot, 'unit_base_qty' => 9, 'quantity' => 1, 'unit_price' => 95000]],
        ])->assertStatus(422)->assertJsonPath('code', 'FACTOR_NOT_EDITABLE')->assertJsonPath('meta.unit_base_qty', 10);

        // Đơn vị gốc luôn là hệ số 1.
        $this->postJson('/api/v1/sales', [
            'cash_given' => 95000,
            'lines' => [['lot_id' => $lot, 'by_base_unit' => true, 'unit_base_qty' => 2, 'quantity' => 1, 'unit_price' => 9500]],
        ])->assertStatus(422)->assertJsonPath('code', 'FACTOR_NOT_EDITABLE');

        // Gửi đúng hệ số đang có thì vẫn nhận.
        $this->postJson('/api/v1/sales', [
            'cash_given' => 95000,
            'lines' => [['lot_id' => $lot, 'unit_base_qty' => 10, 'quantity' => 1, 'unit_price' => 95000]],
        ])->assertCreated();

        $this->assertSame(110000, $this->remaining('Su su'));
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
