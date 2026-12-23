<?php

namespace Tests\Feature\Crm;

use App\Enums\ReceiptStatus;
use App\Enums\StockMovementType;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Services\Crm\ReceiptAdminService;
use App\Services\Crm\TodoService;
use App\Services\ReceiptService;
use App\Services\ShiftService;
use Inertia\Testing\AssertableInertia;

/**
 * Vựa nhận nhiều hơn số trên phiếu: kho chỉ tăng đúng số phiếu, phiếu mang nhãn "Nhận dư hàng",
 * thương lái lập phiếu mới cho phần dư (tự vào kho, vựa về giá) hoặc bỏ qua.
 */
class OverReceiptTest extends CrmWebTestCase
{
    /** Phiếu ngày 08/12: Su su 20 bịch về 25, Cà tím 10 thùng về đủ. */
    private function overReceived(): Receipt
    {
        return $this->receivedReceipt($this->stall, [
            ['Su su', 'Bịch 10 kg', 20, 'Lâm Đồng', 95000],
            ['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000],
        ], ['Su su' => 25]);
    }

    public function test_stock_follows_the_receipt_and_the_surplus_waits_for_the_wholesaler(): void
    {
        $receipt = $this->overReceived();

        // Kho chỉ tăng 20 bịch như trên phiếu, 5 bịch dư ghi riêng ở dòng.
        $this->assertSame(ReceiptStatus::Received, $receipt->status);
        $this->assertSame(200000, $this->lotOf($receipt, 'Su su')->remaining_qty);
        $line = $this->line($receipt, 'Su su');
        $this->assertSame([20000, 5000, true], [$line->received_qty, $line->over_qty, $line->isOverPending()]);
        $this->assertFalse($this->line($receipt, 'Cà tím')->isOverPending());

        // Thương lái nhận thông báo riêng cho phần dư.
        $this->assertSame(1, $this->notified($this->admin, 'receipt.over'));
        $this->assertSame(0, $this->notified($this->admin, 'receipt.received'));
        $this->assertSame(
            $receipt->code.', Sạp A1: nhận đủ 2 dòng. Nhận dư so với phiếu: Su su (Hợp tác xã Lâm Đồng) dư 5 bịch. Phần dư chưa vào kho, chờ thương lái lập phiếu.',
            $this->admin->notifications()->firstOrFail()->data['body'],
        );

        $this->assertSame(1, app(TodoService::class)->counts($this->admin)['over']);
        $this->assertSame([$receipt->code], array_column(app(TodoService::class)->lists($this->admin)['over'], 'code'));

        // Danh sách: thẻ "Nhận dư hàng" đếm và lọc được, không đụng số đếm của các trạng thái.
        $other = $this->receivedReceipt($this->stall, [['Bắp cải', 'Ký', 100, 'Đà Lạt']]);
        $this->signIn($this->admin)->get('/receipts?status=over')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('receipts.data', 1)
            ->where('receipts.data.0.id', $receipt->id)
            ->where('receipts.data.0.over_lines_count', 1)
            ->where('over_count', 1)
            ->where('counts.received', 2)
            ->where('filters.status', 'over'));
        $this->get('/receipts/'.$other->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipt.over_lines_count', 0)->where('can.resolve_over', false));

        $this->get('/receipts/'.$receipt->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipt.lines.0.received_qty', 20)
            ->where('receipt.lines.0.over_qty', 5)
            ->where('receipt.lines.0.over_pending', true)
            ->where('receipt.lines.0.over_receipt', null)
            ->where('receipt.lines.1.over_qty', 0)
            ->where('can.resolve_over', true));
    }

    public function test_a_receipt_can_be_short_and_over_at_the_same_time(): void
    {
        $receipt = $this->receivedReceipt($this->stall, [
            ['Su su', 'Bịch 10 kg', 20, 'Lâm Đồng', 95000],
            ['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000],
        ], ['Su su' => 25, 'Cà tím' => 8]);

        $this->assertSame(ReceiptStatus::Short, $receipt->status);
        $this->assertSame(1, $this->notified($this->admin, 'receipt.short'));
        $data = $this->admin->notifications()->firstOrFail()->data;
        $this->assertSame('Vựa nhận thiếu và dư hàng', $data['title']);
        $this->assertStringContainsString('thiếu 1 trên 2 dòng, chờ xác nhận. Nhận dư so với phiếu: Su su (Hợp tác xã Lâm Đồng) dư 5 bịch.', $data['body']);

        $counts = app(TodoService::class)->counts($this->admin);
        $this->assertSame([1, 1], [$counts['short'], $counts['over']]);

        // Xử lý phần dư được ngay cả khi chưa xác nhận phần thiếu.
        $child = app(ReceiptAdminService::class)->createOverReceipt($this->admin, $receipt, [$this->line($receipt, 'Su su')->id]);
        $this->assertSame(ReceiptStatus::Received, $child->status);
        $this->assertSame(ReceiptStatus::Short, $receipt->refresh()->status);
    }

    public function test_the_surplus_becomes_a_new_receipt_dated_like_the_parent_and_goes_straight_to_stock(): void
    {
        $receipt = $this->overReceived();
        // Vựa đổi giá bán sau khi nhận: phiếu mới lấy giá đang áp dụng.
        $this->lotOf($receipt, 'Su su')->forceFill(['default_sale_price' => 99000])->save();
        $line = $this->line($receipt, 'Su su');

        // Vựa chốt ca rồi hai ngày sau thương lái mới lập phiếu cho phần dư.
        $this->at('2026-12-09 07:00');
        $closed = $this->closeShift($this->stall);
        $this->at('2026-12-10 09:30');

        $this->signIn($this->admin)->act('post', '/receipts/'.$receipt->id.'/over-receipt', ['line_ids' => [$line->id]])
            ->assertRedirect('/')->assertSessionHas('success');

        $child = Receipt::query()->where('parent_id', $receipt->id)->sole();
        $this->assertSame('PN-081226-02', $child->code);
        $this->assertSame($receipt->stall_id, $child->stall_id);
        $this->assertSame(ReceiptStatus::Received, $child->status);
        $this->assertSame('2026-12-08', $child->receipt_date->toDateString());
        $this->assertTrue($child->received_at->equalTo($receipt->received_at));
        $this->assertSame($this->staff->id, $child->received_by);
        // Vựa có đủ thời gian về giá: hạn tính từ lúc lập phiếu.
        $this->assertSame('2026-12-12 23:59', $child->bao_price_due_at->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i'));

        $copy = $child->lines()->sole();
        $this->assertSame([5000, 5000, 0], [$copy->expected_qty, $copy->received_qty, $copy->refresh()->over_qty]);
        $this->assertSame([$line->product_id, $line->supplier_id, $line->packaging_id], [$copy->product_id, $copy->supplier_id, $copy->packaging_id]);

        // Vào kho ngay, giá cho lái và giá vốn để trống, tồn ghi ở ca đang mở chứ không sửa ca đã chốt.
        $lot = $this->lotOf($child, 'Su su');
        $this->assertSame('L081226-02-01', $lot->code);
        $this->assertSame([50000, 50000, 99000, null, null], [$lot->received_qty, $lot->remaining_qty, $lot->default_sale_price, $lot->bao_price, $lot->cost_price]);
        $this->assertTrue($lot->received_at->equalTo($receipt->received_at));
        $movement = StockMovement::query()->where('lot_id', $lot->id)->sole();
        $open = app(ShiftService::class)->current($this->stall);
        $this->assertSame([StockMovementType::Receive, $open->id], [$movement->type, $movement->shift_id]);
        $this->assertNotSame($closed->id, $open->id);
        // Lô của phiếu gốc không đổi.
        $this->assertSame(200000, $this->lotOf($receipt, 'Su su')->received_qty);

        // Phiếu gốc hết nhãn dư và trỏ tới phiếu mới; vựa được báo để về giá.
        $line->refresh();
        $this->assertFalse($line->isOverPending());
        $this->assertSame([$child->id, $this->admin->id, 5000], [$line->over_receipt_id, $line->over_resolved_by, $line->over_qty]);
        $this->assertSame(0, app(TodoService::class)->counts($this->admin)['over']);
        $this->assertSame(1, $this->notified($this->staff, 'receipt.over_created'));
        $this->assertSame(0, $this->notified($this->staffB, 'receipt.over_created'));

        $this->get('/receipts/'.$receipt->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipt.over_lines_count', 0)
            ->where('receipt.lines.0.over_receipt', ['id' => $child->id, 'code' => $child->code])
            ->where('receipt.lines.0.over_resolved_by', 'Thương lái')
            ->where('can.resolve_over', false)
            ->where('history.0.action', 'receipt.over_receipt_created'));
        $this->get('/receipts/'.$child->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('receipt.parent', ['id' => $receipt->id, 'code' => $receipt->code])
            ->where('receipt.status', 'received')
            ->where('receipt.lines.0.default_sale_price', 99000)
            ->where('history.0.action', 'receipt.created'));

        // Bấm lần hai (hai người cùng xử lý) không lập thêm phiếu.
        $this->act('post', '/receipts/'.$receipt->id.'/over-receipt', ['line_ids' => [$line->id]])->assertSessionHas('error');
        $this->assertSame(1, Receipt::query()->where('parent_id', $receipt->id)->count());
        $this->assertSame(1, Lot::query()->where('receipt_id', $child->id)->count());
    }

    public function test_the_stall_prices_the_new_receipt_and_both_receipts_complete(): void
    {
        $receipt = $this->overReceived();
        $service = app(ReceiptAdminService::class);
        $this->setPrices($receipt, ['Su su' => ['bao' => 80000, 'cost' => 60000], 'Cà tím' => ['bao' => 300000, 'cost' => 250000]]);

        // Còn phần dư chưa xử lý thì chưa hoàn tất phiếu gốc được.
        $this->assertDomainError('RECEIPT_OVER_UNRESOLVED', fn () => $service->complete($this->admin, $receipt));

        $child = $service->createOverReceipt($this->admin, $receipt, [$this->line($receipt, 'Su su')->id]);
        $this->assertSame(ReceiptStatus::Completed, $service->complete($this->admin, $receipt)->status);

        // Vựa tự về giá cho lái trên phiếu mới, như mọi phiếu đã nhận.
        app(ReceiptService::class)->saveBaoPrices($this->stall, $this->staff, $child->id, [
            ['line_id' => $this->line($child, 'Su su')->id, 'bao_price' => 78000],
        ]);
        $this->assertSame(78000, $this->lotOf($child, 'Su su')->bao_price);

        $this->setPrices($child, ['Su su' => ['cost' => 60000]]);
        $this->assertSame(ReceiptStatus::Completed, $service->complete($this->admin, $child)->status);
    }

    public function test_dismissing_the_surplus_needs_a_reason_and_leaves_stock_alone(): void
    {
        $receipt = $this->overReceived();
        $line = $this->line($receipt, 'Su su');

        $this->signIn($this->admin)->act('post', '/receipts/'.$receipt->id.'/over-dismiss', ['line_ids' => [$line->id], 'reason' => ' '])
            ->assertSessionHasErrors('reason');
        $this->assertTrue($line->refresh()->isOverPending());

        $this->act('post', '/receipts/'.$receipt->id.'/over-dismiss', ['line_ids' => [$line->id], 'reason' => 'Vựa gõ nhầm số'])
            ->assertSessionHas('success');

        $line->refresh();
        $this->assertFalse($line->isOverPending());
        $this->assertNull($line->over_receipt_id);
        $this->assertSame(200000, $this->lotOf($receipt, 'Su su')->remaining_qty);
        $this->assertSame(0, Receipt::query()->whereNotNull('parent_id')->count());
        $this->assertSame(1, $this->notified($this->staff, 'receipt.over_dismissed'));
        $this->assertSame(
            $receipt->code.': Su su (Hợp tác xã Lâm Đồng) dư 5 bịch. Lý do: Vựa gõ nhầm số',
            $this->staff->notifications()->get()->firstWhere('data.kind', 'receipt.over_dismissed')->data['body'],
        );
    }

    public function test_only_surplus_lines_of_this_receipt_are_accepted_and_scope_is_checked(): void
    {
        $receipt = $this->overReceived();
        $service = app(ReceiptAdminService::class);
        $suSu = $this->line($receipt, 'Su su')->id;
        $caTim = $this->line($receipt, 'Cà tím')->id;
        $lots = Lot::query()->count();

        // Lẫn một dòng không dư thì từ chối cả lượt, không lập phiếu nửa chừng.
        $this->assertDomainError('RECEIPT_OVER_RESOLVED', fn () => $service->createOverReceipt($this->admin, $receipt, [$suSu, $caTim]));
        $waiting = $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);
        $this->assertDomainError('RECEIPT_NOT_PRICING', fn () => $service->createOverReceipt($this->admin, $waiting, [$this->line($waiting, 'Su su')->id]));
        $this->assertSame([$lots, 0], [Lot::query()->count(), Receipt::query()->whereNotNull('parent_id')->count()]);

        // Người chỉ xem và người ngoài phạm vi vựa không xử lý được.
        $this->signIn($this->makeWholesale('viewer'))->act('post', '/receipts/'.$receipt->id.'/over-receipt', ['line_ids' => [$suSu]])->assertForbidden();
        $this->act('post', '/receipts/'.$receipt->id.'/over-dismiss', ['line_ids' => [$suSu], 'reason' => 'Thử'])->assertForbidden();
        $this->signIn($this->makeWholesale('warehouse', [$this->stallB]))->act('post', '/receipts/'.$receipt->id.'/over-receipt', ['line_ids' => [$suSu]])->assertNotFound();
        $this->act('post', '/receipts/'.$receipt->id.'/over-dismiss', ['line_ids' => [$suSu], 'reason' => 'Thử'])->assertNotFound();
        $this->assertTrue($this->line($receipt, 'Su su')->isOverPending());
    }

    public function test_receiving_on_behalf_also_records_the_surplus(): void
    {
        $receipt = $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 20, 'Lâm Đồng', 95000]]);

        $this->signIn($this->admin)->act('post', '/receipts/'.$receipt->id.'/receive', [
            'lines' => [['line_id' => $this->line($receipt, 'Su su')->id, 'received_qty' => 22.5]],
        ])->assertSessionHas('success', 'Đã nhận hàng thay vựa. Tồn kho của vựa đã tăng. Có dòng nhận dư, cần lập phiếu cho phần dư.');

        $this->assertSame(2500, $this->line($receipt, 'Su su')->over_qty);
        $this->assertSame(200000, $this->lotOf($receipt, 'Su su')->remaining_qty);
        $this->assertSame(1, Shift::query()->where('stall_id', $this->stall->id)->where('status', 'open')->count());
    }
}
