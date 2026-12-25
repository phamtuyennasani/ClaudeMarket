<?php

namespace Tests\Feature\Crm;

use App\Models\StockAdjustment;
use App\Services\Crm\PayableService;
use App\Services\Crm\ReceiptAdminService;
use Inertia\Testing\AssertableInertia;

/**
 * T06 Tồn kho, N01 chi tiết lô, thẻ Tồn đã chốt, T07 Điều chỉnh tồn qua trình duyệt.
 */
class StockPagesTest extends CrmWebTestCase
{
    public function test_stock_is_grouped_by_stall_and_product(): void
    {
        $this->sell();

        $this->signIn($this->admin)->get('/stock')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/stock/Index')
            ->has('groups', 3)
            ->where('summary', [
                'lots_count' => 3, 'stalls_count' => 1, 'products_count' => 3,
                'aging_lots_count' => 1, 'aging_top' => ['stall' => 'Sạp A1', 'count' => 1],
                'totals' => [['unit' => 'kg', 'qty' => 222]],
                // Thương lái thấy giá vốn; ba lô có sẵn chưa nhập giá vốn nên chưa có giá trị.
                'cost_value' => 0, 'missing_cost_count' => 3,
            ])
            ->where('groups.0.stall.code', 'A1')
            ->where('groups.0.product_name', 'Cà tím')
            // 4 thùng 20 kg, đã bán 2 thùng.
            ->where('groups.0.remaining_qty', 40)
            ->where('groups.0.aging_lots_count', 1)
            ->where('groups.0.lots.0.remaining_units', 2)
            ->where('groups.0.lots.0.sold_units', 2)
            ->where('groups.0.lots.0.sold_amount', 680000)
            ->where('groups.0.lots.0.default_sale_price', 340000)
            ->where('groups.0.lots.0.bao_price', 295000)
            // 2 thùng bán 680.000đ, giá cho lái 295.000đ một thùng.
            ->where('groups.0.lots.0.stall_profit', 90000)
            ->where('groups.0.lots.0.cost_price', null)
            ->where('lot', null));

        $this->get('/stock?aging=1')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('groups', 1)
            ->where('filters.aging', true));
        $this->get('/stock?q=su+su')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('groups', 1)
            ->where('groups.0.product_name', 'Su su'));
        $this->get('/stock?product_id='.$this->products['Bắp cải']->id)->assertInertia(fn (AssertableInertia $page) => $page->has('groups', 1));
    }

    public function test_lot_detail_shows_movements_and_what_the_user_may_do(): void
    {
        $this->sell();
        $lot = $this->lots['Cà tím'];

        $this->signIn($this->admin)->get('/stock?lot='.$lot->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lot.id', $lot->id)
            ->where('lot.product_name', 'Cà tím')
            ->where('lot.remaining_units', 2)
            ->where('lot.movements.0.type', 'sale')
            ->where('lot.movements.0.qty', -40)
            ->where('lot.movements.0.balance_after', 40)
            ->where('lot.movements.0.user', 'Trần Thị Mai')
            ->where('lot.can', ['change_default_price' => true, 'adjust' => true, 'repack' => true]));

        $this->signIn($this->makeWholesale('viewer'))->get('/stock?lot='.$lot->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lot.can', ['change_default_price' => false, 'adjust' => false, 'repack' => false])
            ->missing('lot.cost_price')
            ->missing('lot.hub_profit'));
    }

    public function test_stock_stays_inside_scope_and_hides_cost_price(): void
    {
        $receipt = $this->receivedReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000, 60000]]);
        $lotB = $this->lotOf($receipt, 'Su su');
        $user = $this->makeWholesale('warehouse', [$this->stallB]);

        $response = $this->signIn($user)->get('/stock')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->has('groups', 1)
            ->where('groups.0.stall.code', 'A2')
            ->where('groups.0.lots.0.id', $lotB->id)
            ->where('groups.0.lots.0.bao_price', 80000)
            ->missing('groups.0.lots.0.cost_price')
            ->missing('groups.0.lots.0.hub_profit'));
        $this->assertStringNotContainsString('60000', (string) json_encode($response->inertiaProps('groups')));

        $this->get('/stock?lot='.$this->lots['Cà tím']->id)->assertNotFound();
        $this->get('/stock?stall_id='.$this->stall->id)->assertNotFound();

        // Thương lái thấy giá vốn và lợi nhuận thương lái của lô: 5 bịch, giá cho lái 80.000đ, giá vốn 60.000đ.
        $this->signIn($this->admin)->get('/stock?stall_id='.$this->stallB->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('groups.0.lots.0.cost_price', 60000)
            ->where('groups.0.lots.0.hub_profit', 100000));
    }

    public function test_changing_the_default_price_notifies_the_stall(): void
    {
        $lot = $this->lots['Su su'];

        $this->signIn($this->admin)->act('put', '/stock/lots/'.$lot->id.'/default-price', ['default_sale_price' => 99000])
            ->assertRedirect('/')
            ->assertSessionHas('success', 'Đã đổi giá bán mặc định và báo cho vựa.');

        $this->assertSame(99000, $lot->refresh()->default_sale_price);
        $this->assertSame(1, $this->notified($this->staff, 'lot.default_price_changed'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'lot.default_price_changed', 'user_id' => $this->admin->id, 'before_text' => '95.000đ', 'after_text' => '99.000đ']);

        // Gửi lại đúng giá đang có: không ghi nhật ký, không báo vựa lần nữa.
        $this->act('put', '/stock/lots/'.$lot->id.'/default-price', ['default_sale_price' => 99000])->assertSessionHas('success', 'Giá bán mặc định không đổi.');
        $this->assertSame(1, $this->notified($this->staff, 'lot.default_price_changed'));

        $this->act('put', '/stock/lots/'.$lot->id.'/default-price', ['default_sale_price' => 0])->assertSessionHasErrors('default_sale_price');
    }

    public function test_default_price_needs_act_permission_and_scope(): void
    {
        $lot = $this->lots['Su su'];

        $this->signIn($this->makeWholesale('viewer'))->act('put', '/stock/lots/'.$lot->id.'/default-price', ['default_sale_price' => 99000])->assertForbidden();
        $this->signIn($this->makeWholesale('warehouse', [$this->stallB]))
            ->act('put', '/stock/lots/'.$lot->id.'/default-price', ['default_sale_price' => 99000])->assertNotFound();

        $this->assertSame(95000, $lot->refresh()->default_sale_price);
        $this->assertSame(0, $this->notified($this->staff, 'lot.default_price_changed'));
    }

    public function test_closed_stock_tab_shows_counts_of_the_latest_closed_day(): void
    {
        $this->at('2026-12-09 06:30');
        $this->closeShift($this->stall);

        $this->signIn($this->admin)->get('/stock/closed')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/stock/Closed')
            ->where('date', '2026-12-08')
            ->has('shifts', 1)
            ->where('shifts.0.shift.stall.code', 'A1')
            ->where('shifts.0.shift.closed_by', 'Trần Thị Mai')
            ->has('shifts.0.lines', 3)
            ->where('shifts.0.lines.0.product_name', 'Cà tím')
            ->where('shifts.0.lines.0.book_qty', 80)
            ->where('shifts.0.lines.0.counted_qty', 80)
            ->where('shifts.0.lines.0.shrink_qty', 0));

        $this->get('/stock/closed?date=2026-12-01')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('date', '2026-12-01')
            ->where('shifts', []));

        $this->signIn($this->makeWholesale('viewer', [$this->stallB]))->get('/stock/closed')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('date', null)
            ->where('shifts', []));
    }

    public function test_adjustment_is_created_and_listed(): void
    {
        $lot = $this->lots['Cà tím'];

        $this->signIn($this->admin)->act('post', '/adjustments', ['lot_id' => $lot->id, 'delta' => -1, 'note' => 'Dập hỏng một thùng'])
            ->assertRedirect('/')
            ->assertSessionHas('success');

        $this->assertSame(60000, $lot->refresh()->remaining_qty);

        $this->get('/adjustments')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/adjustments/Index')
            ->has('adjustments.data', 1)
            ->where('adjustments.data.0.product_name', 'Cà tím')
            ->where('adjustments.data.0.stall.code', 'A1')
            ->where('adjustments.data.0.before_qty', 80)
            ->where('adjustments.data.0.delta_qty', -20)
            ->where('adjustments.data.0.after_qty', 60)
            ->where('adjustments.data.0.note', 'Dập hỏng một thùng')
            ->where('adjustments.data.0.user', 'Thương lái')
            ->where('can_create', true)
            ->missing('lots'));

        $this->get('/adjustments?direction=up')->assertInertia(fn (AssertableInertia $page) => $page->has('adjustments.data', 0));
        $this->get('/adjustments?stall_id='.$this->stallB->id)->assertInertia(fn (AssertableInertia $page) => $page->has('adjustments.data', 0));
    }

    public function test_lots_of_a_completed_and_paid_receipt_only_change_the_stock(): void
    {
        $receipt = $this->receivedReceipt($this->stall, [['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000]]);
        $this->setPrices($receipt, ['Cà tím' => ['bao' => 300000, 'cost' => 250000]]);
        app(ReceiptAdminService::class)->complete($this->admin, $receipt);
        $lot = $this->lotOf($receipt, 'Cà tím');
        $this->signIn($this->admin);
        $option = fn (AssertableInertia $page) => collect($page->toArray()['props']['lots'])->firstWhere('id', $lot->id);

        // Chưa trả: hộp có lô này kèm giá để báo trước tiền đổi bao nhiêu, và cho chọn cách tính.
        $this->get('/adjustments')->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly('lots', function (AssertableInertia $reload) use ($option) {
            $this->assertEquals(
                ['receipt_completed' => true, 'payable_paid' => false, 'supplier_name' => 'Vườn rau Đà Lạt', 'net_received_units' => 10, 'cost_price' => 250000, 'bao_price' => 300000],
                array_intersect_key($option($reload), array_flip(['receipt_completed', 'payable_paid', 'supplier_name', 'net_received_units', 'cost_price', 'bao_price'])),
            );
        }));
        $this->act('post', '/adjustments', ['lot_id' => $lot->id, 'delta' => -1, 'note' => 'Thử', 'mode' => 'khac'])->assertSessionHasErrors('mode');

        app(PayableService::class)->markPaid($this->admin, [['receipt_id' => $receipt->id, 'supplier_id' => $this->suppliers['Đà Lạt']->id]], '2026-12-08', null);
        $this->get('/adjustments')->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly('lots', fn (AssertableInertia $reload) => $this->assertTrue($option($reload)['payable_paid'])));

        $this->act('post', '/adjustments', ['lot_id' => $lot->id, 'delta' => -2, 'note' => 'Đếm lại thiếu', 'mode' => 'supplier'])
            ->assertSessionHas('error', 'Khoản nhà cung cấp của lô này đã đánh dấu trả nên chỉ đổi được tồn. Chọn Chỉ đổi tồn, hoặc bỏ đánh dấu trước.');
        $this->act('post', '/adjustments', ['lot_id' => $lot->id, 'delta' => -2, 'note' => 'Đếm lại thiếu', 'mode' => 'stock'])
            ->assertSessionHas('success', 'Đã điều chỉnh tồn. Tiền nhà cung cấp và lợi nhuận thương lái giữ nguyên.');
        $this->assertSame(160000, $lot->refresh()->remaining_qty);

        $this->get('/adjustments')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('adjustments.data.0.mode', 'stock')
            ->where('adjustments.data.0.mode_label', 'Chỉ đổi tồn'));
        // Chi tiết lô tách phần chỉ đổi tồn khỏi thực nhận và hao hụt, nút Điều chỉnh vẫn có.
        $this->get('/stock?lot='.$lot->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lot.adjusted_qty', 0)
            ->where('lot.stock_only_qty', -40)
            ->where('lot.net_received_qty', 200)
            ->where('lot.shrink_qty', 0)
            ->where('lot.can.adjust', true));
        // Lịch sử của phiếu có lần điều chỉnh, tiền đã trả giữ nguyên.
        $this->get('/receipts/'.$receipt->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('history.0.text', 'Điều chỉnh tồn Cà tím, chỉ đổi tồn')
            ->where('history.0.kind', 'qty')
            ->where('history.0.before', '10 thùng')
            ->where('history.0.after', '8 thùng, chỉ đổi tồn. Lý do: Đếm lại thiếu')
            ->where('payables.0.amount', 2500000)
            ->where('receipt.hub_profit.profit', 500000));
    }

    public function test_adjustment_options_hide_prices_without_cost_permission(): void
    {
        $this->signIn($this->makeWholesale('warehouse', levels: ['adjustments' => 2]))->get('/adjustments')
            ->assertInertia(fn (AssertableInertia $page) => $page->reloadOnly('lots', fn (AssertableInertia $reload) => $reload
                ->missing('lots.0.cost_price')
                ->missing('lots.0.bao_price')));
    }

    public function test_adjustment_rules_come_back_as_messages(): void
    {
        $lot = $this->lots['Cà tím'];
        $this->signIn($this->admin);

        // Ghi chú là bắt buộc, số chênh phải khác 0.
        $this->act('post', '/adjustments', ['lot_id' => $lot->id, 'delta' => -1])->assertSessionHasErrors(['note' => 'Nhập ghi chú.']);
        $this->act('post', '/adjustments', ['lot_id' => $lot->id, 'delta' => 0, 'note' => 'Thử'])->assertSessionHasErrors('delta');

        // Không giảm quá số đang tồn: lỗi nghiệp vụ quay về trang kèm thông báo.
        $this->act('post', '/adjustments', ['lot_id' => $lot->id, 'delta' => -9, 'note' => 'Giảm quá tay'])
            ->assertRedirect('/')
            ->assertSessionHas('error', 'Điều chỉnh giảm không được làm tồn của lô xuống dưới 0.');

        $this->assertSame(0, StockAdjustment::query()->count());
        $this->assertSame(80000, $lot->refresh()->remaining_qty);
    }

    public function test_adjustment_needs_act_permission_and_scope(): void
    {
        $lot = $this->lots['Cà tím'];
        $payload = ['lot_id' => $lot->id, 'delta' => 1, 'note' => 'Đếm lại thấy dư'];

        // Thủ kho chỉ được xem Điều chỉnh tồn.
        $this->signIn($this->makeWholesale('warehouse'))->get('/adjustments')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('can_create', false));
        $this->act('post', '/adjustments', $payload)->assertForbidden();

        $this->signIn($this->makeWholesale('warehouse', [$this->stallB], ['adjustments' => 2]))->act('post', '/adjustments', $payload)->assertNotFound();
        $this->signIn($this->makeWholesale('viewer', levels: ['adjustments' => 0]))->get('/adjustments')->assertForbidden();

        $this->assertSame(0, StockAdjustment::query()->count());
    }
}
