<?php

namespace Tests\Feature\Api;

use App\Enums\ShiftStatus;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Stall;
use App\Services\MetricsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/**
 * Xem lại đơn: khoảng thời gian (ca, khoảng ngày, 7 hay 30 ngày), lọc mã đơn, khách, thanh toán
 * và hộp Chọn thời gian (GET /periods).
 */
class SalePeriodTest extends MarketTestCase
{
    /** @return array<string, mixed> */
    private function retail(string $product, int|float $qty, int $price): array
    {
        return $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => (int) round($qty * $price),
            'lines' => [['lot_id' => $this->lots[$product]->id, 'quantity' => $qty, 'unit_price' => $price]],
        ])->assertCreated()->json('data');
    }

    /** @return array<string, mixed> */
    private function wholesale(Customer $customer, string $product, int|float $qty, int $price, int $cash): array
    {
        return $this->postJson('/api/v1/sales', [
            'customer_id' => $customer->id,
            'cash_given' => $cash,
            'lines' => [['lot_id' => $this->lots[$product]->id, 'quantity' => $qty, 'unit_price' => $price]],
        ])->assertCreated()->json('data');
    }

    private function currentShiftId(): int
    {
        return (int) $this->getJson('/api/v1/shifts/current')->json('data.id');
    }

    public function test_unfiltered_single_shift_summary_is_the_same_as_the_shift_figures(): void
    {
        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();
        $this->retail('Bắp cải', 10, 12000);
        // Khách đưa dư 100.000đ: trừ vào nợ cũ, thành một lần thu nợ của ca.
        $this->wholesale($this->customer, 'Su su', 1, 95000, 195000);

        $shift = Shift::query()->findOrFail($this->currentShiftId());
        $stats = app(MetricsService::class)->forShift($shift);

        $response = $this->getJson('/api/v1/sales')->assertOk()
            ->assertJsonPath('shift.id', $shift->id)
            ->assertJsonPath('shift.orders_count', 3)
            ->assertJsonPath('period', [
                'kind' => 'shift',
                'shift_id' => $shift->id,
                'range' => 'shift',
                'from' => '2026-12-08',
                'to' => '2026-12-08',
                'shifts_count' => 1,
            ])
            ->assertJsonPath('filtered', false)
            ->assertJsonPath('summary', [
                'orders_count' => 3,
                'debt_orders_count' => 1,
                'revenue' => 1515000 + 120000 + 95000,
                'collected' => 1000000 + 120000 + 95000 + 100000,
                'cash_collected' => 1000000 + 120000 + 95000 + 100000,
                'transfer_collected' => 0,
                'debt_collected' => 100000,
                'new_debt' => 515000,
                'debt_customers_count' => 1,
                'paid_amount' => 1000000 + 120000 + 95000,
            ])
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.code', 'DB-A1-081226-003')
            ->assertJsonPath('data.0.shift', ['id' => $shift->id, 'work_date' => '2026-12-08', 'label' => 'Ca 08/12', 'slot' => 'full', 'is_open' => true]);

        foreach (['orders_count', 'debt_orders_count', 'revenue', 'collected', 'cash_collected', 'transfer_collected', 'debt_collected', 'new_debt', 'debt_customers_count'] as $key) {
            $this->assertSame($stats[$key], $response->json('summary.'.$key), $key);
        }
        $this->assertSame($stats['sales_paid'], $response->json('summary.paid_amount'));
    }

    /** Tiền đã thu của màn Đơn hàng chia thành tiền mặt và chuyển khoản, khớp màn Báo cáo. */
    public function test_summary_splits_collected_money_into_cash_and_transfer(): void
    {
        // Út Mười trả 1.000.000đ chuyển khoản (ghi nợ 515.000đ), khách lẻ trả tiền mặt 120.000đ.
        $this->postJson('/api/v1/sales', $this->designOrder(1000000) + ['payment_method' => 'transfer'])->assertCreated();
        $this->retail('Bắp cải', 10, 12000);
        // Út Mười trả nợ 300.000đ chuyển khoản và 200.000đ tiền mặt.
        $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 300000, 'payment_method' => 'transfer'])->assertCreated();
        $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 200000])->assertCreated();

        $this->getJson('/api/v1/sales')->assertOk()
            ->assertJsonPath('summary.collected', 1620000)
            ->assertJsonPath('summary.transfer_collected', 1300000)
            ->assertJsonPath('summary.cash_collected', 320000);
        $this->getJson('/api/v1/reports/summary?range=shift')->assertOk()
            ->assertJsonPath('summary.transfer_collected', 1300000)
            ->assertJsonPath('summary.cash_collected', 320000);

        // Có lọc: tiền thu không chia được theo đơn.
        $this->getJson('/api/v1/sales?method=transfer')->assertOk()
            ->assertJsonPath('summary.cash_collected', null)
            ->assertJsonPath('summary.transfer_collected', null);
    }

    public function test_period_parameters_pick_a_shift_a_date_range_or_a_preset_in_that_order(): void
    {
        $day1 = $this->currentShiftId();
        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();
        $this->retail('Bắp cải', 10, 12000);

        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:12:00', 'Asia/Ho_Chi_Minh'));
        $this->closeShiftCleanly();
        Date::setTestNow(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Ho_Chi_Minh'));
        $day2 = $this->currentShiftId();
        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();
        $this->retail('Bắp cải', 20, 12000);

        // Mặc định: ca đang mở.
        $this->getJson('/api/v1/sales')->assertOk()
            ->assertJsonPath('shift.id', $day2)
            ->assertJsonPath('period.kind', 'shift')
            ->assertJsonPath('summary.orders_count', 2)
            ->assertJsonCount(2, 'data');

        // Một ca đã chốt.
        $this->getJson('/api/v1/sales?shift_id='.$day1)->assertOk()
            ->assertJsonPath('shift.id', $day1)
            ->assertJsonPath('shift.status', 'closed')
            ->assertJsonPath('period.kind', 'shift')
            ->assertJsonPath('period.shift_id', $day1)
            ->assertJsonPath('period.range', null)
            ->assertJsonPath('period.from', '2026-12-08')
            ->assertJsonPath('summary.orders_count', 2)
            ->assertJsonPath('summary.revenue', 1515000 + 120000)
            ->assertJsonPath('data.0.shift.is_open', false)
            ->assertJsonPath('data.0.shift.label', 'Ca 08/12');

        // Khoảng ngày: nhiều ca, không có `shift`; một khách nợ ở hai ca vẫn là một khách.
        $this->getJson('/api/v1/sales?from=2026-12-08&to=2026-12-09')->assertOk()
            ->assertJsonPath('shift', null)
            ->assertJsonPath('period', [
                'kind' => 'range',
                'shift_id' => null,
                'range' => null,
                'from' => '2026-12-08',
                'to' => '2026-12-09',
                'shifts_count' => 2,
            ])
            ->assertJsonPath('summary.orders_count', 4)
            ->assertJsonPath('summary.revenue', 2 * 1515000 + 120000 + 240000)
            ->assertJsonPath('summary.collected', 2 * 1000000 + 120000 + 240000)
            ->assertJsonPath('summary.debt_orders_count', 2)
            ->assertJsonPath('summary.new_debt', 2 * 515000)
            ->assertJsonPath('summary.debt_customers_count', 1)
            ->assertJsonPath('data.0.shift.id', $day2)
            ->assertJsonPath('data.3.shift.id', $day1)
            ->assertJsonCount(4, 'data');

        $this->getJson('/api/v1/sales?range=7d')->assertOk()
            ->assertJsonPath('shift', null)
            ->assertJsonPath('period.kind', 'range')
            ->assertJsonPath('period.range', '7d')
            ->assertJsonPath('period.from', '2026-12-03')
            ->assertJsonPath('period.to', '2026-12-09')
            ->assertJsonPath('period.shifts_count', 2)
            ->assertJsonPath('summary.orders_count', 4);

        // shift_id thắng from, to; from, to thắng range.
        $this->getJson('/api/v1/sales?shift_id='.$day1.'&from=2026-12-09&to=2026-12-09&range=7d')->assertOk()
            ->assertJsonPath('period.shift_id', $day1)
            ->assertJsonPath('summary.orders_count', 2);
        $this->getJson('/api/v1/sales?from=2026-12-09&to=2026-12-09&range=7d')->assertOk()
            ->assertJsonPath('period.kind', 'range')
            ->assertJsonPath('period.range', null)
            ->assertJsonPath('period.shifts_count', 1)
            ->assertJsonPath('summary.orders_count', 2);

        // Báo cáo dùng cùng tham số.
        $this->getJson('/api/v1/reports/summary?shift_id='.$day1)->assertOk()
            ->assertJsonPath('period.kind', 'shift')
            ->assertJsonPath('range', null)
            ->assertJsonPath('from', '2026-12-08')
            ->assertJsonPath('shifts_count', 1)
            ->assertJsonPath('summary.revenue', 1515000 + 120000);
        $this->getJson('/api/v1/reports/summary?from=2026-12-01&to=2026-12-31')->assertOk()
            ->assertJsonPath('period.kind', 'range')
            ->assertJsonPath('from', '2026-12-01')
            ->assertJsonPath('to', '2026-12-31')
            ->assertJsonPath('shifts_count', 2)
            ->assertJsonPath('summary.orders_count', 4);
    }

    public function test_period_parameters_are_checked(): void
    {
        $other = Stall::create(['code' => 'A2', 'name' => 'Sạp A2']);
        $foreign = Shift::create(['stall_id' => $other->id, 'work_date' => '2026-12-08', 'status' => ShiftStatus::Open, 'opened_at' => now()]);

        foreach (['/api/v1/sales', '/api/v1/reports/summary'] as $url) {
            $this->getJson($url.'?shift_id='.$foreign->id)->assertNotFound()->assertJsonPath('code', 'SHIFT_NOT_FOUND');
            $this->getJson($url.'?from=2026-12-01')->assertStatus(422)->assertJsonValidationErrors('to');
            $this->getJson($url.'?to=2026-12-01')->assertStatus(422)->assertJsonValidationErrors('from');
            $this->getJson($url.'?from=2026-12-09&to=2026-12-01')->assertStatus(422)->assertJsonValidationErrors('to');
            $this->getJson($url.'?from=08/12/2026&to=2026-12-09')->assertStatus(422)->assertJsonValidationErrors('from');
            $this->getJson($url.'?from=2025-12-08&to=2026-12-09')->assertStatus(422)->assertJsonValidationErrors('to');
            $this->getJson($url.'?from=2025-12-09&to=2026-12-09')->assertOk();
            $this->getJson($url.'?range=nam')->assertStatus(422)->assertJsonValidationErrors('range');
        }
    }

    public function test_an_open_shift_older_than_the_range_start_is_still_counted(): void
    {
        $this->retail('Bắp cải', 10, 12000);

        // Vựa nghỉ hai tuần, ca ngày 08/12 vẫn đang mở.
        Date::setTestNow(CarbonImmutable::parse('2026-12-22 09:00:00', 'Asia/Ho_Chi_Minh'));

        foreach (['/api/v1/sales?range=7d', '/api/v1/reports/summary?range=7d'] as $url) {
            $this->getJson($url)->assertOk()
                ->assertJsonPath('period.from', '2026-12-08')
                ->assertJsonPath('period.to', '2026-12-22')
                ->assertJsonPath('period.shifts_count', 1)
                ->assertJsonPath('summary.orders_count', 1);
        }

        // Khoảng ngày ghi rõ thì chỉ lấy ca có ngày trong khoảng.
        $this->getJson('/api/v1/sales?from=2026-12-16&to=2026-12-22')->assertOk()
            ->assertJsonPath('period.shifts_count', 0)
            ->assertJsonPath('summary.orders_count', 0)
            ->assertJsonCount(0, 'data');
    }

    public function test_orders_filter_by_code_customer_and_payment_and_summary_covers_every_page(): void
    {
        $lan = $this->makeCustomer($this->stall, 'Chị Lan', '0909555123');

        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();   // 001 Út Mười, trả một phần
        $this->retail('Bắp cải', 10, 12000);                                               // 002 khách lẻ, trả đủ
        $this->wholesale($lan, 'Su su', 2, 95000, 0);                                       // 003 Chị Lan, ghi nợ
        $this->wholesale($this->customer, 'Bắp cải', 5, 12000, 60000);                      // 004 Út Mười, trả đủ

        $codes = fn (string $query): array => array_column($this->getJson('/api/v1/sales?'.$query)->assertOk()->json('data'), 'code');

        $this->getJson('/api/v1/sales?q=081226-002')->assertOk()
            ->assertJsonPath('filtered', true)
            ->assertJsonPath('summary', [
                'orders_count' => 1,
                'debt_orders_count' => 0,
                'revenue' => 120000,
                'collected' => null,
                'cash_collected' => null,
                'transfer_collected' => null,
                'debt_collected' => null,
                'new_debt' => 0,
                'debt_customers_count' => 0,
                'paid_amount' => 120000,
            ])
            ->assertJsonPath('shift.orders_count', 4);

        $this->assertSame(['DB-A1-081226-003'], $codes('q='.urlencode('  db-a1-081226-003 ')));
        $this->assertSame(['DB-A1-081226-004', 'DB-A1-081226-003', 'DB-A1-081226-002', 'DB-A1-081226-001'], $codes('q=081226'));
        $this->assertSame([], $codes('q=091226'));
        $this->assertSame(['DB-A1-081226-002'], $codes('customer=retail'));
        $this->assertSame(['DB-A1-081226-004', 'DB-A1-081226-003', 'DB-A1-081226-001'], $codes('customer=wholesale'));
        $this->assertSame(['DB-A1-081226-004', 'DB-A1-081226-001'], $codes('customer='.$this->customer->id));
        $this->assertSame(['DB-A1-081226-004'], $codes('customer='.$this->customer->id.'&payment=paid'));
        $this->assertSame(['DB-A1-081226-003'], $codes('payment=debt'));
        $this->assertSame(['DB-A1-081226-001'], $codes('payment=partial'));

        // Tổng tính trên mọi đơn khớp lọc, không chỉ trang đang xem.
        $this->getJson('/api/v1/sales?customer=wholesale&per_page=1')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('summary.orders_count', 3)
            ->assertJsonPath('summary.debt_orders_count', 2)
            ->assertJsonPath('summary.revenue', 1515000 + 190000 + 60000)
            ->assertJsonPath('summary.paid_amount', 1000000 + 0 + 60000)
            ->assertJsonPath('summary.new_debt', 515000 + 190000)
            ->assertJsonPath('summary.debt_customers_count', 2);

        $foreign = $this->makeCustomer(Stall::create(['code' => 'A2', 'name' => 'Sạp A2']), 'Khách vựa khác');
        $this->getJson('/api/v1/sales?customer='.$foreign->id)->assertNotFound()->assertJsonPath('code', 'CUSTOMER_NOT_FOUND');
        $this->getJson('/api/v1/sales?customer=abc')->assertStatus(422)->assertJsonValidationErrors('customer');
        $this->getJson('/api/v1/sales?payment=no')->assertStatus(422)->assertJsonValidationErrors('payment');
    }

    public function test_orders_carry_and_filter_by_payment_method(): void
    {
        $lan = $this->makeCustomer($this->stall, 'Chị Lan', '0909555123');

        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated()
            ->assertJsonPath('data.payment_method', 'cash')
            ->assertJsonPath('data.payment_method_label', 'Tiền mặt');                     // 001 tiền mặt, trả một phần
        $this->retail('Bắp cải', 10, 12000);                                               // 002 khách lẻ, sẽ đổi sang chuyển khoản
        $this->wholesale($lan, 'Su su', 2, 95000, 0);                                       // 003 ghi nợ hết, không đưa tiền
        Sale::where('code', 'DB-A1-081226-002')->update(['payment_method' => 'transfer']);

        $codes = fn (string $query): array => array_column($this->getJson('/api/v1/sales?'.$query)->assertOk()->json('data'), 'code');

        $this->getJson('/api/v1/sales')->assertOk()
            ->assertJsonPath('filtered', false)
            ->assertJsonPath('data.1.payment_method', 'transfer')
            ->assertJsonPath('data.1.payment_method_label', 'Chuyển khoản');
        $this->assertSame(['DB-A1-081226-002'], $codes('method=transfer'));
        // Đơn ghi nợ hết không tính là tiền mặt.
        $this->assertSame(['DB-A1-081226-001'], $codes('method=cash'));
        $this->assertSame([], $codes('method=transfer&payment=partial'));

        $this->getJson('/api/v1/sales?method=transfer')->assertOk()
            ->assertJsonPath('filtered', true)
            ->assertJsonPath('summary.orders_count', 1)
            ->assertJsonPath('summary.paid_amount', 120000);
        $this->getJson('/api/v1/sales?method=card')->assertStatus(422)->assertJsonValidationErrors('method');
    }

    public function test_filtered_revenue_subtracts_returns_across_shifts(): void
    {
        $sale = $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated()->json('data');
        $this->retail('Bắp cải', 10, 12000);

        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:12:00', 'Asia/Ho_Chi_Minh'));
        $this->closeShiftCleanly();

        // Khách trả 1 thùng cà tím của đơn hôm trước, ghi vào ca mới.
        $this->postJson('/api/v1/sales/'.$sale['id'].'/returns', [
            'lines' => [['sale_line_id' => $sale['lines'][0]['id'], 'quantity' => 1]],
        ])->assertCreated();

        $this->getJson('/api/v1/sales?from=2026-12-08&to=2026-12-09&customer='.$this->customer->id)->assertOk()
            ->assertJsonPath('summary.orders_count', 1)
            ->assertJsonPath('summary.revenue', 1515000 - 340000)
            ->assertJsonPath('data.0.returned_amount', 340000);

        // Không lọc: hàng trả tính vào ca ghi trả, như số của ca.
        $this->getJson('/api/v1/sales?from=2026-12-08&to=2026-12-09')->assertOk()
            ->assertJsonPath('summary.revenue', 1515000 + 120000 - 340000);
        $this->getJson('/api/v1/sales')->assertOk()
            ->assertJsonPath('summary.orders_count', 0)
            ->assertJsonPath('summary.revenue', -340000);
    }

    public function test_order_detail_carries_its_shift_and_who_closed_it(): void
    {
        $sale = $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated()
            ->assertJsonPath('data.shift.is_open', true)
            ->json('data');

        $this->getJson('/api/v1/sales/'.$sale['id'])->assertOk()
            ->assertJsonPath('data.shift', [
                'id' => $sale['shift_id'],
                'work_date' => '2026-12-08',
                'label' => 'Ca 08/12', 'slot' => 'full',
                'is_open' => true,
                'closed_at' => null,
                'closer' => null,
            ])
            ->assertJsonPath('data.can_edit', true);

        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:12:00', 'Asia/Ho_Chi_Minh'));
        $this->closeShiftCleanly();

        $this->getJson('/api/v1/sales/'.$sale['id'])->assertOk()
            ->assertJsonPath('data.shift.is_open', false)
            ->assertJsonPath('data.shift.closed_at', '2026-12-09T06:12:00+07:00')
            ->assertJsonPath('data.shift.closer', ['id' => $this->staff->id, 'name' => 'Trần Thị Mai'])
            ->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.can_return', true);
    }

    public function test_periods_lists_recent_shifts_and_presets_with_their_figures(): void
    {
        // Một ca tháng trước, đã chốt, có một đơn 500.000đ.
        $november = Shift::create([
            'stall_id' => $this->stall->id,
            'work_date' => '2026-11-20',
            'status' => ShiftStatus::Closed,
            'opened_at' => now()->subDays(18),
            'closed_at' => now()->subDays(17),
            'closed_by' => $this->staff->id,
        ]);
        Sale::create([
            'code' => 'DB-A1-201126-001',
            'stall_id' => $this->stall->id,
            'shift_id' => $november->id,
            'seq' => 1,
            'total_amount' => 500000,
            'paid_amount' => 500000,
            'payment_status' => 'paid',
        ]);

        $day1 = $this->currentShiftId();
        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();
        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:12:00', 'Asia/Ho_Chi_Minh'));
        $this->closeShiftCleanly();
        Date::setTestNow(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Ho_Chi_Minh'));
        $day2 = $this->currentShiftId();
        $this->retail('Bắp cải', 20, 12000);

        $this->getJson('/api/v1/periods')->assertOk()
            ->assertJsonCount(3, 'shifts')
            ->assertJsonPath('shifts.0.id', $day2)
            ->assertJsonPath('shifts.0.label', 'Ca 09/12')
            ->assertJsonPath('shifts.0.status', 'open')
            ->assertJsonPath('shifts.0.closer', null)
            ->assertJsonPath('shifts.0.orders_count', 1)
            ->assertJsonPath('shifts.0.revenue', 240000)
            ->assertJsonPath('shifts.1.id', $day1)
            ->assertJsonPath('shifts.1.work_date', '2026-12-08')
            ->assertJsonPath('shifts.1.status', 'closed')
            ->assertJsonPath('shifts.1.closed_at', '2026-12-09T06:12:00+07:00')
            ->assertJsonPath('shifts.1.closer', ['id' => $this->staff->id, 'name' => 'Trần Thị Mai'])
            ->assertJsonPath('shifts.1.orders_count', 1)
            ->assertJsonPath('shifts.1.revenue', 1515000)
            ->assertJsonPath('shifts.2.id', $november->id)
            ->assertJsonPath('shifts.2.revenue', 500000)
            ->assertJsonPath('presets', [
                ['key' => '7d', 'label' => '7 ngày gần nhất', 'from' => '2026-12-03', 'to' => '2026-12-09', 'shifts_count' => 2, 'orders_count' => 2, 'revenue' => 1755000],
                ['key' => '30d', 'label' => '30 ngày gần nhất', 'from' => '2026-11-10', 'to' => '2026-12-09', 'shifts_count' => 3, 'orders_count' => 3, 'revenue' => 2255000],
                ['key' => 'last_month', 'label' => 'Tháng 11/2026', 'from' => '2026-11-01', 'to' => '2026-11-30', 'shifts_count' => 1, 'orders_count' => 1, 'revenue' => 500000],
            ]);

        $this->getJson('/api/v1/periods?limit=1')->assertOk()->assertJsonCount(1, 'shifts')->assertJsonPath('shifts.0.id', $day2);
        $this->getJson('/api/v1/periods?limit=50')->assertOk()->assertJsonCount(3, 'shifts');

        // Chọn một ca trong danh sách rồi xem đơn của ca đó.
        $this->getJson('/api/v1/sales?shift_id='.$november->id)->assertOk()
            ->assertJsonPath('summary.revenue', 500000)
            ->assertJsonPath('data.0.code', 'DB-A1-201126-001');
    }
}
