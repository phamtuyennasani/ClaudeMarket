<?php

namespace Tests\Feature\Crm;

use App\Models\Receipt;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\PayableService;
use Inertia\Testing\AssertableInertia;

/**
 * Tổng quan thương lái và Tổng quan NCC, hai trang cạnh Tổng quan vựa trong nhóm Tổng quan. Bộ test đứng ở 13:42 ngày
 * 08/12/2026; phiếu nhận trong bài tính vào ngày đó.
 */
class OverviewPagesTest extends CrmWebTestCase
{
    /** Phiếu Sạp A1: 5 bịch Su su (cho lái 80.000đ, vốn 60.000đ) và 2 thùng Cà tím chưa có giá vốn. */
    private function hubReceipt(): Receipt
    {
        return $this->receivedReceipt($this->stall, [
            ['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000, 60000],
            ['Cà tím', 'Thùng 20 kg', 2, 'Lâm Đồng', 340000, 300000, null],
        ]);
    }

    public function test_hub_overview_shows_profit_by_receiving_day_and_receipts(): void
    {
        $this->hubReceipt();
        $this->sendReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 3, 'Đà Lạt']]);

        $this->signIn($this->admin)->get('/overview/hub')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/overview/Hub')
            ->where('filters.from', '2026-12-02')
            ->where('filters.to', '2026-12-08')
            ->where('filters.previous_from', '2026-11-25')
            // Chỉ dòng đủ hai giá được tính: 5 × (80.000 − 60.000).
            ->where('hub.profit', 100000)
            ->where('hub.previous_profit', null)
            ->where('hub.lots_count', 2)
            ->where('hub.missing_prices', 1)
            ->where('hub.bao_value', 400000)
            ->where('hub.cost_value', 300000)
            ->where('hub.by_day.0.date', '2026-12-08')
            ->where('hub.by_stall.0.stall_name', 'Sạp A1')
            ->where('hub.by_supplier.0.profit', 100000)
            // Nhà cung cấp chưa có dòng đủ giá đứng sau.
            ->where('hub.by_supplier.1.profit', null)
            ->where('hub.by_product.0.product_name', 'Su su')
            ->where('receipts.total', 2)
            ->where('receipts.by_status.received', 1)
            ->where('receipts.by_status.waiting', 1)
            ->where('receipts.received_in_period', 1));

        // Lọc theo Sạp A2: chưa nhận hàng nên chưa có lợi nhuận.
        $this->get('/overview/hub?stall_id='.$this->stallB->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('hub.profit', null)
            ->where('hub.lots_count', 0)
            ->where('receipts.total', 1)
            ->where('receipts.received_in_period', 0));
    }

    public function test_hub_overview_hides_the_blocks_the_viewer_cannot_see(): void
    {
        $this->hubReceipt();

        // Thủ kho xem phiếu nhập nhưng không xem giá vốn.
        $this->signIn($this->makeWholesale('warehouse'))->get('/overview/hub')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('hub', null)
            ->where('receipts.total', 1));

        $this->signIn($this->makeWholesale('accountant'))->get('/overview/hub')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('hub.profit', 100000)
            ->where('receipts.total', 1));

        // Không xem được mục nào trong hai mục: trang 403 kèm lý do.
        $none = array_fill_keys(array_keys(CrmAccess::FEATURES), 0);
        $this->signIn($this->makeWholesale('viewer', levels: $none))->get('/overview/hub')
            ->assertForbidden()
            ->assertSee('Lợi nhuận thương lái');

        // Vựa ngoài phạm vi: coi như không tồn tại.
        $this->signIn($this->makeWholesale('warehouse', [$this->stallB]))->get('/overview/hub?stall_id='.$this->stall->id)
            ->assertNotFound();
    }

    public function test_supplier_overview_shows_bought_paid_and_owed_per_supplier(): void
    {
        // 5 bịch Su su vốn 60.000đ = 300.000đ (sẽ trả); 2 thùng Cà tím vốn 250.000đ = 500.000đ (còn nợ);
        // một phiếu nữa thiếu giá vốn: chờ, chưa tính tiền.
        $paidReceipt = $this->receivedReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000, 60000]]);
        $this->receivedReceipt($this->stall, [['Cà tím', 'Thùng 20 kg', 2, 'Đà Lạt', 340000, 300000, 250000]]);
        $this->receivedReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 1, 'Lâm Đồng', 95000, 80000, null]]);
        app(PayableService::class)->markPaid($this->admin, [
            ['receipt_id' => $paidReceipt->id, 'supplier_id' => $this->suppliers['Đà Lạt']->id],
        ], '2026-12-08', null);

        $this->signIn($this->admin)->get('/overview/suppliers')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/overview/Suppliers')
            // Mặc định 30 ngày.
            ->where('filters.from', '2026-11-09')
            ->where('filters.to', '2026-12-08')
            ->where('summary.unpaid_amount', 500000)
            ->where('summary.unpaid_count', 1)
            ->where('summary.unpaid_suppliers', 1)
            ->where('summary.waiting_count', 1)
            ->where('summary.oldest.supplier_id', $this->suppliers['Đà Lạt']->id)
            ->where('summary.bought_amount', 800000)
            ->where('summary.bought_waiting_count', 1)
            ->where('summary.previous_bought_amount', 0)
            ->where('summary.paid_amount', 300000)
            ->where('summary.paid_count', 1)
            // Không chọn hình thức: tiền mặt.
            ->where('summary.paid_transfer_amount', 0)
            ->has('by_day', 30)
            ->where('by_day.29', ['date' => '2026-12-08', 'bought' => 800000, 'paid' => 300000])
            ->has('suppliers', 2)
            ->where('suppliers.0.name', 'Vườn rau Đà Lạt')
            ->where('suppliers.0.unpaid_amount', 500000)
            ->where('suppliers.0.bought_amount', 800000)
            ->where('suppliers.0.paid_amount', 300000)
            ->where('suppliers.1.waiting_count', 1)
            ->where('suppliers.1.unpaid_amount', 0)
            // Sản phẩm đã giao: Su su 6 bịch (5 + 1) = 60 kg, chỉ 5 bịch có giá vốn; Cà tím 2 thùng = 40 kg.
            ->has('products', 2)
            ->where('products.0', [
                'product_id' => $this->products['Cà tím']->id, 'name' => 'Cà tím', 'base_unit' => 'kg', 'qty' => 40,
                'lots_count' => 1, 'missing_cost' => 0, 'amount' => 500000, 'suppliers_count' => 1,
            ])
            ->where('products.1.name', 'Su su')
            ->where('products.1.qty', 60)
            ->where('products.1.lots_count', 2)
            ->where('products.1.missing_cost', 1)
            ->where('products.1.amount', 300000)
            ->where('products.1.suppliers_count', 2));

        // Lọc theo Hợp tác xã Lâm Đồng: chỉ còn khoản chờ giá vốn của nhà cung cấp này.
        $lamDong = $this->suppliers['Lâm Đồng']->id;
        $this->get('/overview/suppliers?supplier_id='.$lamDong)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters.supplier_id', $lamDong)
            ->where('filters.stall_id', null)
            ->where('supplier_options.0.name', 'Hợp tác xã Lâm Đồng')
            ->where('summary.unpaid_amount', 0)
            ->where('summary.waiting_count', 1)
            ->where('summary.bought_amount', 0)
            ->where('summary.paid_amount', 0)
            ->has('suppliers', 1)
            ->where('suppliers.0.id', $lamDong)
            ->has('products', 1)
            ->where('products.0.qty', 10)
            ->where('products.0.amount', 0)
            ->where('products.0.missing_cost', 1));

        // Lọc theo Vườn rau Đà Lạt: còn nợ 500.000đ, đã trả 300.000đ.
        $this->get('/overview/suppliers?supplier_id='.$this->suppliers['Đà Lạt']->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary.unpaid_amount', 500000)
            ->where('summary.waiting_count', 0)
            ->where('summary.paid_amount', 300000)
            ->has('suppliers', 1));

        // Nhà cung cấp không tồn tại.
        $this->get('/overview/suppliers?supplier_id=999999')->assertNotFound();

        // Kỳ trước khi có hàng: không nhập, không trả, nợ vẫn là số hiện tại.
        $this->get('/overview/suppliers?from=2026-11-01&to=2026-11-30')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary.bought_amount', 0)
            ->where('summary.paid_amount', 0)
            ->where('summary.unpaid_amount', 500000)
            ->where('products', []));
    }

    public function test_supplier_overview_needs_the_payables_permission_and_stays_in_scope(): void
    {
        $this->receivedReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000, 60000]]);

        $this->signIn($this->makeWholesale('warehouse'))->get('/overview/suppliers')->assertForbidden();

        $this->signIn($this->makeWholesale('accountant', [$this->stallB]))->get('/overview/suppliers')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('summary.unpaid_amount', 0)
                ->where('summary.bought_amount', 0)
                ->where('suppliers', []));
    }
}
