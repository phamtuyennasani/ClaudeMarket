<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Stall;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/**
 * Báo cáo lọc theo sản phẩm và khách: tổng, theo sản phẩm, theo khách, ô chọn sản phẩm.
 *
 * Giá cho lái trong MarketTestCase: Cà tím 295.000đ/thùng 20 kg, Su su 80.000đ/bịch 10 kg, Bắp cải 9.500đ/kg.
 */
class ReportFilterTest extends MarketTestCase
{
    private function sell(?Customer $customer, string $product, int|float $qty, int $price, ?int $cash = null): void
    {
        $this->postJson('/api/v1/sales', [
            'customer_id' => $customer?->id,
            'cash_given' => $cash ?? (int) round($qty * $price),
            'lines' => [['lot_id' => $this->lots[$product]->id, 'quantity' => $qty, 'unit_price' => $price]],
        ])->assertCreated();
    }

    private function nextDay(string $date): void
    {
        Date::setTestNow(CarbonImmutable::parse($date.' 06:12:00', 'Asia/Ho_Chi_Minh'));
        $this->closeShiftCleanly();
        Date::setTestNow(CarbonImmutable::parse($date.' 10:00:00', 'Asia/Ho_Chi_Minh'));
    }

    public function test_unfiltered_report_keeps_the_old_numbers_and_adds_breakdowns(): void
    {
        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();
        $this->sell(null, 'Bắp cải', 10, 12000);

        // Cà tím 680.000 − 590.000, Su su 475.000 − 400.000, Bắp cải 480.000 − 40 × 9.500.
        $profit = 90000 + 75000 + 100000;

        $response = $this->getJson('/api/v1/reports/summary')->assertOk()
            ->assertJsonPath('range', 'shift')
            ->assertJsonPath('from', '2026-12-08')
            ->assertJsonPath('shifts_count', 1)
            ->assertJsonPath('period.kind', 'shift')
            ->assertJsonPath('filtered', false)
            ->assertJsonPath('filters', ['products' => [], 'customers' => []])
            ->assertJsonPath('summary', [
                'orders_count' => 2,
                'revenue' => 1635000,
                'collected' => 1120000,
                'profit' => $profit,
                'new_debt' => 515000,
                'debt_collected' => 0,
                // Hai đơn đều trả tiền mặt.
                'cash_collected' => 1120000,
                'transfer_collected' => 0,
                'collected_ratio' => round(1120000 / 1635000, 4),
                'profit_margin' => round($profit / 1635000, 4),
                'lots_missing_bao_price' => 0,
                'paid_at_sale' => 1120000,
                'revenue_share' => null,
                'sold' => null,
                // Ca đang mở chưa lưu nháp khoản chi nào.
                'spent' => 0,
                'spent_draft' => 0,
            ])
            ->assertJsonPath('revenue_by_shift.0.revenue', 1635000)
            ->assertJsonPath('revenue_by_shift.0.spent', 0)
            ->assertJsonPath('revenue_by_shift.0.profit', $profit)
            ->assertJsonCount(3, 'profit_by_lot')
            ->assertJsonPath('by_product.0', [
                'product_id' => $this->products['Cà tím']->id,
                'name' => 'Cà tím',
                'supplier_names' => [],
                'image_url' => null,
                'base_unit' => 'kg',
                'sold_units' => [['unit' => 'thùng', 'qty' => 2]],
                'sold_base_qty' => 40,
                'revenue' => 680000,
                'revenue_share' => round(680000 / 1635000, 4),
                'profit' => 90000,
                'margin' => round(90000 / 680000, 4),
                'lots_missing_bao_price' => 0,
            ])
            ->assertJsonPath('by_product.1.name', 'Bắp cải')
            ->assertJsonPath('by_product.1.sold_units', [['unit' => 'kg', 'qty' => 40]])
            ->assertJsonPath('by_product.1.profit', 100000)
            ->assertJsonPath('by_product.2.name', 'Su su')
            ->assertJsonPath('by_customer', [
                [
                    'key' => 'retail', 'customer_id' => null, 'name' => 'Khách lẻ', 'kind' => 'retail', 'phone' => null,
                    'orders_count' => 1, 'revenue' => 120000, 'paid_at_sale' => 120000, 'new_debt' => 0, 'debt_collected' => 0,
                    'collected' => 120000, 'cash_collected' => 120000, 'transfer_collected' => 0,
                    'sold_units' => null,
                ],
                [
                    'key' => (string) $this->customer->id, 'customer_id' => $this->customer->id, 'name' => 'Quán cơm Út Mười',
                    'kind' => 'wholesale', 'phone' => '0908555214',
                    'orders_count' => 1, 'revenue' => 1515000, 'paid_at_sale' => 1000000, 'new_debt' => 515000, 'debt_collected' => 0,
                    'collected' => 1000000, 'cash_collected' => 1000000, 'transfer_collected' => 0,
                    'sold_units' => null,
                ],
            ])
            ->assertJsonPath('by_customer_total', [
                'orders_count' => 2, 'revenue' => 1635000, 'paid_at_sale' => 1120000, 'new_debt' => 515000, 'debt_collected' => 0,
                'collected' => 1120000, 'cash_collected' => 1120000, 'transfer_collected' => 0,
            ])
            ->assertJsonPath('product_options.0', [
                'id' => $this->products['Cà tím']->id,
                'name' => 'Cà tím',
                'supplier_names' => [],
                'base_unit' => 'kg',
                'sold_units' => [['unit' => 'thùng', 'qty' => 2]],
                'sold_base_qty' => 40,
                'revenue' => 680000,
            ])
            ->assertJsonCount(3, 'product_options');

        $this->assertSame(1635000, array_sum(array_column($response->json('by_product'), 'revenue')));
    }

    public function test_filter_by_product_and_wholesale_customers(): void
    {
        $lan = $this->makeCustomer($this->stall, 'Chị Lan', '0909555123');

        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated(); // Út Mười: 2 thùng cà tím, su su, bắp cải
        $this->sell(null, 'Cà tím', 1, 340000);                                         // khách lẻ: 1 thùng cà tím
        $this->sell($lan, 'Cà tím', 1, 340000, 0);                                       // Chị Lan ghi nợ 1 thùng cà tím

        $stallRevenue = 1515000 + 340000 + 340000;
        $catim = $this->products['Cà tím']->id;
        // 3 thùng = 60 kg, giá cho lái 295.000đ/thùng.
        $profit = 1020000 - 3 * 295000;

        $this->getJson('/api/v1/reports/summary?products[]='.$catim.'&customers[]=wholesale')->assertOk()
            ->assertJsonPath('filtered', true)
            ->assertJsonPath('filters', [
                'products' => [['id' => $catim, 'name' => 'Cà tím']],
                'customers' => [['key' => 'wholesale', 'label' => 'Khách sỉ']],
            ])
            ->assertJsonPath('summary', [
                'orders_count' => 2,
                'revenue' => 1020000,
                'collected' => null,
                'cash_collected' => null,
                'transfer_collected' => null,
                'profit' => $profit,
                'new_debt' => 515000 + 340000,
                'debt_collected' => 0,
                'collected_ratio' => null,
                'profit_margin' => round($profit / 1020000, 4),
                'lots_missing_bao_price' => 0,
                'paid_at_sale' => 1000000,
                'revenue_share' => round(1020000 / $stallRevenue, 4),
                'sold' => ['units' => [['unit' => 'thùng', 'qty' => 3]], 'base' => [['unit' => 'kg', 'qty' => 60]]],
                'spent' => 0,
                'spent_draft' => 0,
            ])
            ->assertJsonPath('revenue_by_shift.0.revenue', 1020000)
            ->assertJsonPath('revenue_by_shift.0.profit', $profit)
            ->assertJsonCount(1, 'profit_by_lot')
            ->assertJsonPath('profit_by_lot.0.sold_units', 3)
            ->assertJsonPath('profit_by_lot.0.sold_amount', 1020000)
            ->assertJsonCount(1, 'by_product')
            ->assertJsonPath('by_product.0.revenue', 1020000)
            ->assertJsonPath('by_product.0.revenue_share', 1)
            ->assertJsonPath('by_product.0.profit', $profit)
            ->assertJsonCount(2, 'by_customer')
            ->assertJsonPath('by_customer.0.name', 'Quán cơm Út Mười')
            ->assertJsonPath('by_customer.0.orders_count', 1)
            ->assertJsonPath('by_customer.0.revenue', 680000)
            ->assertJsonPath('by_customer.0.paid_at_sale', 1000000)
            ->assertJsonPath('by_customer.0.sold_units', [['unit' => 'thùng', 'qty' => 2]])
            ->assertJsonPath('by_customer.1.name', 'Chị Lan')
            ->assertJsonPath('by_customer.1.new_debt', 340000)
            ->assertJsonPath('by_customer.1.sold_units', [['unit' => 'thùng', 'qty' => 1]])
            ->assertJsonPath('by_customer_total.revenue', 1020000)
            // Ô chọn sản phẩm không áp lọc nào.
            ->assertJsonCount(3, 'product_options')
            ->assertJsonPath('product_options.0.name', 'Cà tím')
            ->assertJsonPath('product_options.0.revenue', 1360000)
            ->assertJsonPath('product_options.0.sold_units', [['unit' => 'thùng', 'qty' => 4]]);

        // Khách lẻ: tiền đã thu tính được khi không lọc sản phẩm.
        $this->getJson('/api/v1/reports/summary?customers[]=retail')->assertOk()
            ->assertJsonPath('summary.orders_count', 1)
            ->assertJsonPath('summary.revenue', 340000)
            ->assertJsonPath('summary.collected', 340000)
            ->assertJsonPath('summary.collected_ratio', 1)
            ->assertJsonPath('summary.sold', null)
            ->assertJsonCount(1, 'by_customer')
            ->assertJsonPath('by_customer.0.key', 'retail');

        // Một khách sỉ theo id; nhiều giá trị hợp lại bằng OR.
        $this->getJson('/api/v1/reports/summary?customers[]='.$lan->id)->assertOk()
            ->assertJsonPath('filters.customers', [['key' => (string) $lan->id, 'label' => 'Chị Lan']])
            ->assertJsonPath('summary.orders_count', 1)
            ->assertJsonPath('summary.revenue', 340000)
            ->assertJsonPath('summary.collected', 0)
            ->assertJsonPath('summary.new_debt', 340000)
            ->assertJsonPath('summary.revenue_share', round(340000 / $stallRevenue, 4));
        $this->getJson('/api/v1/reports/summary?customers[]=retail&customers[]='.$lan->id)->assertOk()
            ->assertJsonPath('summary.orders_count', 2)
            ->assertJsonPath('summary.revenue', 680000)
            ->assertJsonPath('by_customer.0.key', 'retail')
            ->assertJsonPath('by_customer.1.key', (string) $lan->id);

        // Lọc sản phẩm thôi: đơn có ít nhất một dòng cà tím, tiền đã thu để trống.
        $this->getJson('/api/v1/reports/summary?products[]='.$catim)->assertOk()
            ->assertJsonPath('summary.orders_count', 3)
            ->assertJsonPath('summary.revenue', 1360000)
            ->assertJsonPath('summary.collected', null)
            ->assertJsonPath('summary.collected_ratio', null)
            ->assertJsonPath('summary.paid_at_sale', 1000000 + 340000)
            ->assertJsonPath('summary.sold.units', [['unit' => 'thùng', 'qty' => 4]]);
    }

    public function test_unknown_products_are_ignored_and_foreign_customers_are_refused(): void
    {
        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();

        // Sản phẩm chỉ có lô ở vựa khác: không phải dữ liệu của vựa này.
        $other = Stall::create(['code' => 'A2', 'name' => 'Sạp A2']);
        $this->makeProduct('Khoai lang', 'kg', ['Ký' => ['kg', 1]]);
        $this->makeLot($other, 'Khoai lang', 'Ký', 50, 20000, '2026-12-07 21:00', 15000);

        $unfiltered = $this->getJson('/api/v1/reports/summary')->assertOk()->json('summary');

        $this->getJson('/api/v1/reports/summary?products[]=999999&products[]='.$this->products['Khoai lang']->id)->assertOk()
            ->assertJsonPath('filtered', false)
            ->assertJsonPath('filters.products', [])
            ->assertJsonPath('summary', $unfiltered);

        // Sản phẩm của vựa nhưng không bán trong khoảng: lọc vẫn áp, ra số 0.
        $this->makeProduct('Bí đỏ', 'kg', ['Ký' => ['kg', 1]]);
        $this->makeLot($this->stall, 'Bí đỏ', 'Ký', 30, 15000, '2026-12-07 21:00', 11000);
        $this->getJson('/api/v1/reports/summary?products[]='.$this->products['Bí đỏ']->id)->assertOk()
            ->assertJsonPath('filtered', true)
            ->assertJsonPath('summary.orders_count', 0)
            ->assertJsonPath('summary.revenue', 0)
            ->assertJsonPath('summary.revenue_share', 0)
            ->assertJsonPath('summary.sold', ['units' => [], 'base' => []])
            ->assertJsonCount(0, 'by_product')
            ->assertJsonCount(3, 'product_options');

        $foreign = $this->makeCustomer($other, 'Khách vựa khác');
        $this->getJson('/api/v1/reports/summary?customers[]='.$foreign->id)->assertNotFound()->assertJsonPath('code', 'CUSTOMER_NOT_FOUND');
        $this->getJson('/api/v1/reports/summary?customers[]=khach')->assertStatus(422)->assertJsonValidationErrors('customers');
        $this->getJson('/api/v1/reports/summary?products[]=abc')->assertStatus(422);
    }

    public function test_debt_collected_by_customer_counts_collections_of_older_orders(): void
    {
        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();
        $this->nextDay('2026-12-09');

        // Ca mới: thu nợ cũ 2.000.000đ, thu nhầm 300.000đ rồi đảo, một đơn khách lẻ.
        $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 2000000])->assertCreated();
        $wrong = $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 300000])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/collections/'.$wrong.'/reverse', ['reason' => 'Ghi nhầm'])->assertOk();
        $this->sell(null, 'Bắp cải', 10, 12000);

        $this->getJson('/api/v1/reports/summary')->assertOk()
            ->assertJsonPath('summary.debt_collected', 2000000)
            ->assertJsonPath('summary.collected', 120000 + 2000000)
            ->assertJsonPath('by_customer.0.key', 'retail')
            ->assertJsonPath('by_customer.1', [
                'key' => (string) $this->customer->id, 'customer_id' => $this->customer->id, 'name' => 'Quán cơm Út Mười',
                'kind' => 'wholesale', 'phone' => '0908555214',
                'orders_count' => 0, 'revenue' => 0, 'paid_at_sale' => 0, 'new_debt' => 0, 'debt_collected' => 2000000,
                'collected' => 2000000, 'cash_collected' => 2000000, 'transfer_collected' => 0,
                'sold_units' => null,
            ])
            ->assertJsonPath('by_customer_total.debt_collected', 2000000);

        $this->getJson('/api/v1/reports/summary?customers[]=wholesale')->assertOk()
            ->assertJsonPath('summary.orders_count', 0)
            ->assertJsonPath('summary.revenue', 0)
            ->assertJsonPath('summary.debt_collected', 2000000)
            ->assertJsonPath('summary.collected', 2000000)
            ->assertJsonPath('summary.collected_ratio', null)
            ->assertJsonCount(1, 'by_customer');

        $this->getJson('/api/v1/reports/summary?customers[]=retail')->assertOk()
            ->assertJsonPath('summary.collected', 120000)
            ->assertJsonPath('summary.debt_collected', 0);

        // Lọc sản phẩm: khách chỉ có thu nợ vẫn hiện, không có hàng.
        $this->getJson('/api/v1/reports/summary?products[]='.$this->products['Bắp cải']->id)->assertOk()
            ->assertJsonPath('summary.collected', null)
            ->assertJsonPath('by_customer.0.sold_units', [['unit' => 'kg', 'qty' => 10]])
            ->assertJsonPath('by_customer.1.orders_count', 0)
            ->assertJsonPath('by_customer.1.sold_units', [])
            ->assertJsonPath('by_customer.1.debt_collected', 2000000);

        // Cả hai ca: nợ mới của đơn hôm trước và thu nợ hôm nay.
        $this->getJson('/api/v1/reports/summary?range=7d&customers[]='.$this->customer->id)->assertOk()
            ->assertJsonPath('summary.orders_count', 1)
            ->assertJsonPath('summary.new_debt', 515000)
            ->assertJsonPath('summary.debt_collected', 2000000)
            ->assertJsonPath('summary.collected', 1000000 + 2000000);
    }

    public function test_returns_are_subtracted_by_the_shift_they_are_recorded_in(): void
    {
        $sale = $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated()->json('data');
        $retail = $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => 120000,
            'lines' => [['lot_id' => $this->lots['Bắp cải']->id, 'quantity' => 10, 'unit_price' => 12000]],
        ])->assertCreated()->json('data');

        $this->nextDay('2026-12-09');

        // Út Mười trả 1 thùng cà tím (trừ nợ), khách lẻ trả 5 kg bắp cải (trả lại tiền).
        $this->postJson('/api/v1/sales/'.$sale['id'].'/returns', ['lines' => [['sale_line_id' => $sale['lines'][0]['id'], 'quantity' => 1]]])
            ->assertCreated()->assertJsonPath('data.cash_refund_amount', 0);
        $this->postJson('/api/v1/sales/'.$retail['id'].'/returns', ['lines' => [['sale_line_id' => $retail['lines'][0]['id'], 'quantity' => 5]]])
            ->assertCreated()->assertJsonPath('data.cash_refund_amount', 60000);

        $catim = $this->products['Cà tím']->id;

        $this->getJson('/api/v1/reports/summary')->assertOk()
            ->assertJsonPath('summary.revenue', -400000)
            ->assertJsonPath('summary.collected', -60000)
            ->assertJsonPath('by_product.0.name', 'Bắp cải')
            ->assertJsonPath('by_product.0.revenue', -60000)
            ->assertJsonPath('by_product.0.profit', -60000 + 5 * 9500)
            ->assertJsonPath('by_product.1.name', 'Cà tím')
            ->assertJsonPath('by_product.1.revenue', -340000)
            ->assertJsonPath('by_product.1.profit', -340000 + 295000)
            ->assertJsonPath('by_customer_total.revenue', -400000);

        $this->getJson('/api/v1/reports/summary?customers[]=retail')->assertOk()
            ->assertJsonPath('summary.revenue', -60000)
            ->assertJsonPath('summary.collected', -60000);

        $this->getJson('/api/v1/reports/summary?products[]='.$catim.'&customers[]='.$this->customer->id)->assertOk()
            ->assertJsonPath('summary.orders_count', 0)
            ->assertJsonPath('summary.revenue', -340000)
            ->assertJsonPath('summary.sold', ['units' => [['unit' => 'thùng', 'qty' => -1]], 'base' => [['unit' => 'kg', 'qty' => -20]]]);

        // Cả hai ca: bán 2 thùng, trả 1 thùng.
        $this->getJson('/api/v1/reports/summary?range=7d&products[]='.$catim)->assertOk()
            ->assertJsonPath('summary.orders_count', 1)
            ->assertJsonPath('summary.revenue', 340000)
            ->assertJsonPath('summary.profit', 340000 - 295000)
            ->assertJsonPath('summary.sold.units', [['unit' => 'thùng', 'qty' => 1]])
            ->assertJsonPath('revenue_by_shift.0.revenue', 680000)
            ->assertJsonPath('revenue_by_shift.1.revenue', -340000)
            ->assertJsonPath('by_customer.0.key', 'retail')
            ->assertJsonPath('by_customer.0.orders_count', 0)
            ->assertJsonPath('by_customer.1.revenue', 340000)
            ->assertJsonPath('by_customer.1.sold_units', [['unit' => 'thùng', 'qty' => 1]]);
    }

    public function test_lots_without_bao_price_have_no_profit_and_are_counted_once(): void
    {
        $unpriced = $this->makeLot($this->stall, 'Cà tím', 'Thùng 20 kg', 5, 340000, '2026-12-07 21:40');
        $this->makeProduct('Hành lá', 'bó', ['Bó' => ['bó', 1]]);
        $this->lots['Hành lá'] = $this->makeLot($this->stall, 'Hành lá', 'Bó', 50, 6000, '2026-12-07 21:40');
        $sellUnpriced = fn () => $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => 340000,
            'lines' => [['lot_id' => $unpriced->id, 'quantity' => 1, 'unit_price' => 340000]],
        ])->assertCreated();

        $sellUnpriced();
        $this->nextDay('2026-12-09');
        $sellUnpriced();
        $this->sell(null, 'Cà tím', 1, 340000);
        $this->sell(null, 'Hành lá', 2, 6000);

        $catim = $this->products['Cà tím']->id;

        $this->getJson('/api/v1/reports/summary?range=7d&products[]='.$catim)->assertOk()
            ->assertJsonPath('summary.revenue', 3 * 340000)
            ->assertJsonPath('summary.profit', 340000 - 295000)
            ->assertJsonPath('summary.lots_missing_bao_price', 1)
            ->assertJsonPath('summary.sold.units', [['unit' => 'thùng', 'qty' => 3]])
            ->assertJsonPath('by_product.0.profit', 340000 - 295000)
            ->assertJsonPath('by_product.0.margin', round(45000 / 1020000, 4))
            ->assertJsonPath('by_product.0.lots_missing_bao_price', 1)
            ->assertJsonPath('profit_by_lot.0.missing_bao_price', false)
            ->assertJsonPath('profit_by_lot.1.lot_id', $unpriced->id)
            ->assertJsonPath('profit_by_lot.1.profit', null)
            ->assertJsonPath('profit_by_lot.1.sold_units', 2);

        // Sản phẩm chỉ có lô chưa giá cho lái: lợi nhuận và tỷ suất để trống, không phải 0.
        $this->getJson('/api/v1/reports/summary?range=7d')->assertOk()
            ->assertJsonPath('summary.lots_missing_bao_price', 2)
            ->assertJsonPath('by_product.1.name', 'Hành lá')
            ->assertJsonPath('by_product.1.profit', null)
            ->assertJsonPath('by_product.1.margin', null)
            ->assertJsonPath('by_product.1.lots_missing_bao_price', 1)
            ->assertJsonPath('by_product.1.sold_units', [['unit' => 'bó', 'qty' => 2]]);
    }

    public function test_collected_money_is_split_into_cash_and_transfer(): void
    {
        // Ca 08/12: Út Mười trả 1.000.000đ chuyển khoản (ghi nợ 515.000đ), khách lẻ trả tiền mặt 120.000đ.
        $this->postJson('/api/v1/sales', $this->designOrder(1000000) + ['payment_method' => 'transfer'])->assertCreated();
        $this->sell(null, 'Bắp cải', 10, 12000);
        $this->nextDay('2026-12-09');

        // Ca 09/12: Út Mười trả nợ 300.000đ chuyển khoản và 200.000đ tiền mặt; một lần chuyển khoản 100.000đ thu nhầm rồi đảo.
        $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 300000, 'payment_method' => 'transfer'])->assertCreated();
        $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 200000])->assertCreated();
        $wrong = $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 100000, 'payment_method' => 'transfer'])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/v1/collections/'.$wrong.'/reverse', ['reason' => 'Ghi nhầm'])->assertOk();

        // Không lọc: tổng lấy theo ca (MetricsService), từng khách lấy theo ReportBuilder; hai bên phải khớp.
        $this->getJson('/api/v1/reports/summary?range=7d')->assertOk()
            ->assertJsonPath('summary.collected', 1620000)
            ->assertJsonPath('summary.transfer_collected', 1300000)
            ->assertJsonPath('summary.cash_collected', 320000)
            ->assertJsonPath('by_customer.0.key', 'retail')
            ->assertJsonPath('by_customer.0.cash_collected', 120000)
            ->assertJsonPath('by_customer.0.transfer_collected', 0)
            ->assertJsonPath('by_customer.1.collected', 1500000)
            ->assertJsonPath('by_customer.1.transfer_collected', 1300000)
            ->assertJsonPath('by_customer.1.cash_collected', 200000)
            ->assertJsonPath('by_customer_total.cash_collected', 320000)
            ->assertJsonPath('by_customer_total.transfer_collected', 1300000);

        // Lọc khách sỉ: chỉ phần của Út Mười.
        $this->getJson('/api/v1/reports/summary?range=7d&customers[]=wholesale')->assertOk()
            ->assertJsonPath('summary.collected', 1500000)
            ->assertJsonPath('summary.cash_collected', 200000)
            ->assertJsonPath('summary.transfer_collected', 1300000);

        // Lọc sản phẩm: tiền thu không chia theo sản phẩm.
        $this->getJson('/api/v1/reports/summary?range=7d&products[]='.$this->products['Cà tím']->id)->assertOk()
            ->assertJsonPath('summary.cash_collected', null)
            ->assertJsonPath('summary.transfer_collected', null)
            ->assertJsonPath('by_customer.1.transfer_collected', 1300000);
    }
}
