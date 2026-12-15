<?php

namespace Tests\Feature\Crm;

use App\Enums\PaymentMethod;
use App\Services\Crm\CrmAccess;
use App\Services\DebtService;
use App\Services\SaleService;
use Inertia\Testing\AssertableInertia;

/**
 * T02 Tổng quan vựa: ai dùng CRM cũng mở được, nhưng mỗi khối chỉ có dữ liệu khi người xem
 * có quyền ở chức năng tương ứng và chỉ tính các vựa trong phạm vi. Lợi nhuận thương lái, phiếu nhập và nợ nhà
 * cung cấp nằm ở hai trang Tổng quan khác, xem OverviewPagesTest.
 */
class DashboardPageTest extends CrmWebTestCase
{
    public function test_owner_sees_every_block_for_the_last_seven_days(): void
    {
        $this->sell();

        $this->signIn($this->admin)->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/Dashboard')
            ->where('filters.from', '2026-12-02')
            ->where('filters.to', '2026-12-08')
            ->where('filters.previous_from', '2026-11-25')
            ->where('filters.previous_to', '2026-12-01')
            ->where('filters.stall_id', null)
            ->where('sales.totals.orders_count', 1)
            ->where('sales.totals.revenue', 1515000)
            ->where('sales.totals.collected', 1000000)
            ->where('sales.totals.new_debt', 515000)
            ->where('sales.previous.revenue', 0)
            ->has('sales.by_day', 7)
            ->where('sales.by_day.6.date', '2026-12-08')
            ->where('sales.by_day.6.revenue', 1515000)
            ->where('sales.by_day.0.revenue', 0)
            ->has('sales.previous_by_day', 7)
            ->where('sales.by_stall.0.stall_code', 'A1')
            ->where('sales.by_product.0.name', 'Cà tím')
            ->where('sales.by_product.0.revenue', 680000)
            ->where('sales.other_products_revenue', 0)
            ->missing('hub')
            ->missing('receipts')
            ->missing('payables')
            ->has('stalls', 2)
            ->where('stalls.0.code', 'A1')
            ->where('stalls.0.staff_count', 1)
            ->where('stalls.0.customer_debt', 18915000)
            ->where('stalls.0.lots_count', 3)
            // Lô Cà tím nhận ngày 05/12 đã tồn quá 2 ngày.
            ->where('stalls.0.aging_lots_count', 1)
            ->where('stalls.0.open_shift.work_date', '2026-12-08')
            ->where('stalls.0.open_shift.is_due', false)
            ->where('debtors.total', 18915000)
            ->where('debtors.top.0.name', 'Quán cơm Út Mười')
            ->where('debtors.top.0.stall.code', 'A1')
            ->where('activity.0.action', 'sale.created'));
    }

    public function test_date_range_and_stall_filter_come_from_the_query_string(): void
    {
        $this->sell();

        $this->signIn($this->admin)->get('/?from=2026-12-01&to=2026-12-03&stall_id='.$this->stall->id)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('filters.from', '2026-12-01')
                ->where('filters.to', '2026-12-03')
                ->where('filters.previous_from', '2026-11-28')
                ->where('filters.previous_to', '2026-11-30')
                ->where('filters.stall_id', $this->stall->id)
                ->where('sales.totals.revenue', 0)
                ->has('sales.by_day', 3)
                ->has('stalls', 1));

        // Ngày gõ sai thì bỏ qua, không báo lỗi.
        $this->get('/?from=khong-phai-ngay&to=2026-13-40')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters.to', '2026-12-08'));
    }

    public function test_cash_flow_splits_new_sales_and_debt_collections_by_payment_method(): void
    {
        // Bán mới: 1.000.000đ tiền mặt, rồi một đơn khách chuyển khoản đủ 1.515.000đ.
        $this->sell();
        app(SaleService::class)->create($this->stall, $this->staff, $this->designOrder(1515000) + ['payment_method' => 'transfer']);
        // Thu nợ: 200.000đ tiền mặt và 300.000đ chuyển khoản.
        $debts = app(DebtService::class);
        $debts->collect($this->stall, $this->staff, $this->customer->id, 200000);
        $debts->collect($this->stall, $this->staff, $this->customer->id, 300000, null, PaymentMethod::Transfer);

        $this->signIn($this->admin)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sales.totals.sales_paid', 2515000)
            ->where('sales.totals.sales_paid_transfer', 1515000)
            ->where('sales.totals.debt_collected', 500000)
            ->where('sales.totals.debt_collected_transfer', 300000)
            ->where('sales.totals.cash_refunded', 0)
            ->where('sales.totals.cash_collected', 1200000)
            ->where('sales.totals.transfer_collected', 1815000)
            ->where('sales.totals.collected', 3015000)
            ->where('sales.by_stall.0.debt_collected_transfer', 300000));
    }

    public function test_blocks_follow_the_viewer_permissions(): void
    {
        $this->sell();

        $this->signIn($this->makeWholesale('warehouse'))->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('activity', null)
            ->where('sales.totals.revenue', 1515000)
            ->where('debtors.total', 18915000));

        // Kế toán xem được Nhật ký, kể cả dòng về giá vốn.
        $this->signIn($this->makeWholesale('accountant'))->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('activity'));
    }

    public function test_blocks_only_cover_stalls_in_scope(): void
    {
        $this->sell();
        $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);
        $user = $this->makeWholesale('viewer', [$this->stallB]);

        $this->signIn($user)->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('stalls', 1)
            ->where('stalls.0.code', 'A2')
            ->where('stalls.0.customer_debt', 0)
            ->where('sales.totals.revenue', 0)
            ->where('sales.by_stall', [])
            ->where('debtors.total', 0)
            ->where('debtors.top', [])
            ->where('todo.waiting', []));

        // Lọc theo vựa ngoài phạm vi: coi như vựa không tồn tại.
        $this->get('/?stall_id='.$this->stall->id)->assertNotFound();
    }

    public function test_staff_with_no_permission_still_opens_an_empty_dashboard(): void
    {
        $none = array_fill_keys(array_keys(CrmAccess::FEATURES), 0);
        $user = $this->makeWholesale('viewer', levels: $none);

        $this->signIn($user)->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/Dashboard')
            ->where('todo', [])
            ->where('sales', null)
            ->where('debtors', null)
            ->where('activity', null)
            ->has('stalls', 2)
            ->missing('stalls.0.customer_debt')
            ->missing('stalls.0.lots_count')
            ->missing('stalls.0.open_shift'));
    }
}
