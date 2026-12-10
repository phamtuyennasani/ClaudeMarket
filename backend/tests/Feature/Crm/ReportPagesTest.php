<?php

namespace Tests\Feature\Crm;

use App\Services\DebtService;
use Inertia\Testing\AssertableInertia;

/**
 * T15 đến T18 Báo cáo qua trình duyệt: lợi nhuận đầu mối cần quyền giá vốn,
 * ba báo cáo còn lại theo quyền báo cáo sạp, tất cả chỉ tính sạp trong phạm vi.
 */
class ReportPagesTest extends CrmWebTestCase
{
    public function test_hub_profit_report_by_received_date(): void
    {
        $this->receivedReceipt($this->stall, [
            ['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000, 60000],
            ['Cà tím', 'Thùng 20 kg', 3, 'Lâm Đồng', 340000, 295000],
        ]);
        $this->receivedReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 2, 'Đà Lạt', 95000, 80000, 70000]]);

        $this->signIn($this->admin)->get('/reports/hub-profit')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/reports/HubProfit')
            // Không chọn ngày thì báo cáo lấy 7 ngày gần nhất, như bộ mẫu.
            ->where('filters.from', '2026-12-02')
            ->where('filters.to', '2026-12-08')
            ->has('report.rows', 3)
            // Cà tím thiếu giá vốn: ghi rõ là thiếu giá, không cộng vào tổng như lợi nhuận bằng 0.
            ->where('report.summary', ['lots_count' => 3, 'missing_prices' => 1, 'profit' => 120000])
            ->where('report.by_day.0.date', '2026-12-08')
            ->where('report.by_stall.0.stall_name', 'Sạp A1')
            ->where('report.by_stall.0.profit', 100000)
            ->where('report.by_stall.1.profit', 20000)
            ->where('report.by_supplier.0.supplier_name', 'Vườn rau Đà Lạt')
            ->where('report.by_supplier.0.profit', 120000)
            ->where('report.by_supplier.1.profit', null)
            ->where('report.by_product.0.product_name', 'Su su')
            ->has('products', 3)
            ->has('suppliers', 2));

        $this->get('/reports/hub-profit?stall_id='.$this->stallB->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('report.summary', ['lots_count' => 1, 'missing_prices' => 0, 'profit' => 20000]));
        $this->get('/reports/hub-profit?supplier_id='.$this->suppliers['Lâm Đồng']->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('report.summary.profit', null)
            ->where('report.summary.missing_prices', 1));
        $this->get('/reports/hub-profit?from=2026-12-01&to=2026-12-07')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('report.rows', []));
    }

    public function test_hub_profit_needs_cost_permission_and_scope(): void
    {
        $this->receivedReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000, 60000]]);

        $this->signIn($this->makeWholesale('warehouse'))->get('/reports/hub-profit')->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('crm/Forbidden')
                ->where('title', 'Lợi nhuận đầu mối')
                ->where('needsCost', true));
        $this->signIn($this->makeWholesale('accountant', cost: false))->get('/reports/hub-profit')->assertForbidden();
        // Có quyền giá vốn nhưng không được cấp báo cáo này.
        $this->signIn($this->makeWholesale('accountant', levels: ['reports_hub' => 0]))->get('/reports/hub-profit')->assertForbidden();

        $scoped = $this->makeWholesale('accountant', [$this->stallB]);
        $this->signIn($scoped)->get('/reports/hub-profit')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('report.rows', [])
            ->where('report.summary.profit', null));
        $this->get('/reports/hub-profit?stall_id='.$this->stall->id)->assertNotFound();
    }

    public function test_stall_revenue_report_splits_money_from_sales_and_from_old_debt(): void
    {
        // Đơn 1.515.000đ, khách đưa 1.000.000đ, ghi nợ 515.000đ; sau đó khách trả 200.000đ nợ cũ.
        $sale = $this->sell();
        app(DebtService::class)->collect($this->stall, $this->staff, (int) $sale->customer_id, 200000);

        $this->signIn($this->admin)->get('/reports/stall-revenue')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('report.totals.sales_paid', 1000000)
            ->where('report.totals.debt_collected', 200000)
            ->where('report.totals.cash_refunded', 0)
            ->where('report.totals.collected', 1200000)
            ->where('report.by_stall.0.stall_code', 'A1')
            ->where('report.by_stall.0.sales_paid', 1000000)
            ->where('report.by_stall.0.debt_collected', 200000)
            ->where('report.by_shift.0.sales_paid', 1000000)
            ->where('report.by_shift.0.debt_collected', 200000));
    }

    public function test_stall_revenue_report(): void
    {
        $this->sell();
        $this->sell(1515000);

        $this->signIn($this->makeWholesale('viewer'))->get('/reports/stall-revenue')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/reports/StallRevenue')
            ->where('report.totals.orders_count', 2)
            ->where('report.totals.revenue', 3030000)
            ->where('report.totals.collected', 2515000)
            ->where('report.totals.new_debt', 515000)
            // Mỗi đơn: Cà tím lãi 90.000đ, Su su lãi 75.000đ, Bắp cải lãi 75.000đ.
            ->where('report.totals.profit', 480000)
            ->has('report.by_day', 7)
            ->where('report.by_day.6.date', '2026-12-08')
            ->where('report.by_day.6.revenue', 3030000)
            ->has('report.by_stall', 1)
            ->where('report.by_stall.0.stall_code', 'A1')
            ->where('report.by_shift.0.work_date', '2026-12-08')
            ->where('report.by_shift.0.status', 'open')
            ->where('report.by_product.0.product_name', 'Cà tím')
            ->where('report.by_product.0.revenue', 1360000)
            ->where('report.by_product.0.base_qty', 80)
            ->where('report.by_product.0.profit', 180000)
            ->where('report.by_customer.0.customer_name', 'Quán cơm Út Mười')
            ->where('report.by_customer.0.orders_count', 2)
            ->where('report.by_customer.0.revenue', 3030000)
            ->where('report.by_customer.0.new_debt', 515000));

        $this->get('/reports/stall-revenue?stall_id='.$this->stallB->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('report.totals.revenue', 0)
            ->where('report.by_product', [])
            ->where('report.by_customer', []));
    }

    public function test_lot_profit_report_shows_hub_profit_only_with_cost_permission(): void
    {
        $receipt = $this->receivedReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000, 60000]]);
        $lot = $this->lotOf($receipt, 'Su su');

        $response = $this->signIn($this->makeWholesale('viewer'))->get('/reports/lot-profit?from=2026-12-08&to=2026-12-08')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/reports/LotProfit')
            ->has('lots', 1)
            ->where('lots.0.id', $lot->id)
            ->where('lots.0.received_units', 5)
            ->where('lots.0.remaining_units', 5)
            ->where('lots.0.sold_amount', 0)
            ->where('lots.0.stall_profit', 0)
            ->missing('lots.0.cost_price')
            ->missing('lots.0.hub_profit')
            ->missing('summary.hub_profit')
            ->where('summary.lots_count', 1));
        $this->assertStringNotContainsString('60000', (string) json_encode($response->inertiaProps('lots')));

        $this->signIn($this->admin)->get('/reports/lot-profit?from=2026-12-08&to=2026-12-08')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('lots.0.cost_price', 60000)
            ->where('lots.0.hub_profit', 100000)
            ->where('summary.hub_profit', 100000)
            ->where('summary.missing_hub_prices', 0));

        // Mặc định 7 ngày: thêm ba lô có sẵn của Sạp A1, chưa có giá vốn nên lợi nhuận đầu mối để trống.
        $this->get('/reports/lot-profit')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('lots', 4)
            ->where('summary.hub_profit', 100000)
            ->where('summary.missing_hub_prices', 3));
    }

    public function test_lot_profit_report_says_when_the_period_has_more_lots_than_it_loads(): void
    {
        $newest = $this->lotOf($this->receivedReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000, 60000]]), 'Su su');
        $this->signIn($this->admin);

        // Bảy ngày gần nhất có bốn lô. Tải đủ thì không báo gì.
        config(['market.report_row_limit' => 4]);
        $this->get('/reports/lot-profit')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('lots', 4)
            ->where('truncated_at', null));

        // Giới hạn còn ba lô: giữ ba lô nhận gần nhất và báo rõ giới hạn để trang nhắc người xem.
        config(['market.report_row_limit' => 3]);
        $this->get('/reports/lot-profit')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('lots', 3)
            ->where('lots.0.id', $newest->id)
            ->where('summary.lots_count', 3)
            ->where('truncated_at', 3));

        // Lọc hẹp lại cho vừa giới hạn thì hết báo.
        $this->get('/reports/lot-profit?supplier_id='.$newest->supplier_id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('lots', 1)
            ->where('truncated_at', null));
    }

    public function test_stall_reports_follow_permission_and_scope(): void
    {
        $this->sell();

        $none = $this->makeWholesale('viewer', levels: ['reports_stall' => 0]);
        $this->signIn($none);
        foreach (['/reports/stall-revenue', '/reports/lot-profit', '/reports/shrinkage'] as $url) {
            $this->get($url)->assertForbidden();
        }

        $scoped = $this->makeWholesale('viewer', [$this->stallB]);
        $this->signIn($scoped)->get('/reports/stall-revenue')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('report.totals.revenue', 0));
        $this->get('/reports/lot-profit')->assertInertia(fn (AssertableInertia $page) => $page->where('lots', []));
        $this->get('/reports/shrinkage')->assertInertia(fn (AssertableInertia $page) => $page->where('rows', []));
        foreach (['/reports/stall-revenue', '/reports/lot-profit', '/reports/shrinkage'] as $url) {
            $this->get($url.'?stall_id='.$this->stall->id)->assertNotFound();
        }
    }
}
