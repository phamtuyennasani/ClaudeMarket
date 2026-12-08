<?php

namespace Tests\Feature\Api;

use App\Models\Sale;

class SaleEditReturnTest extends MarketTestCase
{
    /** @var array<string, mixed> */
    private array $sale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sale = $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated()->json('data');
    }

    /**
     * @param  array<string, int|float>  $quantities  Tên sản phẩm => số lượng mới, bỏ tên nào là bỏ dòng đó.
     * @return array<int, array{id: int, quantity: int|float}>
     */
    private function lines(array $quantities): array
    {
        $lines = [];

        foreach ($this->sale['lines'] as $line) {
            if (array_key_exists($line['product_name'], $quantities)) {
                $lines[] = ['id' => $line['id'], 'quantity' => $quantities[$line['product_name']]];
            }
        }

        return $lines;
    }

    public function test_increasing_a_line_adds_the_difference_to_the_customers_debt(): void
    {
        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => $this->lines(['Cà tím' => 2, 'Su su' => 7, 'Bắp cải' => 30]),
        ])->assertOk()
            ->assertJsonPath('data.total_amount', 1705000)
            ->assertJsonPath('data.debt_amount', 705000)
            ->assertJsonPath('debt_change', 190000)
            ->assertJsonPath('debt_after', 19105000);

        $this->assertSame(50000, $this->remaining('Su su'));
        $this->assertDatabaseHas('debt_entries', ['sale_id' => $this->sale['id'], 'type' => 'sale', 'amount' => 705000, 'balance_after' => 19105000]);
    }

    public function test_extra_cash_covers_the_increase_instead_of_debt(): void
    {
        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => $this->lines(['Cà tím' => 2, 'Su su' => 7, 'Bắp cải' => 30]),
            'extra_cash' => 190000,
        ])->assertOk()
            ->assertJsonPath('data.paid_amount', 1190000)
            ->assertJsonPath('data.debt_amount', 515000)
            ->assertJsonPath('debt_after', 18915000);

        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => $this->lines(['Cà tím' => 2, 'Su su' => 7, 'Bắp cải' => 30]),
            'extra_cash' => 600000,
        ])->assertStatus(422)->assertJsonPath('code', 'EXTRA_CASH_TOO_MUCH');
    }

    public function test_decreasing_reduces_this_orders_debt_first_then_refunds_cash(): void
    {
        // Bỏ Bắp cải (360.000đ): nợ của đơn 515.000đ còn 155.000đ, chưa phải trả lại tiền.
        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => $this->lines(['Cà tím' => 2, 'Su su' => 5]),
        ])->assertOk()
            ->assertJsonPath('data.total_amount', 1155000)
            ->assertJsonPath('data.debt_amount', 155000)
            ->assertJsonPath('cash_refund_amount', 0)
            ->assertJsonCount(2, 'data.lines');

        $this->assertSame(142000, $this->remaining('Bắp cải'));

        // Giảm tiếp còn một thùng Cà tím (340.000đ): hết nợ của đơn, trả lại 660.000đ tiền mặt.
        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => $this->lines(['Cà tím' => 1]),
        ])->assertOk()
            ->assertJsonPath('data.total_amount', 340000)
            ->assertJsonPath('data.paid_amount', 340000)
            ->assertJsonPath('data.debt_amount', 0)
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('cash_refund_amount', 660000)
            ->assertJsonPath('debt_after', 18400000);

        $this->assertDatabaseMissing('debt_entries', ['sale_id' => $this->sale['id'], 'type' => 'sale']);
        $this->assertSame(60000, $this->remaining('Cà tím'));
        $this->assertSame(120000, $this->remaining('Su su'));
    }

    public function test_an_order_cannot_lose_all_its_lines_or_take_more_than_the_lot_holds(): void
    {
        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => $this->lines(['Cà tím' => 0, 'Su su' => 0, 'Bắp cải' => 0]),
        ])->assertStatus(422)->assertJsonPath('code', 'SALE_NEEDS_LINE');

        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => $this->lines(['Cà tím' => 5, 'Su su' => 5, 'Bắp cải' => 30]),
        ])->assertStatus(409)->assertJsonPath('code', 'LOT_INSUFFICIENT');

        // Cả hai lần bị từ chối đều không để lại thay đổi nào.
        $this->assertSame(40000, $this->remaining('Cà tím'));
        $this->assertSame(70000, $this->remaining('Su su'));
        $this->assertSame(1515000, Sale::query()->findOrFail($this->sale['id'])->total_amount);
        $this->assertSame(18915000, $this->customer->refresh()->debt_balance);
    }

    public function test_an_order_cannot_be_edited_after_its_shift_is_closed(): void
    {
        $this->getJson('/api/v1/sales/'.$this->sale['id'])->assertOk()->assertJsonPath('data.can_edit', true);

        $this->closeShiftCleanly();

        $this->getJson('/api/v1/sales/'.$this->sale['id'])->assertOk()->assertJsonPath('data.can_edit', false);

        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => $this->lines(['Cà tím' => 1, 'Su su' => 5, 'Bắp cải' => 30]),
        ])->assertStatus(409)->assertJsonPath('code', 'SALE_SHIFT_CLOSED');
    }

    public function test_return_on_a_partly_paid_order_reduces_debt_and_restocks_the_same_lot(): void
    {
        $body = ['lines' => [['sale_line_id' => $this->sale['lines'][0]['id'], 'quantity' => 1]]];

        $this->postJson('/api/v1/sales/'.$this->sale['id'].'/returns/quote', $body)
            ->assertOk()
            ->assertJsonPath('total_amount', 340000)
            ->assertJsonPath('debt_offset_amount', 340000)
            ->assertJsonPath('cash_refund_amount', 0)
            ->assertJsonPath('debt_after', 18575000);

        $this->postJson('/api/v1/sales/'.$this->sale['id'].'/returns', $body)
            ->assertCreated()
            ->assertJsonPath('data.debt_offset_amount', 340000)
            ->assertJsonPath('data.cash_refund_amount', 0)
            ->assertJsonPath('sale.has_returns', true)
            ->assertJsonPath('sale.can_edit', false)
            ->assertJsonPath('sale.lines.0.returnable_quantity', 1);

        $this->assertSame(60000, $this->remaining('Cà tím'));
        $this->assertSame(18575000, $this->customer->refresh()->debt_balance);

        // Đơn đã có trả hàng thì không sửa được nữa.
        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => $this->lines(['Cà tím' => 2, 'Su su' => 5, 'Bắp cải' => 30]),
        ])->assertStatus(409)->assertJsonPath('code', 'SALE_HAS_RETURNS');

        // Không trả quá số đã mua trừ phần đã trả.
        $this->postJson('/api/v1/sales/'.$this->sale['id'].'/returns', [
            'lines' => [['sale_line_id' => $this->sale['lines'][0]['id'], 'quantity' => 2]],
        ])->assertStatus(422)->assertJsonPath('code', 'RETURN_EXCEEDS_SOLD');
    }

    public function test_return_on_a_fully_paid_order_refunds_cash_and_leaves_debt_alone(): void
    {
        $paid = $this->postJson('/api/v1/sales', [
            'customer_id' => $this->customer->id,
            'cash_given' => 240000,
            'lines' => [['lot_id' => $this->lots['Bắp cải']->id, 'quantity' => 20, 'unit_price' => 12000]],
        ])->assertCreated()->json('data');

        $this->postJson('/api/v1/sales/'.$paid['id'].'/returns', [
            'lines' => [['sale_line_id' => $paid['lines'][0]['id'], 'quantity' => 5]],
        ])->assertCreated()
            ->assertJsonPath('data.total_amount', 60000)
            ->assertJsonPath('data.debt_offset_amount', 0)
            ->assertJsonPath('data.cash_refund_amount', 60000);

        $this->assertSame(18915000, $this->customer->refresh()->debt_balance);

        // Hàng trả và tiền trả lại tính vào ca đang mở.
        $this->getJson('/api/v1/shifts/current')
            ->assertOk()
            ->assertJsonPath('stats.revenue', 1515000 + 240000 - 60000)
            ->assertJsonPath('stats.cash_refunded', 60000)
            ->assertJsonPath('stats.collected', 1000000 + 240000 - 60000);
    }

    public function test_return_needs_at_least_one_quantity(): void
    {
        $this->postJson('/api/v1/sales/'.$this->sale['id'].'/returns', [
            'lines' => [['sale_line_id' => $this->sale['lines'][0]['id'], 'quantity' => 0]],
        ])->assertStatus(422)->assertJsonPath('code', 'RETURN_EMPTY');
    }
}
