<?php

namespace Tests\Feature\Api;

use App\Models\Shift;
use App\Models\Stall;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Laravel\Sanctum\Sanctum;

class ShiftTest extends MarketTestCase
{
    /**
     * @param  array<string, array{0: int|float, 1?: string}>  $counted  Tên sản phẩm => [số đếm, ghi chú]
     * @return array<int, array<string, mixed>>
     */
    private function countLines(array $counted = []): array
    {
        $sheet = $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()->json('lines');

        return array_map(fn (array $line): array => [
            'lot_id' => $line['lot_id'],
            'book_qty' => $line['book_qty'],
            'counted_qty' => $counted[$line['product_name']][0] ?? $line['book_qty'],
            'note' => $counted[$line['product_name']][1] ?? null,
        ], $sheet);
    }

    public function test_current_shift_reports_orders_revenue_cash_and_profit(): void
    {
        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();

        // Giá cho lái: Cà tím 295.000đ/thùng, Su su 80.000đ/bịch, Bắp cải 9.500đ/kg.
        $cost = 2 * 295000 + 5 * 80000 + 30 * 9500;

        $this->getJson('/api/v1/shifts/current')
            ->assertOk()
            ->assertJsonPath('data.label', 'Ca ngày 08/12')
            ->assertJsonPath('data.next_order_no', 2)
            ->assertJsonPath('stats.orders_count', 1)
            ->assertJsonPath('stats.revenue', 1515000)
            ->assertJsonPath('stats.collected', 1000000)
            ->assertJsonPath('stats.new_debt', 515000)
            ->assertJsonPath('stats.profit', 1515000 - $cost);
    }

    public function test_closing_records_shrinkage_locks_the_shift_and_opens_the_next_one(): void
    {
        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();

        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:12:00', 'Asia/Ho_Chi_Minh'));

        $this->postJson('/api/v1/shifts/current/close', [
            'lines' => $this->countLines(['Bắp cải' => [108, 'Bóc lá ngoài'], 'Su su' => [68, 'Dập, bỏ']]),
        ])->assertOk()
            ->assertJsonPath('closed.status', 'closed')
            ->assertJsonPath('closed.work_date', '2026-12-08')
            ->assertJsonPath('closed.orders_count', 1)
            ->assertJsonPath('closed.revenue', 1515000)
            ->assertJsonPath('closed.collected', 1000000)
            ->assertJsonPath('closed.shrink_qty', 6)
            ->assertJsonPath('closed.closed_by', 'Trần Thị Mai')
            ->assertJsonPath('current.status', 'open')
            ->assertJsonPath('current.work_date', '2026-12-09')
            ->assertJsonPath('current.next_order_no', 1);

        $this->assertSame(108000, $this->remaining('Bắp cải'));
        $this->assertSame(68000, $this->remaining('Su su'));
        $this->assertDatabaseHas('shift_counts', ['lot_id' => $this->lots['Bắp cải']->id, 'note' => 'Bóc lá ngoài']);
        $this->assertDatabaseHas('stock_movements', ['lot_id' => $this->lots['Bắp cải']->id, 'type' => 'shrinkage']);

        // Đơn đầu tiên của ca mới đánh số lại từ 001 theo ngày của ca.
        $retail = $this->designOrder(240000);
        $retail['customer_id'] = null;
        $retail['lines'] = [['lot_id' => $this->lots['Bắp cải']->id, 'quantity' => 20, 'unit_price' => 12000]];
        $this->postJson('/api/v1/sales', $retail)->assertCreated()->assertJsonPath('data.code', 'DB-A1-091226-001');

        $this->getJson('/api/v1/shifts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.work_date', '2026-12-08')
            ->assertJsonPath('data.0.shrink_qty', 6);

        $this->assertSame(1, Shift::query()->where('status', 'open')->count());
    }

    public function test_shrinkage_is_split_by_base_unit_and_open_shift_figures_are_filled_everywhere(): void
    {
        $this->makeProduct('Hành lá', 'bó', ['Bó' => ['bó', 1]]);
        $this->lots['Hành lá'] = $this->makeLot($this->stall, 'Hành lá', 'Bó', 50, 6000, '2026-12-07 21:40', 4000);

        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();

        // Ca đang mở: số đơn, doanh thu, tiền đã thu có ở mọi chỗ trả ca, không phải null.
        $this->getJson('/api/v1/sales')->assertOk()
            ->assertJsonPath('shift.orders_count', 1)
            ->assertJsonPath('shift.revenue', 1515000)
            ->assertJsonPath('shift.collected', 1000000);
        $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()
            ->assertJsonPath('shift.revenue', 1515000)
            ->assertJsonPath('shift.collected', 1000000)
            // Tiền sẽ nộp về thương lái, tách theo nguồn: bán hàng trong ca và thu nợ cũ.
            ->assertJsonPath('stats.collected', 1000000)
            ->assertJsonPath('stats.sales_paid', 1000000)
            ->assertJsonPath('stats.debt_collected', 0)
            ->assertJsonPath('stats.cash_refunded', 0)
            ->assertJsonPath('shift.shrink_by_unit', null);

        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:12:00', 'Asia/Ho_Chi_Minh'));

        // Bắp cải hụt 4 kg, hành lá hụt 2 bó: không cộng thành "6".
        $perUnit = [['unit' => 'bó', 'qty' => 2], ['unit' => 'kg', 'qty' => 4]];

        $this->postJson('/api/v1/shifts/current/close', [
            'lines' => $this->countLines(['Bắp cải' => [108, 'Bóc lá ngoài'], 'Hành lá' => [48, 'Héo']]),
        ])->assertOk()
            ->assertJsonPath('closed.shrink_by_unit', $perUnit)
            ->assertJsonPath('current.orders_count', 0)
            ->assertJsonPath('current.next_order_no', 1)
            ->assertJsonPath('current.shrink_by_unit', null);

        $this->getJson('/api/v1/shifts')->assertOk()->assertJsonPath('data.0.shrink_by_unit', $perUnit);
    }

    public function test_closing_is_refused_when_the_book_changed_while_counting(): void
    {
        $lines = $this->countLines();
        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:00:00', 'Asia/Ho_Chi_Minh'));

        // Có đơn mới chen vào giữa lúc đếm: số trên sổ của Bắp cải đổi.
        $retail = $this->designOrder(120000);
        $retail['customer_id'] = null;
        $retail['lines'] = [['lot_id' => $this->lots['Bắp cải']->id, 'quantity' => 10, 'unit_price' => 12000]];
        $this->postJson('/api/v1/sales', $retail)->assertCreated();

        $this->postJson('/api/v1/shifts/current/close', ['lines' => $lines])
            ->assertStatus(409)
            ->assertJsonPath('code', 'STOCK_CHANGED')
            ->assertJsonCount(1, 'meta.lots')
            ->assertJsonPath('meta.lots.0.product_name', 'Bắp cải')
            ->assertJsonPath('meta.lots.0.book_qty', 132);

        // Thiếu một lô còn hàng cũng không chốt được.
        $fresh = $this->countLines();
        array_pop($fresh);
        $this->postJson('/api/v1/shifts/current/close', ['lines' => $fresh])
            ->assertStatus(409)->assertJsonPath('code', 'STOCK_CHANGED');

        $this->assertSame(1, Shift::query()->count());
    }

    public function test_counted_quantity_cannot_exceed_the_book(): void
    {
        $lines = $this->countLines(['Su su' => [130]]);
        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:00:00', 'Asia/Ho_Chi_Minh'));

        $this->postJson('/api/v1/shifts/current/close', ['lines' => $lines])
            ->assertStatus(422)->assertJsonPath('code', 'COUNT_OUT_OF_RANGE');

        // Lô có hao hụt thì phải có ghi chú.
        $this->postJson('/api/v1/shifts/current/close', ['lines' => $this->countLines(['Su su' => [110]])])
            ->assertStatus(422)->assertJsonPath('code', 'SHRINK_NOTE_REQUIRED');

        $this->assertSame(120000, $this->remaining('Su su'));
        $this->assertSame(1, Shift::query()->where('status', 'open')->count());
    }

    public function test_a_late_close_still_moves_to_the_calendar_day_of_closing(): void
    {
        $this->getJson('/api/v1/shifts/current')->assertOk()->assertJsonPath('data.work_date', '2026-12-08');

        Date::setTestNow(CarbonImmutable::parse('2026-12-11 08:00:00', 'Asia/Ho_Chi_Minh'));

        $this->postJson('/api/v1/shifts/current/close', ['lines' => $this->countLines()])
            ->assertOk()
            ->assertJsonPath('current.work_date', '2026-12-11');

        // Mỗi ngày chỉ chốt một lần: ca ngày 11/12 phải chờ tới 12/12.
        $this->postJson('/api/v1/shifts/current/close', ['lines' => $this->countLines()])
            ->assertStatus(409)
            ->assertJsonPath('code', 'SHIFT_NOT_DUE');
    }

    public function test_an_empty_shift_moves_to_the_new_business_day_at_the_rollover_hour(): void
    {
        // Sạp A1 có giao dịch ngay từ đầu nên dùng hai vựa mới chưa bán gì, ca mở từ 08/12 rồi nghỉ bán.
        $cases = [
            // Bán lúc 05:59 ngày 10/12: chưa tới giờ chuyển ngày nên thuộc ngày bán 09/12.
            ['A3', '0935555450', '2026-12-10 05:59:00', '2026-12-09'],
            // Bán đúng 06:00 thì đã là ngày bán 10/12.
            ['A4', '0935555451', '2026-12-10 06:00:00', '2026-12-10'],
        ];

        foreach ($cases as [$code, $phone, $firstSaleAt, $workDate]) {
            Date::setTestNow(CarbonImmutable::parse('2026-12-08 13:42:00', 'Asia/Ho_Chi_Minh'));

            $stall = Stall::create(['code' => $code, 'name' => 'Vựa '.$code]);
            Sanctum::actingAs($this->makeStaff($stall, $phone, 'Nhân viên '.$code), ['stall-app']);
            $lot = $this->makeLot($stall, 'Su su', 'Bịch 10 kg', 10, 95000, '2026-12-08 05:00');
            $sale = [
                'customer_id' => null,
                'cash_given' => 95000,
                'lines' => [['lot_id' => $lot->id, 'quantity' => 1, 'unit_price' => 95000]],
            ];

            $id = $this->getJson('/api/v1/shifts/current')->assertOk()
                ->assertJsonPath('data.work_date', '2026-12-08')
                ->json('data.id');

            // Ca rỗng lấy ngày của giao dịch đầu tiên, vẫn là ca đó chứ không mở ca khác.
            Date::setTestNow(CarbonImmutable::parse($firstSaleAt, 'Asia/Ho_Chi_Minh'));
            $this->postJson('/api/v1/sales', $sale)->assertCreated();
            $this->getJson('/api/v1/shifts/current')->assertOk()
                ->assertJsonPath('data.id', $id)
                ->assertJsonPath('data.work_date', $workDate);

            // Đã có giao dịch thì ca giữ nguyên ngày cho tới khi vựa chốt, bán tiếp hôm sau cũng vậy.
            Date::setTestNow(CarbonImmutable::parse('2026-12-11 06:30:00', 'Asia/Ho_Chi_Minh'));
            $this->postJson('/api/v1/sales', $sale)->assertCreated();
            $this->getJson('/api/v1/shifts/current')->assertOk()
                ->assertJsonPath('data.id', $id)
                ->assertJsonPath('data.work_date', $workDate)
                ->assertJsonPath('data.orders_count', 2);

            $this->assertSame(1, Shift::query()->where('stall_id', $stall->id)->count(), $code);
        }
    }
}
