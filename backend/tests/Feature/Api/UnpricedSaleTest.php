<?php

namespace Tests\Feature\Api;

use App\Models\Sale;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;

/** Bán trước với giá 0đ khi chưa chốt giá, nhập giá sau; phải nhập hết giá rồi mới chốt ca được. */
class UnpricedSaleTest extends MarketTestCase
{
    /** @return array<string, mixed> */
    private function order(int $price, ?int $customerId = null, int $cash = 0): array
    {
        return ['customer_id' => $customerId, 'cash_given' => $cash, 'lines' => [
            ['lot_id' => $this->lots['Cà tím']->id, 'quantity' => 2, 'unit_price' => $price],
        ]];
    }

    private function sell(int $price = 0, ?int $customerId = null): Sale
    {
        return Sale::query()->findOrFail($this->postJson('/api/v1/sales', $this->order($price, $customerId))->assertCreated()->json('data.id'));
    }

    private function setPrice(Sale $sale, int $price, int $extraCash = 0): TestResponse
    {
        return $this->putJson('/api/v1/sales/'.$sale->id, ['extra_cash' => $extraCash, 'lines' => [
            ['id' => $sale->lines()->firstOrFail()->id, 'quantity' => 2, 'unit_price' => $price],
        ]]);
    }

    private function close(): TestResponse
    {
        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:12:00', 'Asia/Ho_Chi_Minh'));

        return $this->postJson('/api/v1/shifts/current/close', ['lines' => array_map(fn (array $l): array => [
            'lot_id' => $l['lot_id'], 'book_qty' => $l['book_qty'], 'counted_qty' => $l['book_qty'],
        ], $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()->json('lines'))]);
    }

    public function test_goods_are_sold_at_zero_and_the_order_is_marked(): void
    {
        $this->postJson('/api/v1/sales/quote', $this->order(0))->assertOk()->assertJsonPath('total_amount', 0);

        $sale = $this->sell();
        $priced = $this->sell(340000, $this->customer->id);

        // Hàng vẫn trừ tồn như đơn thường: 4 thùng, mỗi đơn 2 thùng.
        $this->assertSame(0, $this->remaining('Cà tím'));
        $this->getJson('/api/v1/sales/'.$sale->id)->assertOk()
            ->assertJsonPath('data.total_amount', 0)
            ->assertJsonPath('data.unpriced_lines_count', 1)
            ->assertJsonPath('data.can_edit', true);
        $this->getJson('/api/v1/sales')->assertOk()
            ->assertJsonPath('data.0.id', $priced->id)->assertJsonPath('data.0.unpriced_lines_count', 0)
            ->assertJsonPath('data.1.id', $sale->id)->assertJsonPath('data.1.unpriced_lines_count', 1);
    }

    public function test_a_price_must_still_be_sent_and_cannot_be_negative(): void
    {
        foreach ([null, -1] as $price) {
            $order = $this->order(0);
            $order['lines'][0]['unit_price'] = $price;
            $this->postJson('/api/v1/sales', $order)->assertStatus(422)->assertJsonValidationErrors(['lines.0.unit_price']);
        }
    }

    public function test_the_shift_closes_only_after_every_price_is_entered(): void
    {
        $retail = $this->sell();
        $debt = $this->sell(0, $this->customer->id);
        $before = $this->customer->refresh()->debt_balance;

        $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()
            ->assertJsonCount(2, 'unpriced_sales')
            ->assertJsonPath('unpriced_sales.0.id', $retail->id)
            ->assertJsonPath('unpriced_sales.0.customer_label', 'Khách lẻ')
            ->assertJsonPath('unpriced_sales.0.lines.0.product_name', 'Cà tím')
            ->assertJsonPath('unpriced_sales.0.lines.0.quantity', 2)
            ->assertJsonPath('unpriced_sales.1.customer_label', $this->customer->name);

        $this->close()->assertStatus(409)->assertJsonPath('code', 'SALES_UNPRICED')->assertJsonCount(2, 'meta.sales');
        $this->assertSame(0, Shift::query()->where('status', 'closed')->count());

        // Khách lẻ trả đủ khi có giá, khách sỉ thì ghi vào nợ.
        $this->setPrice($retail, 340000, 680000)->assertOk()->assertJsonPath('data.paid_amount', 680000)->assertJsonPath('data.unpriced_lines_count', 0);
        $this->close()->assertStatus(409)->assertJsonCount(1, 'meta.sales')->assertJsonPath('meta.sales.0.id', $debt->id);
        $this->setPrice($debt, 300000)->assertOk()->assertJsonPath('data.debt_amount', 600000)->assertJsonPath('data.payment_status', 'debt');
        $this->assertSame($before + 600000, $this->customer->refresh()->debt_balance);

        $this->getJson('/api/v1/shifts/current/count-sheet')->assertJsonPath('unpriced_sales', []);
        $this->close()->assertOk()->assertJsonPath('closed.revenue', 1280000)->assertJsonPath('closed.collected', 680000);
    }

    public function test_a_priced_line_can_be_set_back_to_zero_while_the_shift_is_open(): void
    {
        $sale = $this->sell(340000, $this->customer->id);

        $this->setPrice($sale, 0)->assertOk()->assertJsonPath('data.total_amount', 0)
            ->assertJsonPath('data.debt_amount', 0)->assertJsonPath('data.unpriced_lines_count', 1);
        $this->assertSame(18400000, $this->customer->refresh()->debt_balance);
    }

    public function test_unpriced_goods_are_returned_in_full_or_priced_first(): void
    {
        $sale = $this->sell();
        $line = $sale->lines()->firstOrFail()->id;
        $return = fn (int $qty): array => ['lines' => [['sale_line_id' => $line, 'quantity' => $qty]]];

        // Trả một phần thì đơn khóa, phần còn lại sẽ không nhập giá được nữa.
        $this->postJson("/api/v1/sales/{$sale->id}/returns/quote", $return(1))->assertStatus(409)->assertJsonPath('code', 'SALE_UNPRICED');
        $this->postJson("/api/v1/sales/{$sale->id}/returns", $return(1))->assertStatus(409)->assertJsonPath('code', 'SALE_UNPRICED');

        $this->postJson("/api/v1/sales/{$sale->id}/returns", $return(2))->assertCreated()
            ->assertJsonPath('data.cash_refund_amount', 0)
            ->assertJsonPath('sale.unpriced_lines_count', 0)
            ->assertJsonPath('sale.has_returns', true)
            ->assertJsonPath('sale.can_edit', false);
        $this->assertSame(80000, $this->remaining('Cà tím'));
        $this->getJson('/api/v1/sales')->assertJsonPath('data.0.has_returns', true)->assertJsonPath('data.0.unpriced_lines_count', 0);

        $this->close()->assertOk();
    }
}
