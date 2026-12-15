<?php

namespace Tests\Feature\Crm;

use App\Services\ReturnService;
use Inertia\Testing\AssertableInertia;

/**
 * Mở từng trang với đủ mọi ô lọc để chắc không ô nào làm hỏng truy vấn,
 * và kiểm các dữ liệu chỉ tải khi trang hỏi tới (ô chọn lô, ô chọn sản phẩm).
 */
class PageFiltersTest extends CrmWebTestCase
{
    public function test_every_page_accepts_all_of_its_filters(): void
    {
        $sale = $this->sell();
        app(ReturnService::class)->create($this->stall, $this->staff, $sale->id, [['sale_line_id' => $sale->lines()->firstOrFail()->id, 'quantity' => 1]]);
        $receipt = $this->receivedReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000, 60000]]);
        $this->at('2026-12-09 09:30');
        $this->closeShift($this->stall);

        $stall = 'stall_id='.$this->stall->id;
        $dates = 'from=2026-12-01&to=2026-12-09';
        $product = 'product_id='.$this->products['Su su']->id;
        $supplier = 'supplier_id='.$this->suppliers['Đà Lạt']->id;

        $urls = [
            "/?$stall&$dates",
            "/receipts?q=PN&status=received&$supplier&$stall&$dates&overdue=1&per_page=5&page=1",
            "/stock?q=su&$stall&$product&aging=1&include_empty=1",
            "/stock/closed?$stall&date=2026-12-08",
            "/adjustments?q=su&$stall&direction=down&$dates",
            "/sales?q=ut&$stall&customer_id={$this->customer->id}&shift_id={$sale->shift_id}&payment_status=partial&$dates",
            "/returns?q=ut&$stall&$dates",
            "/shifts?$stall&status=closed&$dates",
            "/customers?q=ut&$stall&owing=1&include_inactive=1",
            "/customers/{$this->customer->id}?page=2",
            "/payables?tab=paid&$stall&$supplier&$dates",
            "/payables?tab=unpaid&$stall&$supplier&$dates",
            "/reports/hub-profit?$stall&$product&$supplier&$dates",
            "/reports/stall-revenue?$stall&$dates",
            "/reports/lot-profit?$stall&$product&$supplier&$dates",
            "/reports/shrinkage?$stall&$dates",
            '/catalog/stalls?q=a1',
            "/catalog/staff?q=mai&$stall&status=active",
            '/catalog/products?q=su&status=active',
            '/catalog/suppliers?q=0263&status=stopped',
            '/notifications?unread=1&tab=sent',
            "/activity?$stall&user_id={$this->staff->id}&group=receipt&$dates",
            '/settings',
            '/team',
        ];

        $this->signIn($this->admin);
        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        // Phiếu đã nhận hôm 08/12, hạn giá cho lái chưa tới nên chưa quá hạn.
        $this->get('/receipts?overdue=1')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('receipts.data', 0)
            ->where('filters.overdue', true));
        $this->get('/receipts?from=2026-12-08&to=2026-12-08')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('receipts.data', 1)
            ->where('receipts.data.0.id', $receipt->id));
        $this->get('/shifts?status=closed')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('shifts.data', 1)
            ->where('shifts.data.0.closed_by', 'Trần Thị Mai'));
    }

    public function test_option_lists_load_only_when_the_page_asks(): void
    {
        $receipt = $this->receivedReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);
        $lot = $this->lotOf($receipt, 'Su su');

        $this->signIn($this->admin)->get('/stock')->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('products')
            ->reloadOnly('products', fn (AssertableInertia $reload) => $reload->has('products', 3)));

        // Ô chọn lô của hộp Tạo điều chỉnh: lô mới nhận đứng đầu, kèm số còn lại theo quy cách.
        $this->get('/adjustments')->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('lots')
            ->reloadOnly('lots', fn (AssertableInertia $reload) => $reload
                ->has('lots', 4)
                ->where('lots.0.id', $lot->id)
                ->where('lots.0.stall.code', 'A2')
                ->where('lots.0.remaining_units', 5)));

        // Người chỉ phụ trách Sạp A2 chỉ được chọn lô của Sạp A2.
        $this->signIn($this->makeWholesale('viewer', [$this->stallB]))->get('/adjustments')->assertInertia(fn (AssertableInertia $page) => $page
            ->reloadOnly('lots', fn (AssertableInertia $reload) => $reload->has('lots', 1)));
    }
}
