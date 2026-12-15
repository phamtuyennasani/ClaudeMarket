<?php

namespace Tests\Feature\Crm;

use App\Models\Receipt;
use App\Services\Crm\AdjustmentService;
use App\Services\Crm\HubProfitService;
use App\Services\Crm\ReceiptAdminService;

class HubProfitServiceTest extends CrmTestCase
{
    private HubProfitService $service;

    private Receipt $first;

    private Receipt $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(HubProfitService::class);

        // 02:00 sáng 07/12 giờ chợ vẫn là ngày 06/12 theo giờ UTC: ngày nhận phải tính theo giờ chợ.
        $this->at('2026-12-07 02:00');
        $this->first = $this->receivedReceipt($this->stall, [
            ['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000, 300000, 250000],
            ['Su su', 'Bịch 10 kg', 20, 'Lâm Đồng', 95000, 80000],
        ]);

        $this->at('2026-12-08 13:42');
        $this->second = $this->receivedReceipt($this->stallB, [
            ['Bắp cải', 'Ký', 100, 'Đà Lạt', 12000, 9500, 8000],
        ]);
        // Phiếu chưa nhận và ba lô có sẵn không qua phiếu thì không vào báo cáo.
        $this->sendReceipt($this->stallB, [['Cà tím', 'Thùng 20 kg', 3, 'Lâm Đồng', 340000, 300000, 250000]]);
    }

    /** @return array<string, array<string, mixed>> */
    private function rowsByProduct(array $report): array
    {
        return collect($report['rows'])->keyBy('product_name')->all();
    }

    public function test_profit_is_bao_minus_cost_times_the_net_received_quantity(): void
    {
        $report = $this->service->report($this->admin);
        $rows = $this->rowsByProduct($report);

        $this->assertCount(3, $report['rows']);

        $this->assertSame(10 * 300000, $rows['Cà tím']['bao_value']);
        $this->assertSame(10 * 250000, $rows['Cà tím']['cost_value']);
        $this->assertSame(500000, $rows['Cà tím']['profit']);
        $this->assertSame('complete', $rows['Cà tím']['price_status']);
        $this->assertEquals(200, $rows['Cà tím']['net_received_qty']);
        $this->assertSame($this->first->code, $rows['Cà tím']['receipt_code']);
        $this->assertSame('2026-12-07', $rows['Cà tím']['received_date']);
        $this->assertSame('Sạp A1', $rows['Cà tím']['stall_name']);
        $this->assertSame('Vườn rau Đà Lạt', $rows['Cà tím']['supplier_name']);

        $this->assertSame(150000, $rows['Bắp cải']['profit']);
        $this->assertSame('2026-12-08', $rows['Bắp cải']['received_date']);
    }

    public function test_a_lot_missing_a_price_is_reported_as_missing_never_zero(): void
    {
        $report = $this->service->report($this->admin);
        $suSu = $this->rowsByProduct($report)['Su su'];

        $this->assertSame(20 * 80000, $suSu['bao_value']);
        $this->assertNull($suSu['cost_value']);
        $this->assertNull($suSu['profit']);
        $this->assertSame('missing', $suSu['price_status']);

        // Tổng chỉ cộng lô đủ giá và nói rõ còn thiếu mấy lô.
        $this->assertSame(['lots_count' => 3, 'missing_prices' => 1, 'profit' => 650000], $report['summary']);

        // Không có lô nào đủ giá thì tổng cũng là thiếu giá, không phải 0.
        $onlyMissing = $this->service->report($this->admin, ['supplier_id' => $this->suppliers['Lâm Đồng']->id]);
        $this->assertSame(['lots_count' => 1, 'missing_prices' => 1, 'profit' => null], $onlyMissing['summary']);

        // Thiếu giá cho lái cũng là thiếu giá.
        $this->lotOf($this->second, 'Bắp cải')->forceFill(['bao_price' => null])->save();
        $bapCai = $this->rowsByProduct($this->service->report($this->admin))['Bắp cải'];
        $this->assertNull($bapCai['profit']);
        $this->assertSame(100 * 8000, $bapCai['cost_value']);

        $this->assertSame([], $this->service->report($this->admin, ['product_id' => 999999])['rows']);
    }

    public function test_short_receipts_and_adjustments_change_the_quantity(): void
    {
        $short = $this->receivedReceipt($this->stall, [
            ['Bắp cải', 'Ký', 100, 'Lâm Đồng', 12000, 9500, 8000],
        ], ['Bắp cải' => 90]);

        $row = collect($this->service->report($this->admin)['rows'])->firstWhere('receipt_id', $short->id);
        $this->assertSame(90 * 1500, $row['profit']);

        app(AdjustmentService::class)->create($this->admin, $this->lotOf($this->first, 'Cà tím')->id, -1, 'Trả lại một thùng dập');
        app(AdjustmentService::class)->create($this->admin, $this->lotOf($short, 'Bắp cải')->id, 2.5, 'Cân lại dư');

        $report = $this->service->report($this->admin);
        $this->assertSame(9 * 50000, $this->rowsByProduct($report)['Cà tím']['profit']);
        $this->assertEquals(180, $this->rowsByProduct($report)['Cà tím']['net_received_qty']);
        $this->assertSame((int) (92.5 * 1500), collect($report['rows'])->firstWhere('receipt_id', $short->id)['profit']);
    }

    public function test_completed_receipts_stay_in_the_report(): void
    {
        $this->setPrices($this->first, ['Su su' => ['cost' => 70000]]);
        app(ReceiptAdminService::class)->complete($this->admin, $this->first);

        $summary = $this->service->report($this->admin, ['stall_id' => $this->stall->id])['summary'];

        $this->assertSame(['lots_count' => 2, 'missing_prices' => 0, 'profit' => 500000 + 20 * 10000], $summary);
    }

    public function test_totals_by_stall_and_by_day(): void
    {
        $report = $this->service->report($this->admin);

        $this->assertSame([
            ['stall_id' => $this->stall->id, 'stall_name' => 'Sạp A1', 'lots_count' => 2, 'missing_prices' => 1, 'profit' => 500000],
            ['stall_id' => $this->stallB->id, 'stall_name' => 'Sạp A2', 'lots_count' => 1, 'missing_prices' => 0, 'profit' => 150000],
        ], $report['by_stall']);

        $this->assertSame([
            ['date' => '2026-12-07', 'lots_count' => 2, 'missing_prices' => 1, 'profit' => 500000],
            ['date' => '2026-12-08', 'lots_count' => 1, 'missing_prices' => 0, 'profit' => 150000],
        ], $report['by_day']);
    }

    public function test_filters_by_stall_product_supplier_and_received_date(): void
    {
        $names = fn (array $filters): array => array_column($this->service->report($this->admin, $filters)['rows'], 'product_name');

        $this->assertSame(['Cà tím', 'Su su'], $names(['stall_id' => $this->stall->id]));
        $this->assertSame(['Su su'], $names(['product_id' => $this->products['Su su']->id]));
        $this->assertSame(['Cà tím', 'Bắp cải'], $names(['supplier_id' => $this->suppliers['Đà Lạt']->id]));

        $this->assertSame(['Bắp cải'], $names(['from' => '2026-12-08']));
        $this->assertSame(['Cà tím', 'Su su'], $names(['to' => '2026-12-07']));
        $this->assertSame(['Cà tím', 'Su su'], $names(['from' => '2026-12-07', 'to' => '2026-12-07']));
        $this->assertSame([], $names(['to' => '2026-12-06']));
        $this->assertSame([], $names(['from' => '2026-12-09']));
        $this->assertSame(['Cà tím'], $names(['stall_id' => $this->stall->id, 'supplier_id' => $this->suppliers['Đà Lạt']->id, 'from' => '2026-12-01', 'to' => '2026-12-31']));
    }

    public function test_only_users_with_hub_report_and_cost_permission_may_view(): void
    {
        foreach ([
            'nhân viên kho' => $this->makeWholesale('warehouse'),
            'người chỉ xem' => $this->makeWholesale('viewer'),
            'kế toán bị tắt giá vốn' => $this->makeWholesale('accountant', cost: false),
            'kế toán bị tắt báo cáo thương lái' => $this->makeWholesale('accountant', levels: ['reports_hub' => 0]),
            'nhân viên vựa' => $this->staff,
        ] as $name => $user) {
            $error = $this->assertDomainError('HUB_PROFIT_FORBIDDEN', fn () => $this->service->report($user));
            $this->assertSame(403, $error->status, $name);
        }

        $this->assertSame(650000, $this->service->report($this->makeWholesale('accountant'))['summary']['profit']);
    }

    public function test_report_follows_the_stall_scope(): void
    {
        $scoped = $this->makeWholesale('accountant', [$this->stallB]);

        $report = $this->service->report($scoped);

        $this->assertSame(['Bắp cải'], array_column($report['rows'], 'product_name'));
        $this->assertSame(150000, $report['summary']['profit']);
        // Lọc sang vựa ngoài phạm vi thì không ra gì.
        $this->assertSame([], $this->service->report($scoped, ['stall_id' => $this->stall->id])['rows']);
    }
}
