<?php

namespace Tests\Feature\Crm;

use App\Enums\ShiftStatus;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\Shift;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Support\Qty;
use Inertia\Testing\AssertableInertia;

/**
 * T08 Đơn bán, T09 Khách trả hàng (chỉ xem) và T10, T11 Ca và chốt ca qua trình duyệt.
 */
class StallActivityPagesTest extends CrmWebTestCase
{
    public function test_sales_list_with_payment_tabs_and_detail_drawer(): void
    {
        $sale = $this->sell();
        $paid = $this->sell(1515000);

        $this->signIn($this->admin)->get('/sales')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/sales/Index')
            ->has('sales.data', 2)
            ->where('sales.data.0.id', $paid->id)
            ->where('sales.data.0.payment_status', 'paid')
            ->where('sales.data.1.code', $sale->code)
            ->where('sales.data.1.stall.code', 'A1')
            ->where('sales.data.1.customer_label', 'Quán cơm Út Mười')
            ->where('sales.data.1.total_amount', 1515000)
            ->where('sales.data.1.debt_amount', 515000)
            ->where('sales.data.1.lines_count', 3)
            ->where('sales.data.1.work_date', '2026-12-08')
            ->where('counts.0', ['value' => 'paid', 'label' => 'Trả đủ', 'count' => 1, 'total_amount' => 1515000, 'debt_amount' => 0])
            ->where('counts.1.count', 1)
            ->where('counts.1.debt_amount', 515000)
            ->where('counts.2.count', 0)
            ->where('sale', null));

        $this->get('/sales?payment_status=partial')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('sales.data', 1)
            ->where('counts.0.count', 1));
        $this->get('/sales?q='.$sale->code)->assertInertia(fn (AssertableInertia $page) => $page->has('sales.data', 1));
        $this->get('/sales?q=ut+muoi')->assertInertia(fn (AssertableInertia $page) => $page->has('sales.data', 2));
        $this->get('/sales?from=2026-12-09')->assertInertia(fn (AssertableInertia $page) => $page->has('sales.data', 0));

        // N02 Chi tiết đơn: ca còn mở và đơn chưa có trả hàng thì thương lái sửa và ghi trả hàng được.
        $this->get('/sales?sale='.$sale->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sale.id', $sale->id)
            ->where('sale.seller.name', 'Trần Thị Mai')
            ->has('sale.lines', 3)
            ->where('sale.lines.0.product_name', 'Cà tím')
            ->where('sale.lines.0.amount', 680000)
            ->where('sale.returns', [])
            ->where('sale.edits', [])
            ->where('sale.shift_status', 'open')
            ->where('sale.can_edit', true)
            ->where('sale.can_return', true));
    }

    public function test_sales_list_and_detail_show_the_note_of_the_stall(): void
    {
        $sale = $this->sell();
        $sale->forceFill(['note' => 'Giao trước 6 giờ sáng'])->save();

        $this->signIn($this->admin)->get('/sales?sale='.$sale->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sales.data.0.note', 'Giao trước 6 giờ sáng')
            ->where('sale.note', 'Giao trước 6 giờ sáng'));
    }

    public function test_sale_detail_and_activity_log_show_who_edited_an_order_and_the_amounts(): void
    {
        // Đơn mẫu: 1.515.000đ, khách đưa 1.000.000đ, ghi nợ 515.000đ. Vựa sửa Cà tím từ 2 xuống 1 thùng.
        $sale = $this->sell();
        $lines = $sale->lines()->orderBy('sort_order')->get();
        app(SaleService::class)->update($this->stall, $this->staff, $sale->id, ['lines' => $lines
            ->map(fn (SaleLine $line, int $i): array => ['id' => $line->id, 'quantity' => $i === 0 ? 1 : Qty::num($line->quantity)])
            ->all()]);

        $this->signIn($this->admin)->get('/sales?sale='.$sale->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('sale.edits', 1)
            ->where('sale.edits.0.user_name', 'Trần Thị Mai')
            ->where('sale.edits.0.before', ['total_amount' => 1515000, 'paid_amount' => 1000000, 'debt_amount' => 515000, 'cash_given' => 1000000, 'payment_method' => 'cash'])
            ->where('sale.edits.0.after', ['total_amount' => 1175000, 'paid_amount' => 1000000, 'debt_amount' => 175000, 'cash_given' => 1000000, 'payment_method' => 'cash'])
            ->where('sale.edits.0.payment_corrected', false)
            ->where('sale.edits.0.debt_offset', 340000)
            ->where('sale.edits.0.lines_removed', 0)
            ->has('sale.edits.0.at'));

        // Nhật ký hiện mã đơn và số tiền trước, sau; tìm theo mã đơn ra được dòng sửa.
        $this->get('/activity?group=sale&q='.$sale->code)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('logs.data.0.action', 'sale.updated')
            ->where('logs.data.0.target', $sale->code)
            ->where('logs.data.0.user.name', 'Trần Thị Mai')
            ->where('logs.data.0.before', 'Tổng 1.515.000đ, đã trả 1.000.000đ, nợ 515.000đ')
            ->where('logs.data.0.after', 'Tổng 1.175.000đ, đã trả 1.000.000đ, nợ 175.000đ')
            ->where('logs.data.1.action', 'sale.created'));
    }

    public function test_sale_detail_shows_a_corrected_payment_with_the_method_before_and_after(): void
    {
        $sale = $this->sell(1515000);
        app(SaleService::class)->update($this->stall, $this->staff, $sale->id, [
            'lines' => $sale->lines()->get()->map(fn (SaleLine $line): array => ['id' => $line->id, 'quantity' => Qty::num($line->quantity)])->all(),
            'paid_amount' => 500000,
            'payment_method' => 'transfer',
        ]);

        $this->signIn($this->admin)->get('/sales?sale='.$sale->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sale.edits.0.payment_corrected', true)
            ->where('sale.edits.0.before', ['total_amount' => 1515000, 'paid_amount' => 1515000, 'debt_amount' => 0, 'cash_given' => 1515000, 'payment_method' => 'cash'])
            ->where('sale.edits.0.after', ['total_amount' => 1515000, 'paid_amount' => 500000, 'debt_amount' => 1015000, 'cash_given' => 500000, 'payment_method' => 'transfer']));
    }

    public function test_sales_filter_by_payment_method(): void
    {
        $cash = $this->sell();
        $transfer = $this->sell(1515000);
        $transfer->update(['payment_method' => 'transfer']);

        $this->signIn($this->admin)->get('/sales')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('sales.data', 2)
            ->where('sales.data.0.id', $transfer->id)
            ->where('sales.data.0.payment_method', 'transfer')
            ->where('sales.data.0.payment_method_label', 'Chuyển khoản')
            ->where('sales.data.1.payment_method', 'cash')
            ->where('filters.payment_method', null));

        $this->get('/sales?payment_method=transfer')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('sales.data', 1)
            ->where('sales.data.0.id', $transfer->id)
            ->where('filters.payment_method', 'transfer')
            // Thẻ thanh toán và số liệu đếm theo đúng hình thức đang lọc.
            ->where('counts.0.count', 1)
            ->where('counts.1.count', 0));
        $this->get('/sales?payment_method=cash')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('sales.data', 1)
            ->where('sales.data.0.id', $cash->id)
            ->where('counts.0.count', 0)
            ->where('counts.1.count', 1));

        // Đơn ghi nợ hết (khách không đưa tiền) không tính là tiền mặt.
        $cash->update(['cash_given' => 0]);
        $this->get('/sales?payment_method=cash')->assertInertia(fn (AssertableInertia $page) => $page->has('sales.data', 0));

        // Giá trị lạ thì bỏ qua như các bộ lọc khác.
        $this->get('/sales?payment_method=card')->assertInertia(fn (AssertableInertia $page) => $page->has('sales.data', 2));
    }

    public function test_crm_has_no_route_to_create_or_delete_sales(): void
    {
        $sale = $this->sell();
        $this->signIn($this->admin);

        $this->act('post', '/sales', $this->designOrder())->assertStatus(405);
        $this->act('delete', '/sales/'.$sale->id)->assertStatus(405);
        $this->act('post', '/returns', [])->assertStatus(405);

        $this->assertSame(1, Sale::query()->count());
    }

    public function test_returns_list(): void
    {
        $sale = $this->sell();
        $line = $sale->lines()->firstOrFail();
        app(ReturnService::class)->create($this->stall, $this->staff, $sale->id, [['sale_line_id' => $line->id, 'quantity' => 1]], 'Hàng dập');

        $this->signIn($this->admin)->get('/returns')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/returns/Index')
            ->has('returns.data', 1)
            ->where('returns.data.0.stall.code', 'A1')
            ->where('returns.data.0.sale_code', $sale->code)
            ->where('returns.data.0.customer_label', 'Quán cơm Út Mười')
            ->where('returns.data.0.user', 'Trần Thị Mai')
            ->where('returns.data.0.total_amount', 340000)
            ->where('returns.data.0.note', 'Hàng dập')
            // Cột "Ca ghi nhận" và nhãn thanh toán của đơn gốc.
            ->where('returns.data.0.work_date', '2026-12-08')
            ->has('returns.data.0.sale_payment_label')
            ->where('returns.data.0.lines.0.product_name', 'Cà tím')
            ->where('returns.data.0.lines.0.quantity', 1)
            ->where('summary.count', 1)
            ->where('summary.total_amount', 340000));

        $this->get('/sales?sale='.$sale->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('sale.returns', 1)
            ->where('sale.returned_amount', 340000));
    }

    public function test_sales_and_returns_follow_permission_and_scope(): void
    {
        $sale = $this->sell();

        $scoped = $this->makeWholesale('viewer', [$this->stallB]);
        $this->signIn($scoped)->get('/sales')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('sales.data', 0));
        $this->get('/sales?sale='.$sale->id)->assertNotFound();
        $this->get('/returns?stall_id='.$this->stall->id)->assertNotFound();

        $none = $this->makeWholesale('viewer', levels: ['sales' => 0]);
        $this->signIn($none)->get('/sales')->assertForbidden()
            ->assertSee('Tài khoản của bạn chưa được cấp quyền ở mục Đơn bán và khách trả hàng.');
        $this->get('/returns')->assertForbidden();
    }

    public function test_shift_list_shows_live_numbers_for_open_shifts(): void
    {
        $this->sell();
        app(ShiftService::class)->current($this->stallB);

        $this->signIn($this->admin)->get('/shifts')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/shifts/Index')
            ->has('shifts.data', 2)
            ->where('shifts.data.0.stall.code', 'A1')
            ->where('shifts.data.0.status', 'open')
            ->where('shifts.data.0.work_date', '2026-12-08')
            ->where('shifts.data.0.orders_count', 1)
            ->where('shifts.data.0.revenue', 1515000)
            ->where('shifts.data.0.collected', 1000000)
            // Ca mang ngày hôm nay thì sáng mai mới chốt được.
            ->where('shifts.data.0.is_due', false)
            ->where('shifts.data.0.can_close', false)
            // Dải chỉ số đầu trang: hai ca đang mở, chưa ca nào tới hạn chốt, hôm nay chưa chốt ca nào.
            ->where('summary.open_count', 2)
            ->where('summary.open_by_label', [['label' => 'Ca ngày 08/12', 'count' => 2]])
            ->where('summary.due', [])
            ->where('summary.closed_today.count', 0)
            ->where('summary.closed_today.shrink_units', [])
            ->where('shifts.data.0.shrink_units', [])
            // Giờ báo vựa chưa chốt ca lấy từ Cài đặt, hiện trong câu mô tả đầu trang.
            ->where('alert_time', '09:00')
            ->where('closing', null));

        $this->at('2026-12-09 09:30');
        $this->get('/shifts?stall_id='.$this->stall->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('shifts.data', 1)
            ->where('shifts.data.0.is_due', true)
            ->where('shifts.data.0.can_close', true)
            ->where('summary.open_count', 1)
            ->where('summary.due', [['stall' => 'Sạp A1', 'label' => 'Ca 08/12']]));

        // Người chỉ xem thấy ca tới hạn nhưng không có nút chốt thay.
        $this->signIn($this->makeWholesale('viewer'))->get('/shifts')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('shifts.data.0.is_due', true)
            ->where('shifts.data.0.can_close', false));
    }

    public function test_close_on_behalf_with_book_stock(): void
    {
        $this->sell();
        $shift = app(ShiftService::class)->current($this->stall);
        $this->at('2026-12-09 09:30');

        // H11: bảng đếm mở ra với tồn trên sổ của mọi lô còn hàng, chưa có nháp khoản chi.
        $this->signIn($this->admin)->get('/shifts?close='.$shift->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('closing.shift.id', $shift->id)
            ->has('closing.lines', 3)
            ->where('closing.lines.0.product_name', 'Cà tím')
            ->where('closing.lines.0.book_qty', 40)
            ->where('closing.expense_draft', null));

        // Vựa lưu nháp khoản chi trên app: bảng chốt thay có sẵn để điền.
        app(ShiftService::class)->saveExpenseDraft($this->stall, $this->staff, [['kind' => 'loading', 'amount' => 80000]]);
        $this->get('/shifts?close='.$shift->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('closing.expense_draft.total', 80000)
            ->where('closing.expense_draft.saved_by', $this->staff->name)
            ->where('closing.expense_draft.expenses.0.name', 'Bốc xếp'));

        $response = $this->act('post', '/shifts/'.$shift->id.'/close');
        $response->assertRedirect('/shifts/'.$shift->id)->assertSessionHas('success', 'Đã chốt thay Sạp A1 ca ngày 08/12.');

        $shift->refresh();
        $this->assertSame(ShiftStatus::Closed, $shift->status);
        $this->assertSame($this->admin->id, $shift->closed_by);
        $this->assertSame(0, $shift->shrink_qty);
        $this->assertDatabaseHas('activity_logs', ['action' => 'shift.closed_on_behalf', 'user_id' => $this->admin->id]);
        $this->assertSame(1, Shift::query()->where('stall_id', $this->stall->id)->where('status', ShiftStatus::Open)->count());

        $this->get('/shifts/'.$shift->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/shifts/Show')
            ->where('shift.status', 'closed')
            ->where('shift.closed_by', 'Thương lái')
            ->where('shift.revenue', 1515000)
            ->where('stats.orders_count', 1)
            ->where('stats.collected', 1000000)
            ->where('stats.new_debt', 515000)
            ->has('counts', 3)
            ->where('counts.0.shrink_qty', 0)
            ->has('lots', 3)
            ->where('lots.0.product_name', 'Cà tím')
            ->where('lots.0.amount', 680000)
            ->where('lots.0.profit', 90000));

        // Chốt lần nữa ca đã chốt: báo lỗi, không chốt nhầm ca mới của vựa.
        $this->act('post', '/shifts/'.$shift->id.'/close')->assertRedirect('/')->assertSessionHas('error');
        $this->assertSame(1, Shift::query()->where('stall_id', $this->stall->id)->where('status', ShiftStatus::Closed)->count());
    }

    public function test_shrinkage_report_says_when_the_period_has_more_rows_than_it_loads(): void
    {
        $shift = app(ShiftService::class)->current($this->stall);
        $this->at('2026-12-09 09:30');
        $this->signIn($this->admin);

        $this->act('post', '/shifts/'.$shift->id.'/close', ['lines' => [
            ['lot_id' => $this->lots['Cà tím']->id, 'book_qty' => 80, 'counted_qty' => 78, 'note' => 'Dập 2 kg'],
            ['lot_id' => $this->lots['Su su']->id, 'book_qty' => 120, 'counted_qty' => 114, 'note' => 'Héo 6 kg'],
            ['lot_id' => $this->lots['Bắp cải']->id, 'book_qty' => 142, 'counted_qty' => 142],
        ]])->assertRedirect('/shifts/'.$shift->id);

        $this->get('/reports/shrinkage')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('rows', 2)
            ->where('by_stall.0.shrink_qty', 8)
            ->where('truncated_at', null));

        // Giới hạn còn một dòng: số tổng chỉ tính trên dòng đã tải, nên trang phải được báo là chưa đủ.
        config(['market.report_row_limit' => 1]);
        $this->get('/reports/shrinkage')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('rows', 1)
            ->where('by_stall.0.lines_count', 1)
            ->where('truncated_at', 1));
    }

    public function test_close_on_behalf_with_counted_stock_records_shrinkage(): void
    {
        $shift = app(ShiftService::class)->current($this->stall);
        $this->at('2026-12-09 09:30');
        $this->signIn($this->admin);

        $lines = [
            ['lot_id' => $this->lots['Cà tím']->id, 'book_qty' => 80, 'counted_qty' => 80],
            ['lot_id' => $this->lots['Su su']->id, 'book_qty' => 120, 'counted_qty' => 114],
            ['lot_id' => $this->lots['Bắp cải']->id, 'book_qty' => 142, 'counted_qty' => 142],
        ];

        // Có hao hụt mà thiếu ghi chú thì bị từ chối.
        $this->act('post', '/shifts/'.$shift->id.'/close', ['lines' => $lines])->assertRedirect('/')->assertSessionHas('error');
        $this->assertSame(ShiftStatus::Open, $shift->refresh()->status);

        $lines[1]['note'] = 'Héo 6 kg';
        $this->act('post', '/shifts/'.$shift->id.'/close', ['lines' => $lines])->assertRedirect('/shifts/'.$shift->id);

        $this->assertSame(6000, $shift->refresh()->shrink_qty);
        $this->assertSame(114000, $this->remaining('Su su'));

        // Danh sách ca ghi hao hụt kèm đơn vị gốc, ở dòng ca vừa chốt và ở dải chỉ số đầu trang.
        $this->get('/shifts?status=closed')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('shifts.data', 1)
            ->where('shifts.data.0.shrink_qty', 6)
            ->where('shifts.data.0.shrink_units', [['unit' => 'kg', 'qty' => 6]])
            ->where('summary.closed_today.count', 1)
            ->where('summary.closed_today.shrink_units', [['unit' => 'kg', 'qty' => 6]]));

        $this->get('/reports/shrinkage')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/reports/Shrinkage')
            ->has('rows', 1)
            ->where('rows.0.product_name', 'Su su')
            ->where('rows.0.shrink_qty', 6)
            ->where('rows.0.note', 'Héo 6 kg')
            ->where('rows.0.closed_by', 'Thương lái')
            ->where('rows.0.stall.code', 'A1')
            ->where('by_stall.0.shrink_qty', 6)
            ->where('truncated_at', null)
            ->has('products', 3)
            ->where('filters.product_id', null));

        // Lọc theo sản phẩm: Cà tím không hao hụt nên báo cáo trống, Su su thì còn đúng một dòng.
        $this->get('/reports/shrinkage?product_id='.$this->products['Cà tím']->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('rows', [])
            ->where('by_stall', []));
        $this->get('/reports/shrinkage?product_id='.$this->products['Su su']->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('rows', 1)
            ->where('filters.product_id', (string) $this->products['Su su']->id));
    }

    public function test_shift_close_needs_due_date_permission_and_scope(): void
    {
        $shift = app(ShiftService::class)->current($this->stall);

        // Ca của hôm nay chưa tới lúc chốt.
        $this->signIn($this->admin)->act('post', '/shifts/'.$shift->id.'/close')->assertRedirect('/')->assertSessionHas('error');

        $this->at('2026-12-09 09:30');
        $this->signIn($this->makeWholesale('warehouse'))->act('post', '/shifts/'.$shift->id.'/close')->assertForbidden();
        $this->signIn($this->makeWholesale('warehouse', [$this->stallB], ['shifts' => 2]))->act('post', '/shifts/'.$shift->id.'/close')->assertNotFound();
        $this->get('/shifts/'.$shift->id)->assertNotFound();
        $this->get('/shifts?close='.$shift->id)->assertNotFound();

        $this->assertSame(ShiftStatus::Open, $shift->refresh()->status);
    }
}
