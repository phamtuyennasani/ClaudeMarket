<?php

namespace Tests\Feature\Api;

use App\Models\ActivityLog;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\StockMovement;
use Illuminate\Support\Facades\Date;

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

    public function test_quoting_an_edit_returns_the_same_numbers_as_saving_and_writes_nothing(): void
    {
        $logs = fn (): int => ActivityLog::query()->count();
        $logsBefore = $logs();
        $body = ['lines' => $this->lines(['Cà tím' => 1])];

        // Giảm còn một thùng Cà tím: giảm 1.175.000đ, khách còn nợ nên cả phần giảm cấn vào nợ.
        $this->postJson('/api/v1/sales/'.$this->sale['id'].'/quote', $body)->assertOk()
            ->assertExactJson([
                'total_before' => 1515000,
                'total_amount' => 340000,
                'paid_amount' => 340000,
                'debt_amount' => 0,
                'payment_status' => 'paid',
                'payment_status_label' => 'Trả đủ',
                'cash_refund_amount' => 0,
                'debt_offset_amount' => 1175000,
                'change_amount' => 0,
                'debt_change' => -1175000,
                'debt_before' => 18915000,
                'debt_after' => 17740000,
            ]);

        // Không ghi gì: đơn, nợ, tồn, sổ nợ và nhật ký giữ nguyên.
        $sale = Sale::query()->findOrFail($this->sale['id']);
        $this->assertSame([1515000, 1000000, 515000], [$sale->total_amount, $sale->paid_amount, $sale->debt_amount]);
        $this->assertNull($sale->edited_at);
        $this->assertSame(3, $sale->lines()->count());
        $this->assertSame(18915000, $this->customer->refresh()->debt_balance);
        $this->assertSame(40000, $this->remaining('Cà tím'));
        $this->assertDatabaseMissing('debt_collections', ['sale_id' => $this->sale['id']]);
        $this->assertSame($logsBefore, $logs());

        // Lỗi nghiệp vụ báo ngay ở lúc tính thử, giống lúc lưu: đơn tăng lên 1.705.000đ, khách đã trả
        // 1.000.000đ nên chỉ còn thiếu 705.000đ, đưa thêm 800.000đ là quá.
        $this->postJson('/api/v1/sales/'.$this->sale['id'].'/quote', [
            'lines' => $this->lines(['Cà tím' => 2, 'Su su' => 7, 'Bắp cải' => 30]),
            'extra_cash' => 800000,
        ])->assertStatus(422)->assertJsonPath('code', 'EXTRA_CASH_TOO_MUCH');
        $this->postJson('/api/v1/sales/999999/quote', $body)->assertNotFound()->assertJsonPath('code', 'SALE_NOT_FOUND');

        // Lưu thật ra đúng các số đã tính thử.
        $this->putJson('/api/v1/sales/'.$this->sale['id'], $body)->assertOk()
            ->assertJsonPath('data.total_amount', 340000)
            ->assertJsonPath('debt_offset_amount', 1175000)
            ->assertJsonPath('debt_after', 17740000);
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

    public function test_decreasing_offsets_the_customers_total_debt_like_a_return(): void
    {
        // Bỏ Bắp cải (360.000đ): cấn vào nợ, nợ của đơn 515.000đ còn 155.000đ, chưa phải trả lại tiền.
        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => $this->lines(['Cà tím' => 2, 'Su su' => 5]),
        ])->assertOk()
            ->assertJsonPath('data.total_amount', 1155000)
            ->assertJsonPath('data.debt_amount', 155000)
            ->assertJsonPath('cash_refund_amount', 0)
            ->assertJsonPath('debt_offset_amount', 360000)
            ->assertJsonPath('debt_after', 18555000)
            ->assertJsonCount(2, 'data.lines');

        $this->assertSame(142000, $this->remaining('Bắp cải'));

        // Giảm tiếp còn một thùng Cà tím (340.000đ), tức giảm 815.000đ. Khách còn nợ cũ 18.400.000đ
        // nên cả 815.000đ cấn vào nợ, không trả lại tiền: 155.000đ là nợ của đơn, 660.000đ còn lại
        // là tiền khách đã trả cho đơn, nay chuyển sang trả nợ cũ.
        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => $this->lines(['Cà tím' => 1]),
        ])->assertOk()
            ->assertJsonPath('data.total_amount', 340000)
            ->assertJsonPath('data.paid_amount', 340000)
            ->assertJsonPath('data.debt_amount', 0)
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('cash_refund_amount', 0)
            ->assertJsonPath('debt_offset_amount', 815000)
            ->assertJsonPath('debt_change', -815000)
            ->assertJsonPath('debt_after', 17740000);

        $this->assertDatabaseMissing('debt_entries', ['sale_id' => $this->sale['id'], 'type' => 'sale']);
        $this->assertDatabaseHas('debt_collections', ['sale_id' => $this->sale['id'], 'amount' => 660000]);
        $this->assertDatabaseHas('debt_entries', ['sale_id' => $this->sale['id'], 'type' => 'collection', 'amount' => -660000, 'balance_after' => 17740000]);
        $this->assertSame(17740000, $this->customer->refresh()->debt_balance);
        $this->assertSame(60000, $this->remaining('Cà tím'));
        $this->assertSame(120000, $this->remaining('Su su'));

        // Vựa vẫn giữ đúng 1.000.000đ khách đưa: 340.000đ của đơn và 660.000đ trả nợ cũ.
        $this->getJson('/api/v1/shifts/current')->assertOk()
            ->assertJsonPath('stats.collected', 1000000)
            ->assertJsonPath('stats.debt_collected', 660000);
    }

    public function test_decreasing_with_no_other_debt_clears_the_orders_debt_then_refunds_cash(): void
    {
        // Ví dụ của plan 6.4: khách chỉ nợ đúng đơn này.
        $buyer = $this->makeCustomer($this->stall, 'Khách mới');
        $sale = $this->postJson('/api/v1/sales', $this->designOrder(1000000, $buyer->id))->assertCreated()->json('data');
        $caTim = collect($sale['lines'])->firstWhere('product_name', 'Cà tím');

        // Giảm 1.175.000đ: cấn hết 515.000đ nợ, còn 660.000đ trả lại tiền.
        $this->putJson('/api/v1/sales/'.$sale['id'], [
            'lines' => [['id' => $caTim['id'], 'quantity' => 1]],
        ])->assertOk()
            ->assertJsonPath('data.total_amount', 340000)
            ->assertJsonPath('data.paid_amount', 340000)
            ->assertJsonPath('data.debt_amount', 0)
            ->assertJsonPath('cash_refund_amount', 660000)
            ->assertJsonPath('debt_offset_amount', 515000)
            ->assertJsonPath('debt_after', 0);

        $this->assertDatabaseMissing('debt_collections', ['sale_id' => $sale['id']]);
    }

    public function test_decreasing_a_fully_paid_order_refunds_cash_and_leaves_other_debt_alone(): void
    {
        $sale = $this->postJson('/api/v1/sales', $this->designOrder(1515000))->assertCreated()->json('data');
        $caTim = collect($sale['lines'])->firstWhere('product_name', 'Cà tím');

        $this->putJson('/api/v1/sales/'.$sale['id'], [
            'lines' => [['id' => $caTim['id'], 'quantity' => 1]],
        ])->assertOk()
            ->assertJsonPath('cash_refund_amount', 1175000)
            ->assertJsonPath('debt_offset_amount', 0)
            ->assertJsonPath('debt_change', 0)
            // Nợ 18.915.000đ có từ trước (nợ cũ và đơn mẫu ở setUp) để nguyên.
            ->assertJsonPath('debt_after', 18915000);
    }

    public function test_editing_can_add_a_line_from_another_lot(): void
    {
        $older = $this->makeLot($this->stall, 'Bắp cải', 'Ký', 40, 11000, '2026-12-05 20:00', 9000);

        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => [
                ...$this->lines(['Cà tím' => 2, 'Su su' => 5, 'Bắp cải' => 30]),
                ['lot_id' => $older->id, 'quantity' => 10, 'unit_price' => 11000],
                ['lot_id' => $this->lots['Cà tím']->id, 'by_base_unit' => true, 'quantity' => 5, 'unit_price' => 17000],
            ],
        ])->assertOk()
            ->assertJsonCount(5, 'data.lines')
            ->assertJsonPath('data.total_amount', 1515000 + 110000 + 85000)
            ->assertJsonPath('data.debt_amount', 515000 + 195000)
            ->assertJsonPath('data.lines.3.lot_id', $older->id)
            ->assertJsonPath('data.lines.3.amount', 110000)
            ->assertJsonPath('data.lines.4.unit_name', 'kg')
            ->assertJsonPath('data.lines.4.base_qty', 5)
            ->assertJsonPath('debt_change', 195000)
            ->assertJsonPath('debt_after', 19110000);

        $this->assertSame(30000, $older->refresh()->remaining_qty);
        $this->assertSame(35000, $this->remaining('Cà tím'));
        $this->assertSame(-10000, StockMovement::query()->where('lot_id', $older->id)->where('type', 'sale_edit')->sole()->qty);
    }

    public function test_a_new_line_needs_a_lot_of_this_stall_with_enough_stock(): void
    {
        // Dòng mới thiếu lô hoặc thiếu giá.
        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => [...$this->lines(['Cà tím' => 2, 'Su su' => 5, 'Bắp cải' => 30]), ['quantity' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors(['lines.3.lot_id', 'lines.3.unit_price']);

        // Lô không đủ hàng: Cà tím chỉ còn 2 thùng sau đơn mẫu.
        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => [
                ...$this->lines(['Cà tím' => 2, 'Su su' => 5, 'Bắp cải' => 30]),
                ['lot_id' => $this->lots['Cà tím']->id, 'quantity' => 3, 'unit_price' => 340000],
            ],
        ])->assertStatus(409)->assertJsonPath('code', 'LOT_INSUFFICIENT');

        // Bỏ bớt ở dòng cũ thì dòng mới lấy được phần vừa trả về lô.
        $this->putJson('/api/v1/sales/'.$this->sale['id'], [
            'lines' => [
                ...$this->lines(['Cà tím' => 1, 'Su su' => 5, 'Bắp cải' => 30]),
                ['lot_id' => $this->lots['Cà tím']->id, 'quantity' => 3, 'unit_price' => 330000],
            ],
        ])->assertOk()->assertJsonCount(4, 'data.lines');

        $this->assertSame(0, $this->remaining('Cà tím'));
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

    /** Khách mang hàng trả lại sau một hai ngày: đơn của ca đã chốt không sửa được nhưng vẫn ghi trả hàng được. */
    public function test_goods_of_a_closed_shift_can_still_be_returned_into_the_open_shift(): void
    {
        $this->closeShiftCleanly();
        $closed = Shift::query()->where('status', 'closed')->sole();
        $before = [$closed->orders_count, $closed->revenue, $closed->collected, $closed->shrink_qty];

        // Thêm một ngày nữa mới có khách trả.
        Date::setTestNow(now()->addDay());

        $this->getJson('/api/v1/sales/'.$this->sale['id'])->assertOk()
            ->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.can_return', true);

        $this->postJson('/api/v1/sales/'.$this->sale['id'].'/returns', [
            'lines' => [['sale_line_id' => $this->sale['lines'][0]['id'], 'quantity' => 1]],
        ])->assertCreated()->assertJsonPath('data.debt_offset_amount', 340000);

        // Hàng về đúng lô cũ, nợ giảm ngay.
        $this->assertSame(60000, $this->remaining('Cà tím'));
        $this->assertSame(18575000, $this->customer->refresh()->debt_balance);

        // Lần trả thuộc ca đang mở; số đã chốt của ca cũ giữ nguyên.
        $open = Shift::query()->where('stall_id', $this->stall->id)->where('status', 'open')->sole();
        $this->assertSame($open->id, SaleReturn::query()->sole()->shift_id);
        $closed->refresh();
        $this->assertSame($before, [$closed->orders_count, $closed->revenue, $closed->collected, $closed->shrink_qty]);
        $this->getJson('/api/v1/shifts/current')->assertOk()->assertJsonPath('stats.revenue', -340000);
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

    public function test_an_app_screen_opened_before_another_edit_cannot_overwrite_it(): void
    {
        $this->assertSame(0, $this->sale['revision']);
        $url = '/api/v1/sales/'.$this->sale['id'];

        // Máy khác (hoặc thương lái trên CRM) sửa trước: Su su còn 3 và thêm một thùng Cà tím.
        $lines = $this->lines(['Cà tím' => 2, 'Su su' => 3, 'Bắp cải' => 30]);
        $lines[] = ['lot_id' => $this->lots['Cà tím']->id, 'quantity' => 1, 'unit_price' => 340000];
        $this->putJson($url, ['lines' => $lines, 'revision' => 0])->assertOk()->assertJsonPath('data.revision', 1);

        // Máy này vẫn giữ bản cũ: không lưu, cả lúc tính thử.
        $old = ['lines' => $this->lines(['Cà tím' => 2, 'Su su' => 5, 'Bắp cải' => 31]), 'revision' => 0];
        $this->putJson($url, $old)->assertConflict()->assertJsonPath('code', 'SALE_CHANGED')->assertJsonPath('meta.revision', 1);
        $this->postJson($url.'/quote', $old)->assertConflict()->assertJsonPath('code', 'SALE_CHANGED');
        $this->assertSame(4, Sale::query()->findOrFail($this->sale['id'])->lines()->count());

        // Vựa tự sửa trên app thì không tự báo cho mình; app bản cũ không gửi revision vẫn sửa được.
        $this->assertDatabaseCount('notifications', 0);
        $this->putJson($url, ['lines' => $this->lines(['Cà tím' => 1])])->assertOk()->assertJsonPath('data.revision', 2);
    }

    public function test_cash_given_back_on_a_transfer_order_is_not_taken_from_the_transfers(): void
    {
        $order = $this->designOrder(1515000);
        $order['customer_id'] = null;
        $order['payment_method'] = 'transfer';
        $order['lines'] = [['lot_id' => $this->lots['Su su']->id, 'quantity' => 5, 'unit_price' => 95000]];
        $order['cash_given'] = 475000;
        $sale = $this->postJson('/api/v1/sales', $order)->assertCreated()->json('data');
        $url = '/api/v1/sales/'.$sale['id'];
        $money = function (): array {
            $s = $this->getJson('/api/v1/sales')->assertOk()->json('summary');
            $r = $this->getJson('/api/v1/reports/summary?range=shift')->assertOk()->json('summary');
            $this->assertSame([$s['cash_collected'], $s['transfer_collected']], [$r['cash_collected'], $r['transfer_collected']]);

            return [$s['collected'], $s['cash_collected'], $s['transfer_collected']];
        };
        // Đơn đầu của ca trả 1.000.000đ tiền mặt.
        $this->assertSame([1475000, 1000000, 475000], $money());

        // Bớt 2 bịch, trả lại khách 190.000đ tiền mặt: ngân hàng vẫn giữ đủ 475.000đ.
        $edit = fn (int $qty, int $extra = 0) => $this->putJson($url, ['lines' => [['id' => $sale['lines'][0]['id'], 'quantity' => $qty]], 'extra_cash' => $extra])->assertOk();
        $edit(3)->assertJsonPath('cash_refund_amount', 190000);
        $this->assertSame([1285000, 810000, 475000], $money());

        // Lấy lại đúng 2 bịch: khách đưa lại số vừa nhận, tiền về như ban đầu.
        $edit(5, 190000)->assertJsonPath('data.cash_given', 475000);
        $this->assertSame([1475000, 1000000, 475000], $money());

        // Lấy thêm nữa thì phần thu thêm theo hình thức của đơn.
        $edit(6, 95000)->assertJsonPath('data.cash_given', 570000);
        $this->assertSame([1570000, 1000000, 570000], $money());
    }
}
