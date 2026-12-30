<?php

namespace Tests\Feature\Crm;

use App\Models\ActivityLog;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\User;
use App\Services\MetricsService;
use App\Services\SaleService;
use App\Services\ShiftService;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Testing\AssertableInertia;

/** Thương lái sửa đơn (ca còn mở) và ghi khách trả hàng (mọi ca) trên trang Đơn bán. */
class SaleEditTest extends CrmWebTestCase
{
    /**
     * Các dòng đang có của đơn theo tên sản phẩm => số lượng mới; tên không nêu thì giữ nguyên.
     *
     * @param  array<string, int|float>  $quantities
     * @return array<int, array<string, mixed>>
     */
    private function lines(Sale $sale, array $quantities = []): array
    {
        return $sale->lines()->with('product')->get()->map(fn ($l): array => [
            'id' => $l->id,
            'quantity' => $quantities[$l->product->name] ?? $l->quantity / 1000,
            'unit_price' => $l->unit_price,
        ])->all();
    }

    /** @return array<int, DatabaseNotification> */
    private function notices(User $user, string $kind): array
    {
        return $user->notifications()->get()->filter(fn ($n): bool => $n->data['kind'] === $kind)->values()->all();
    }

    public function test_owner_adds_a_product_and_reduces_another_and_the_stall_is_told(): void
    {
        $sale = $this->sell();
        $this->signIn($this->admin);

        $lines = $this->lines($sale, ['Su su' => 3]);
        $lines[] = ['lot_id' => $this->lots['Cà tím']->id, 'quantity' => 1, 'unit_price' => 340000];
        $body = ['lines' => $lines, 'revision' => 0];

        // Tính thử: 1.515.000 − 190.000 + 340.000, phần tăng 150.000đ ghi vào nợ. Không lưu và không báo vựa.
        $this->postJson("/sales/{$sale->id}/quote", $body)->assertOk()
            ->assertJson(['total_before' => 1515000, 'total_amount' => 1665000, 'debt_change' => 150000, 'cash_refund' => 0]);
        $this->assertSame(1515000, $sale->refresh()->total_amount);
        $this->assertSame([], $this->notices($this->staff, 'sale.updated'));

        $this->act('put', "/sales/{$sale->id}", $body + ['reason' => 'Vựa ghi sót một thùng cà tím'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Đã sửa đơn '.$sale->code.'.');

        $sale->refresh();
        $this->assertSame([1665000, 1000000, 665000, 1], [$sale->total_amount, $sale->paid_amount, $sale->debt_amount, $sale->revision]);
        $this->assertSame(20000, $this->remaining('Cà tím'));
        $this->assertSame(90000, $this->remaining('Su su'));
        $this->assertSame(19065000, $this->customer->refresh()->debt_balance);

        // Vựa biết món nào đổi, tiền nợ đổi ra sao và lý do; bấm vào mở đơn.
        [$notice] = $this->notices($this->staff, 'sale.updated');
        $this->assertSame('Thương lái sửa đơn '.$sale->code, $notice->data['title']);
        $this->assertSame(
            'Quán cơm Út Mười: Su su từ 5 thành 3 bịch; thêm 1 thùng Cà tím. Tổng 1.515.000đ thành 1.665.000đ. Nợ của khách tăng 150.000đ. Lý do: Vựa ghi sót một thùng cà tím.',
            $notice->data['body'],
        );
        $this->assertSame($sale->id, $notice->data['data']['sale_id']);
        $this->assertSame([], $this->notices($this->staffB, 'sale.updated'));

        // Lịch sử đơn trên CRM ghi từng món, người sửa và lý do.
        $this->get("/sales?sale={$sale->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sale.can_edit', true)
            ->where('sale.can_return', true)
            ->where('sale.revision', 1)
            ->where('sale.edits.0.user_name', 'Thương lái')
            ->where('sale.edits.0.reason', 'Vựa ghi sót một thùng cà tím')
            ->has('sale.edits.0.line_changes', 2)
            ->where('sale.edits.0.line_changes.0.product_name', 'Su su')
            ->where('sale.edits.0.line_changes.0.quantity_before', 5)
            ->where('sale.edits.0.line_changes.0.quantity_after', 3)
            ->where('sale.edits.0.line_changes.1.quantity_before', null)
            ->where('sale.edits.0.line_changes.1.quantity_after', 1));
        $this->assertStringEndsWith('Lý do: Vựa ghi sót một thùng cà tím', (string) ActivityLog::query()->where('action', 'sale.updated')->value('after_text'));
    }

    public function test_money_of_an_edit_goes_into_the_open_shift_of_the_stall(): void
    {
        $order = $this->designOrder(1515000);
        $order['customer_id'] = null;
        $sale = app(SaleService::class)->create($this->stall, $this->staff, $order);
        $collected = fn (): int => app(MetricsService::class)->forShift(Shift::query()->firstOrFail())['collected'];
        $this->signIn($this->admin);

        // Khách lẻ: đơn tăng thì phải thu đủ phần tăng, thiếu thì không lưu.
        $body = ['lines' => $this->lines($sale, ['Su su' => 7]), 'revision' => 0, 'reason' => 'Khách lấy thêm'];
        $this->act('put', "/sales/{$sale->id}", $body)->assertSessionHasErrors('domain');
        $this->act('put', "/sales/{$sale->id}", $body + ['extra_cash' => 190000])
            ->assertSessionHas('success', 'Đã sửa đơn '.$sale->code.'. Vựa thu thêm của khách 190.000đ.');
        $this->assertSame(1705000, $collected());

        $this->act('put', "/sales/{$sale->id}", ['lines' => $this->lines($sale, ['Su su' => 6]), 'revision' => 1, 'reason' => 'Trả một bịch'])
            ->assertSessionHas('success', 'Đã sửa đơn '.$sale->code.'. Vựa trả lại khách 95.000đ.');
        $this->assertSame(1610000, $collected());
        $bodies = implode(' ', array_map(fn ($n): string => $n->data['body'], $this->notices($this->staff, 'sale.updated')));
        $this->assertStringContainsString('Thu thêm của khách 190.000đ, cộng vào tiền của ca', $bodies);
        $this->assertStringContainsString('Trả lại khách 95.000đ tiền mặt, trừ vào tiền của ca', $bodies);
    }

    public function test_an_edit_on_an_old_copy_never_overwrites_the_newer_one(): void
    {
        $sale = $this->sell();
        $old = $this->lines($sale);
        $this->signIn($this->admin);

        $this->act('put', "/sales/{$sale->id}", ['lines' => $this->lines($sale, ['Su su' => 3]), 'revision' => 0, 'reason' => 'Đếm lại'])->assertSessionHasNoErrors();

        $this->act('put', "/sales/{$sale->id}", ['lines' => $old, 'revision' => 0, 'reason' => 'Bản cũ'])->assertSessionHasErrors('domain');
        $this->postJson("/sales/{$sale->id}/quote", ['lines' => $old, 'revision' => 0])->assertConflict()->assertJsonPath('code', 'SALE_CHANGED');
        $this->assertSame(1325000, $sale->refresh()->total_amount);
    }

    public function test_reason_and_revision_are_required(): void
    {
        $sale = $this->sell();
        $this->signIn($this->admin);

        $this->act('put', "/sales/{$sale->id}", ['lines' => $this->lines($sale, ['Su su' => 3])])->assertSessionHasErrors(['reason', 'revision']);
        $line = $sale->lines()->firstOrFail();
        $this->act('post', "/sales/{$sale->id}/returns", ['lines' => [['sale_line_id' => $line->id, 'quantity' => 1]]])
            ->assertSessionHasErrors(['note', 'expected_refund']);
        $this->assertSame(0, $sale->refresh()->revision);
        $this->assertSame(0, SaleReturn::query()->count());
    }

    public function test_an_order_of_a_closed_shift_cannot_be_edited_but_takes_returns_into_the_open_shift(): void
    {
        $order = $this->designOrder(1515000);
        $order['customer_id'] = null;
        $sale = app(SaleService::class)->create($this->stall, $this->staff, $order);
        $this->at('2026-12-09 06:10');
        $closed = $this->closeShift($this->stall);
        $this->signIn($this->admin);

        $this->get("/sales?sale={$sale->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sale.can_act', true)->where('sale.can_edit', false)->where('sale.can_return', true));
        $this->act('put', "/sales/{$sale->id}", ['lines' => $this->lines($sale, ['Su su' => 3]), 'revision' => 0, 'reason' => 'Sửa muộn'])
            ->assertSessionHasErrors('domain');

        $line = $sale->lines()->whereRelation('product', 'name', 'Su su')->firstOrFail();
        $lines = [['sale_line_id' => $line->id, 'quantity' => 2]];
        $this->postJson("/sales/{$sale->id}/returns/quote", ['lines' => $lines])->assertOk()
            ->assertExactJson(['total_amount' => 190000, 'debt_offset_amount' => 0, 'cash_refund_amount' => 190000, 'debt_before' => null, 'debt_after' => null, 'shift_label' => 'Ca ngày 09/12']);

        $this->act('post', "/sales/{$sale->id}/returns", ['lines' => $lines, 'note' => 'Su su dập', 'expected_refund' => 190000])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Đã ghi khách trả hàng đơn '.$sale->code.'. Vựa trả lại khách 190.000đ.');

        // Hàng về lô cũ, tiền trừ vào ca đang mở; số đã chốt của ca cũ giữ nguyên.
        $this->assertSame(90000, $this->remaining('Su su'));
        $this->assertSame(1515000, $closed->refresh()->collected);
        $this->assertSame(1515000, app(MetricsService::class)->forShift($closed)['collected']);
        $open = app(ShiftService::class)->current($this->stall);
        $this->assertSame(-190000, app(MetricsService::class)->forShift($open)['collected']);

        [$notice] = $this->notices($this->staff, 'sale.returned');
        $this->assertSame(
            'Khách lẻ: 2 bịch Su su, nhập lại kho. Trả lại khách 190.000đ tiền mặt, trừ vào tiền của ca ngày 09/12. Lý do: Su su dập.',
            $notice->data['body'],
        );
        $this->get("/sales?sale={$sale->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sale.returns.0.user_name', 'Thương lái')
            ->where('sale.returns.0.shift_label', 'Ca ngày 09/12')
            ->where('sale.returns.0.note', 'Su su dập'));
    }

    public function test_a_return_is_refused_when_the_refund_shown_is_no_longer_right(): void
    {
        $sale = $this->sell();
        $this->signIn($this->admin);
        $line = $sale->lines()->whereRelation('product', 'name', 'Su su')->firstOrFail();

        // Khách còn nợ nên trừ nợ, không trả tiền; người bấm lại thấy phải trả 190.000đ.
        $this->act('post', "/sales/{$sale->id}/returns", ['lines' => [['sale_line_id' => $line->id, 'quantity' => 2]], 'note' => 'Hàng dập', 'expected_refund' => 190000])
            ->assertSessionHasErrors(['domain' => 'Đơn hoặc nợ của khách vừa đổi: tiền trả lại khách giờ là 0đ, không phải 190.000đ. Xem lại rồi ghi lần nữa.']);
        $this->assertSame(0, SaleReturn::query()->count());

        // Đã có trả hàng thì không sửa đơn nữa.
        $this->act('post', "/sales/{$sale->id}/returns", ['lines' => [['sale_line_id' => $line->id, 'quantity' => 2]], 'note' => 'Hàng dập', 'expected_refund' => 0])->assertSessionHasNoErrors();
        $this->get("/sales?sale={$sale->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('sale.can_edit', false)->where('sale.can_return', true));
    }

    public function test_lots_to_add_carry_the_ways_to_sell(): void
    {
        $sale = $this->sell();
        $this->signIn($this->admin);

        $lots = $this->getJson("/sales/{$sale->id}/lots")->assertOk()->json('data');

        $this->assertSame(['Bắp cải', 'Cà tím', 'Su su'], array_column($lots, 'product_name'));
        $this->assertSame([2, 340000, true], [$lots[1]['sale_options'][0]['max_quantity'], $lots[1]['sale_options'][0]['suggested_price'], $lots[1]['sale_options'][0]['is_lot_packaging']]);
        $this->assertSame([40, 17000, true], [$lots[1]['sale_options'][1]['max_quantity'], $lots[1]['sale_options'][1]['suggested_price'], $lots[1]['sale_options'][1]['is_base_unit']]);
    }

    public function test_only_the_owner_can_act_and_only_for_an_active_stall(): void
    {
        $sale = $this->sell();
        $line = $sale->lines()->firstOrFail();
        $edit = ['lines' => $this->lines($sale, ['Su su' => 3]), 'revision' => 0, 'reason' => 'Thử'];
        $return = ['lines' => [['sale_line_id' => $line->id, 'quantity' => 1]], 'note' => 'Thử', 'expected_refund' => 0];

        $this->signIn($this->makeWholesale('accountant'));
        $this->get("/sales?sale={$sale->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sale.can_act', false)->where('sale.can_edit', false)->where('sale.can_return', false));
        $this->put("/sales/{$sale->id}", $edit)->assertForbidden();
        $this->post("/sales/{$sale->id}/returns", $return)->assertForbidden();
        $this->postJson("/sales/{$sale->id}/quote", $edit)->assertForbidden();
        $this->getJson("/sales/{$sale->id}/lots")->assertForbidden();

        $this->stall->forceFill(['is_active' => false])->save();
        $this->signIn($this->admin);
        $this->get("/sales?sale={$sale->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('sale.can_act', false)->where('sale.can_return', false));
        $this->act('put', "/sales/{$sale->id}", $edit)->assertSessionHasErrors('domain');
        $this->act('post', "/sales/{$sale->id}/returns", $return)->assertSessionHasErrors('domain');
        $this->assertSame(1515000, $sale->refresh()->total_amount);
    }

    public function test_unpriced_orders_are_marked_and_block_closing_on_behalf(): void
    {
        $sale = $this->sell();
        $this->signIn($this->admin);

        // Thương lái đưa một món về 0đ: đơn được đánh dấu ở danh sách và chi tiết.
        $lines = $this->lines($sale);
        $lines[1]['unit_price'] = 0;
        $this->act('put', "/sales/{$sale->id}", ['lines' => $lines, 'revision' => 0, 'reason' => 'Chưa chốt giá su su'])->assertSessionHasNoErrors();
        $this->get("/sales?sale={$sale->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sales.data.0.unpriced_lines_count', 1)
            ->where('sale.unpriced_lines_count', 1)
            ->where('sale.lines.1.unit_price', 0));

        $shift = Shift::query()->findOrFail($sale->shift_id);
        $this->at('2026-12-09 09:30');
        $this->get('/shifts?close='.$shift->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('closing.unpriced_sales', 1)
            ->where('closing.unpriced_sales.0.code', $sale->code)
            ->where('closing.unpriced_sales.0.lines.0.product_name', 'Su su'));

        $this->act('post', "/shifts/{$shift->id}/close")->assertSessionHas('error');
        $this->assertTrue($shift->refresh()->isOpen());

        $lines[1]['unit_price'] = 95000;
        $this->act('put', "/sales/{$sale->id}", ['lines' => $lines, 'revision' => 1, 'reason' => 'Chốt giá su su'])->assertSessionHasNoErrors();
        $this->act('post', "/shifts/{$shift->id}/close")->assertRedirect('/shifts/'.$shift->id);
        $this->assertFalse($shift->refresh()->isOpen());
    }
}
