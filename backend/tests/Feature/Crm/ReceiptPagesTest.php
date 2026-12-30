<?php

namespace Tests\Feature\Crm;

use App\Enums\ReceiptStatus;
use App\Models\Receipt;
use App\Models\ReceiptLineMedia;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\ReceiptAdminService;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

/**
 * T03 đến T05 Phiếu nhập hàng qua trình duyệt: quyền theo chức năng, phạm vi vựa,
 * quyền giá vốn, và các thao tác trên phiếu đi đúng tới tầng dịch vụ.
 */
class ReceiptPagesTest extends CrmWebTestCase
{
    public function test_list_counts_by_status_and_filters(): void
    {
        $draft = app(ReceiptAdminService::class)->save($this->admin, null, $this->receiptData($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]), false);
        $this->sendReceipt($this->stall, [['Cà tím', 'Thùng 20 kg', 3, 'Lâm Đồng']]);
        $this->sendReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 2, 'Đà Lạt']]);

        $this->signIn($this->admin)->get('/receipts')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/receipts/Index')
            ->has('receipts.data', 3)
            ->where('receipts.meta.total', 3)
            ->where('counts.draft', 1)
            ->where('counts.waiting', 2)
            ->where('counts.completed', 0)
            ->where('receipts.data.0.stall.code', 'A2')
            ->where('receipts.data.0.status_label', 'Chờ vựa nhận hàng')
            ->where('receipts.data.0.suppliers', ['Vườn rau Đà Lạt'])
            ->missing('receipts.data.0.cost_price')
            ->has('statuses', 6)
            ->has('suppliers', 2));

        // Lọc theo trạng thái: thẻ đếm vẫn giữ đủ các trạng thái khác.
        $this->get('/receipts?status=draft')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('receipts.data', 1)
            ->where('receipts.data.0.id', $draft->id)
            ->where('counts.waiting', 2)
            ->where('filters.status', 'draft'));

        $this->get('/receipts?supplier_id='.$this->suppliers['Lâm Đồng']->id.'&stall_id='.$this->stall->id)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('receipts.data', 1)
                ->where('receipts.data.0.suppliers', ['Hợp tác xã Lâm Đồng'])
                ->where('counts.draft', 0));

        $this->get('/receipts?q='.$draft->code)->assertInertia(fn (AssertableInertia $page) => $page->has('receipts.data', 1));
    }

    public function test_list_and_detail_stay_inside_the_stall_scope(): void
    {
        $a = $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);
        $b = $this->sendReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 2, 'Đà Lạt']]);
        $user = $this->makeWholesale('warehouse', [$this->stallB]);

        $this->signIn($user)->get('/receipts')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('receipts.data', 1)
            ->where('receipts.data.0.id', $b->id)
            ->where('counts.waiting', 1));

        $this->get('/receipts/'.$b->id)->assertOk();
        $this->get('/receipts/'.$a->id)->assertNotFound();
        $this->get('/receipts/'.$a->id.'/edit')->assertNotFound();
        $this->get('/receipts?stall_id='.$this->stall->id)->assertNotFound();

        // Không thao tác được trên phiếu ngoài phạm vi, kể cả khi biết mã.
        $this->act('post', '/receipts/'.$a->id.'/cancel', ['reason' => 'Thử hủy'])->assertNotFound();
        $this->act('post', '/receipts', $this->receiptData($this->stall, [['Su su', 'Bịch 10 kg', 1, 'Đà Lạt']]))->assertNotFound();
        $this->assertSame(ReceiptStatus::Waiting, $a->refresh()->status);
    }

    public function test_user_without_receipt_permission_gets_the_forbidden_page(): void
    {
        $user = $this->makeWholesale('viewer', levels: ['receipts' => 0]);
        $receipt = $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);

        $this->signIn($user)->get('/receipts')->assertForbidden()
            ->assertSee('Tài khoản của bạn chưa được cấp quyền ở mục Phiếu nhập hàng.');
        $this->get('/receipts/'.$receipt->id)->assertForbidden();
    }

    public function test_view_only_user_reads_but_cannot_change_receipts(): void
    {
        $receipt = $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);
        $draft = app(ReceiptAdminService::class)->save($this->admin, null, $this->receiptData($this->stall, [['Cà tím', 'Thùng 20 kg', 1, 'Đà Lạt']]), false);

        $this->signIn($this->makeWholesale('viewer'))->get('/receipts/'.$receipt->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/receipts/Show')
            ->where('can', [
                'edit' => false, 'cancel' => false, 'receive' => false, 'confirm_short' => false, 'resolve_over' => false,
                'set_prices' => false, 'set_cost' => false, 'delete_line' => false, 'complete' => false,
                'expenses' => false,
            ]));

        // Phiếu nháp: người chỉ xem vẫn ở trang chi tiết, không bị đưa sang màn sửa.
        $this->get('/receipts/'.$draft->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('crm/receipts/Show'));

        $this->get('/receipts/create')->assertForbidden();
        $this->get('/receipts/'.$receipt->id.'/edit')->assertForbidden();
        $this->act('post', '/receipts', $this->receiptData($this->stall, [['Su su', 'Bịch 10 kg', 1, 'Đà Lạt']]))->assertForbidden();
        $this->act('post', '/receipts/'.$receipt->id.'/cancel', ['reason' => 'Thử hủy'])->assertForbidden();
        $this->act('post', '/receipts/'.$receipt->id.'/receive', ['lines' => []])->assertForbidden();
        $this->act('put', '/receipts/'.$receipt->id.'/prices', ['lines' => []])->assertForbidden();
        $this->act('post', '/receipts/'.$receipt->id.'/complete')->assertForbidden();

        $this->assertSame(ReceiptStatus::Waiting, $receipt->refresh()->status);
        $this->assertSame(2, Receipt::query()->count());
    }

    public function test_create_form_offers_active_products_and_suppliers(): void
    {
        $this->products['Bắp cải']->forceFill(['is_active' => false])->save();
        $this->suppliers['Lâm Đồng']->forceFill(['is_active' => false])->save();

        $this->signIn($this->admin)->get('/receipts/create')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/receipts/Form')
            ->where('receipt', null)
            ->has('products', 2)
            ->where('products.0.name', 'Cà tím')
            ->where('products.0.packagings.0.label', 'Thùng 20 kg')
            ->where('products.0.packagings.0.base_qty', 20)
            ->has('suppliers', 1));
    }

    public function test_save_draft_then_send_to_the_stall(): void
    {
        $data = $this->receiptData($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000]]);

        $response = $this->signIn($this->admin)->act('post', '/receipts', $data + ['send' => false]);
        $receipt = Receipt::query()->firstOrFail();
        $response->assertRedirect('/receipts/'.$receipt->id.'/edit')->assertSessionHas('success');
        $this->assertSame(ReceiptStatus::Draft, $receipt->status);
        $this->assertSame(0, $this->notified($this->staff, 'receipt.new'));

        // Mở lại phiếu nháp: vào thẳng màn sửa với dữ liệu đã lưu.
        $this->get('/receipts/'.$receipt->id)->assertRedirect('/receipts/'.$receipt->id.'/edit');
        $this->get('/receipts/'.$receipt->id.'/edit')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/receipts/Form')
            ->where('receipt.code', $receipt->code)
            ->where('receipt.stall_id', $this->stall->id)
            ->where('receipt.lines.0.expected_qty', 5)
            ->where('receipt.lines.0.default_sale_price', 95000)
            ->where('receipt.lines.0.cost_price', null));

        $data['lines'][0]['id'] = $receipt->lines()->firstOrFail()->id;
        $data['lines'][0]['expected_qty'] = 8;
        $this->act('put', '/receipts/'.$receipt->id, $data + ['send' => true])
            ->assertRedirect('/receipts/'.$receipt->id)
            ->assertSessionHas('success', 'Đã gửi phiếu '.$receipt->code.' cho vựa.');

        $receipt->refresh();
        $this->assertSame(ReceiptStatus::Waiting, $receipt->status);
        $this->assertSame(8000, $receipt->lines()->firstOrFail()->expected_qty);
        $this->assertSame(1, $this->notified($this->staff, 'receipt.new'));
    }

    public function test_sending_needs_at_least_one_complete_line(): void
    {
        $data = $this->receiptData($this->stall, []);

        $this->signIn($this->admin)->act('post', '/receipts', $data + ['send' => true])
            ->assertRedirect('/')
            ->assertSessionHasErrors(['lines' => 'Phiếu cần ít nhất một dòng hàng mới gửi được.']);

        $this->act('post', '/receipts', ['stall_id' => $this->stall->id, 'receipt_date' => '08/12/2026'])
            ->assertSessionHasErrors(['receipt_date' => 'Ngày nhập chưa đúng định dạng.']);

        $this->assertSame(0, Receipt::query()->count());
    }

    public function test_editing_stops_once_the_stall_has_received(): void
    {
        $receipt = $this->receivedReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);

        $this->signIn($this->admin)->get('/receipts/'.$receipt->id.'/edit')
            ->assertRedirect('/receipts/'.$receipt->id)
            ->assertSessionHas('error');

        $this->act('put', '/receipts/'.$receipt->id, $this->receiptData($this->stall, [['Su su', 'Bịch 10 kg', 9, 'Đà Lạt']]))
            ->assertRedirect('/')
            ->assertSessionHas('error')
            ->assertSessionHasErrors('domain');
    }

    public function test_cancelling_a_sent_receipt_needs_a_reason(): void
    {
        $receipt = $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);

        $this->signIn($this->admin)->act('post', '/receipts/'.$receipt->id.'/cancel')->assertSessionHasErrors('reason');
        $this->assertSame(ReceiptStatus::Waiting, $receipt->refresh()->status);

        $this->act('post', '/receipts/'.$receipt->id.'/cancel', ['reason' => 'Nhà cung cấp hoãn giao'])
            ->assertRedirect('/receipts/'.$receipt->id)
            ->assertSessionHas('success');

        $this->get('/receipts/'.$receipt->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipt.status', 'cancelled')
            ->where('receipt.cancelled_by', 'Thương lái')
            ->where('receipt.cancel_reason', 'Nhà cung cấp hoãn giao')
            ->where('can.edit', false)
            ->where('history.0.action', 'receipt.cancelled'));
    }

    public function test_receive_on_behalf_confirm_short_price_and_complete(): void
    {
        $receipt = $this->sendReceipt($this->stall, [
            ['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000],
            ['Cà tím', 'Thùng 20 kg', 3, 'Lâm Đồng', 340000],
        ]);
        $suSu = $this->line($receipt, 'Su su');
        $caTim = $this->line($receipt, 'Cà tím');

        // H14: nhận thay vựa, Cà tím không về.
        $this->signIn($this->admin)->act('post', '/receipts/'.$receipt->id.'/receive', [
            'lines' => [
                ['line_id' => $suSu->id, 'received_qty' => 4],
                ['line_id' => $caTim->id, 'received_qty' => 0],
            ],
            'note' => 'Vựa bận, thương lái nhận giúp',
        ])->assertRedirect('/')->assertSessionHas('success');

        $this->get('/receipts/'.$receipt->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipt.status', 'short')
            ->where('receipt.received_on_behalf', true)
            ->where('receipt.received_by', 'Thương lái')
            ->where('receipt.receive_note', 'Vựa bận, thương lái nhận giúp')
            ->where('receipt.short_lines_count', 2)
            ->where('receipt.lines.0.received_qty', 4)
            ->where('receipt.lines.0.short_qty', 1)
            ->where('receipt.lines.0.lot.remaining_units', 4)
            ->where('receipt.lines.1.lot', null)
            ->where('can.confirm_short', true)
            ->where('can.complete', false));

        // H06: xác nhận phần thiếu và xóa dòng không về hàng.
        $this->act('post', '/receipts/'.$receipt->id.'/confirm-short', ['delete_line_ids' => [$caTim->id]])->assertSessionHas('success');
        $this->assertSame(ReceiptStatus::Received, $receipt->refresh()->status);
        $this->assertSame(1, $receipt->lines()->count());

        // Chưa đủ giá thì chưa hoàn tất được: lỗi nghiệp vụ quay về trang kèm thông báo.
        $this->act('post', '/receipts/'.$receipt->id.'/complete')->assertRedirect('/')->assertSessionHas('error');

        $this->act('put', '/receipts/'.$receipt->id.'/prices', [
            'lines' => [['line_id' => $suSu->id, 'bao_price' => 80000, 'cost_price' => 60000, 'default_sale_price' => 99000]],
        ])->assertSessionHas('success', 'Đã lưu giá.');

        $lot = $this->lotOf($receipt, 'Su su');
        $this->assertSame([99000, 80000, 60000], [$lot->default_sale_price, $lot->bao_price, $lot->cost_price]);
        $this->assertSame(1, $this->notified($this->staff, 'lot.default_price_changed'));

        $this->act('post', '/receipts/'.$receipt->id.'/complete')->assertSessionHas('success');

        // 4 bịch, giá cho lái 80.000đ, giá vốn 60.000đ.
        $this->get('/receipts/'.$receipt->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipt.status', 'completed')
            ->where('receipt.hub_profit', ['profit' => 80000, 'missing_prices' => 0])
            ->where('receipt.lines.0.cost_price', 60000)
            ->where('receipt.lines.0.lot.hub_profit', 80000)
            ->where('payables.0.amount', 240000)
            ->where('payables.0.status', 'unpaid')
            ->where('can.set_prices', false));
    }

    public function test_delete_line_route_removes_only_lines_that_did_not_arrive(): void
    {
        $receipt = $this->receivedReceipt($this->stall, [
            ['Su su', 'Bịch 10 kg', 5, 'Đà Lạt'],
            ['Cà tím', 'Thùng 20 kg', 3, 'Lâm Đồng'],
        ], ['Cà tím' => 0]);

        $this->signIn($this->admin)->act('delete', '/receipts/'.$receipt->id.'/lines/'.$this->line($receipt, 'Su su')->id)
            ->assertSessionHas('error');
        $this->act('delete', '/receipts/'.$receipt->id.'/lines/'.$this->line($receipt, 'Cà tím')->id)
            ->assertSessionHas('success');

        $this->assertSame(1, $receipt->lines()->count());
    }

    public function test_cost_price_and_hub_profit_never_reach_users_without_cost_permission(): void
    {
        $receipt = $this->receivedReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000]]);
        $this->setPrices($receipt, ['Su su' => ['cost' => 60000]]);
        $warehouse = $this->makeWholesale('warehouse');
        $this->assertFalse(CrmAccess::seesCost($warehouse));

        $response = $this->signIn($warehouse)->get('/receipts/'.$receipt->id)->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipt.lines.0.bao_price', 80000)
            ->missing('receipt.lines.0.cost_price')
            ->missing('receipt.lines.0.payable_paid')
            ->missing('receipt.lines.0.lot.hub_profit')
            ->missing('receipt.lines.0.lot.cost_value')
            ->missing('receipt.hub_profit')
            ->where('payables', null)
            ->where('can.set_prices', true)
            ->where('can.set_cost', false));

        // Lịch sử không được lộ giá vốn qua cột trước và sau.
        $history = collect($response->inertiaProps('history'));
        $this->assertNotEmpty($history);
        $this->assertEmpty($history->filter(fn (array $row): bool => str_contains($row['action'], 'cost_price')));
        $this->assertStringNotContainsString('60.000', (string) json_encode($response->inertiaProps(), JSON_UNESCAPED_UNICODE));

        // Gửi giá vốn lên cũng bị từ chối, giá vốn đang có giữ nguyên.
        $line = $this->line($receipt, 'Su su');
        $this->act('put', '/receipts/'.$receipt->id.'/prices', ['lines' => [['line_id' => $line->id, 'cost_price' => 10000]]])
            ->assertSessionHas('error', 'Tài khoản của bạn không có quyền nhập giá vốn.');
        // Gửi đúng số đang lưu cũng bị từ chối y như vậy: câu trả lời không được cho biết đoán trúng hay trật.
        $this->act('put', '/receipts/'.$receipt->id.'/prices', ['lines' => [['line_id' => $line->id, 'cost_price' => 60000]]])
            ->assertSessionHas('error', 'Tài khoản của bạn không có quyền nhập giá vốn.');
        $this->assertSame(60000, $this->lotOf($receipt, 'Su su')->cost_price);

        // Người có quyền giá vốn thấy đủ.
        $this->signIn($this->makeWholesale('accountant'))->get('/receipts/'.$receipt->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipt.lines.0.cost_price', 60000)
            ->where('receipt.lines.0.lot.hub_profit', 100000)
            ->where('receipt.hub_profit.profit', 100000)
            ->where('payables.0.amount', 300000)
            ->where('can.set_cost', true)
            ->where('history.0.action', 'receipt.cost_price_entered'));
    }

    public function test_edit_form_keeps_cost_price_away_from_users_without_cost_permission(): void
    {
        $receipt = $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000, 60000]]);

        $this->signIn($this->makeWholesale('warehouse'))->get('/receipts/'.$receipt->id.'/edit')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('receipt.lines.0.bao_price', 80000)
                ->missing('receipt.lines.0.cost_price'));

        // Người không có quyền giá vốn sửa phiếu: giá vốn đã nhập được giữ nguyên dù gửi lên số khác.
        $data = $this->receiptData($this->stall, [['Su su', 'Bịch 10 kg', 6, 'Đà Lạt', 95000, 80000, 1]]);
        $data['lines'][0]['id'] = $this->line($receipt, 'Su su')->id;
        $this->act('put', '/receipts/'.$receipt->id, $data)->assertRedirect('/receipts/'.$receipt->id);

        $line = $this->line($receipt, 'Su su');
        $this->assertSame(6000, $line->expected_qty);
        $this->assertSame(60000, $line->cost_price);
    }

    public function test_owner_confirms_the_stall_has_paid_once_every_lot_has_a_bao_price(): void
    {
        $waiting = $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000]]);
        $receipt = $this->receivedReceipt($this->stall, [
            ['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000],
            ['Cà tím', 'Thùng 20 kg', 3, 'Lâm Đồng', 340000],
        ]);
        $this->signIn($this->admin);

        // Phiếu chưa nhận hàng, hoặc còn dòng thiếu giá cho lái: chưa xác nhận được.
        $this->get('/receipts')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipts.data.0.id', $receipt->id)
            ->where('receipts.data.0.bao_done_count', 1)
            ->where('receipts.data.0.stall_payable', false)
            ->where('receipts.data.0.stall_due_amount', null)
            ->where('receipts.data.0.stall_paid_at', null)
            ->where('receipts.data.1.stall_payable', false)
            ->where('receipts.data.1.stall_due_amount', null));
        foreach ([$waiting, $receipt] as $blocked) {
            $this->act('post', '/receipts/'.$blocked->id.'/stall-paid')
                ->assertSessionHas('error', 'Phiếu chưa đủ giá cho lái nên chưa xác nhận thanh toán được.');
            $this->assertNull($blocked->refresh()->stall_paid_at);
        }

        // Đủ giá cho lái thì xác nhận được, không cần giá vốn.
        $this->setPrices($receipt, ['Cà tím' => ['bao' => 300000]]);
        $this->get('/receipts')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipts.data.0.stall_payable', true)
            ->where('receipts.data.0.stall_due_amount', 5 * 80000 + 3 * 300000));
        $this->act('post', '/receipts/'.$receipt->id.'/stall-paid')
            ->assertRedirect('/')
            ->assertSessionHas('success', 'Đã xác nhận vựa thanh toán phiếu '.$receipt->code.'.');

        $receipt->refresh();
        $this->assertNotNull($receipt->stall_paid_at);
        $this->assertSame($this->admin->id, $receipt->stall_paid_by);
        $this->assertSame(ReceiptStatus::Received, $receipt->status);
        $this->get('/receipts')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipts.data.0.stall_paid_by', 'Thương lái')
            ->where('receipts.data.0.stall_due_amount', 1300000)
            ->whereNot('receipts.data.0.stall_paid_at', null));
        $this->get('/receipts/'.$receipt->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('history.0.action', 'receipt.stall_paid')
            ->where('history.0.action_label', 'Xác nhận vựa đã thanh toán'));

        // Bấm hai lần (hai tab cùng mở) thì lần sau bị từ chối.
        $this->act('post', '/receipts/'.$receipt->id.'/stall-paid')->assertSessionHas('error');

        // Bấm nhầm thì bỏ xác nhận được.
        $this->act('delete', '/receipts/'.$receipt->id.'/stall-paid')->assertSessionHas('success');
        $this->assertNull($receipt->refresh()->stall_paid_at);
        $this->assertNull($receipt->stall_paid_by);
        $this->act('delete', '/receipts/'.$receipt->id.'/stall-paid')->assertSessionHas('error');
    }

    public function test_stall_due_amount_uses_the_quantity_the_stall_really_received(): void
    {
        // Phiếu ghi 5 bịch và 3 thùng, vựa nhận 4 bịch và 2,5 thùng.
        $receipt = $this->receivedReceipt($this->stall, [
            ['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000],
            ['Cà tím', 'Thùng 20 kg', 3, 'Lâm Đồng', 340000, 300000],
        ], ['Su su' => 4, 'Cà tím' => 2.5]);

        // Người không có quyền giá vốn vẫn thấy: số này chỉ tính từ giá cho lái.
        $this->signIn($this->makeWholesale('warehouse'))->get('/receipts')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipts.data.0.id', $receipt->id)
            ->where('receipts.data.0.stall_due_amount', 4 * 80000 + 750000)
            ->missing('receipts.data.0.hub_profit'));
    }

    public function test_only_the_owner_can_confirm_the_stall_has_paid(): void
    {
        $receipt = $this->receivedReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000]]);

        // Kế toán có quyền thao tác phiếu nhập vẫn chỉ xem được cột này.
        $this->signIn($this->makeWholesale('accountant'));
        $this->get('/receipts')->assertInertia(fn (AssertableInertia $page) => $page->where('receipts.data.0.stall_payable', true));
        $this->act('post', '/receipts/'.$receipt->id.'/stall-paid')->assertForbidden();
        $this->assertNull($receipt->refresh()->stall_paid_at);

        $receipt->forceFill(['stall_paid_at' => now(), 'stall_paid_by' => $this->admin->id])->save();
        $this->act('delete', '/receipts/'.$receipt->id.'/stall-paid')->assertForbidden();
        $this->assertNotNull($receipt->refresh()->stall_paid_at);
    }

    public function test_media_is_streamed_only_inside_the_stall_scope(): void
    {
        Storage::fake('local');
        $receipt = $this->receivedReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);
        Storage::disk('local')->put('receipts/anh.jpg', 'noi-dung-anh');
        $media = ReceiptLineMedia::create([
            'receipt_line_id' => $this->line($receipt, 'Su su')->id,
            'type' => 'image',
            'disk' => 'local',
            'path' => 'receipts/anh.jpg',
            'mime' => 'image/jpeg',
            'size' => 12,
            'original_name' => 'anh.jpg',
            'uploaded_by' => $this->staff->id,
        ]);

        $this->signIn($this->admin)->get('/receipts/'.$receipt->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipt.lines.0.media.0.url', route('crm.receipt-media.show', $media->id)));
        $this->get('/receipt-media/'.$media->id)->assertOk();

        $this->signIn($this->makeWholesale('warehouse', [$this->stallB]))->get('/receipt-media/'.$media->id)->assertNotFound();
    }
}
