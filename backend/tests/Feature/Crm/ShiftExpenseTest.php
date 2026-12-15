<?php

namespace Tests\Feature\Crm;

use App\Models\Shift;
use App\Services\Crm\StallReportService;
use App\Services\Crm\TodoService;
use App\Services\ShiftService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

/**
 * Thương lái xem các khoản vựa chi trong ca và nhận tiền báo cáo: tiền đã thu trừ tổng chi.
 * Đơn mẫu: khách đưa 1.000.000đ. Vựa chi 250.000đ nên tiền phải nộp là 750.000đ.
 */
class ShiftExpenseTest extends CrmWebTestCase
{
    private const EXPENSES = [
        ['kind' => 'loading', 'amount' => 120000],
        ['kind' => 'freight', 'amount' => 0],
        ['kind' => 'wage', 'amount' => 100000],
        ['kind' => 'other', 'name' => 'Tiền điện', 'amount' => 30000, 'note' => 'Tháng 12'],
    ];

    private function closedShift(): Shift
    {
        $this->sell();
        $this->at('2026-12-09 06:30');

        return $this->closeShift($this->stall, self::EXPENSES);
    }

    public function test_wholesaler_sees_the_expenses_and_confirms_the_report_amount(): void
    {
        $shift = $this->closedShift();

        $notice = $this->admin->notifications()->get()->first(fn ($n): bool => $n->data['kind'] === 'shift.closed');
        $this->assertSame('Sạp A1: ca ngày 08/12 đã chốt, chi 250.000đ, tiền nộp về thương lái 750.000đ. Chờ xác nhận.', $notice->data['body']);
        $this->assertSame(750000, app(TodoService::class)->lists($this->admin)['unconfirmed_shifts'][0]['due_amount']);

        $this->signIn($this->admin)->get('/shifts/'.$shift->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('shift.collected', 1000000)
            ->where('shift.expenses_total', 250000)
            ->where('shift.due_amount', 750000)
            ->has('shift.expenses', 3)
            ->where('shift.expenses.0.name', 'Bốc xếp')
            ->where('shift.expenses.2.name', 'Tiền điện')
            ->where('shift.expenses.2.note', 'Tháng 12'));

        $this->get('/shifts?status=pending')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('shifts.data.0.expenses_total', 250000)
            ->where('shifts.data.0.due_amount', 750000)
            ->where('summary.pending.due_amount', 750000));

        // Nhận đúng tiền báo cáo là khớp, không cần ghi chú.
        $this->act('post', '/shifts/'.$shift->id.'/confirm', ['received_amount' => 750000])->assertRedirect('/');
        $shift->refresh();
        $this->assertSame(750000, $shift->received_amount);
        $notice = $this->staff->notifications()->get()->first(fn ($n): bool => $n->data['kind'] === 'shift.confirmed');
        $this->assertSame('Ca ngày 08/12: thương lái đã nhận 750.000đ, khớp với tiền phải nộp.', $notice->data['body']);

        $this->get('/shifts/'.$shift->id)->assertInertia(fn (AssertableInertia $page) => $page->where('shift.confirm_diff', 0));
    }

    public function test_stall_revenue_report_shows_expenses_of_each_shift(): void
    {
        $shift = $this->closedShift();

        $day = CarbonImmutable::parse('2026-12-08');
        $service = app(StallReportService::class);
        $rows = collect($service->summarize($service->shifts($this->admin, $day, $day->addDay()))['by_shift'])->keyBy('shift_id');

        $this->assertSame(250000, $rows[$shift->id]['expenses_total']);
        $this->assertSame(750000, $rows[$shift->id]['due_amount']);
        $this->assertSame(1000000, $rows[$shift->id]['sales_paid']);
    }

    public function test_dashboard_subtracts_expenses_from_cash_and_stall_profit(): void
    {
        $this->closedShift();

        $this->signIn($this->admin)->get('/?from=2026-12-08&to=2026-12-08')->assertOk()
            ->assertInertia(function (AssertableInertia $page) {
                $page->where('sales.totals.revenue', 1515000)
                    ->where('sales.totals.collected', 1000000)
                    ->where('sales.totals.expenses_total', 250000)
                    ->where('sales.totals.net_collected', 750000)
                    ->where('sales.by_stall.0.expenses_total', 250000)
                    ->where('sales.by_stall.0.net_collected', 750000)
                    ->where('sales.by_day.0.expenses_total', 250000)
                    ->where('sales.open_shifts_count', 0)
                    ->where('sales.expenses_by_kind', [
                        ['kind' => 'loading', 'label' => 'Bốc xếp', 'amount' => 120000, 'count' => 1],
                        ['kind' => 'wage', 'label' => 'Lương', 'amount' => 100000, 'count' => 1],
                        ['kind' => 'other', 'label' => 'Khoản khác', 'amount' => 30000, 'count' => 1],
                    ]);

                $totals = $page->toArray()['props']['sales']['totals'];
                $this->assertSame($totals['profit'] - 250000, $totals['net_profit']);
            });

        // Ca của hôm nay chưa chốt nên chưa có phát sinh: trang được báo để ghi chú.
        $this->get('/?from=2026-12-08&to=2026-12-09')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sales.totals.expenses_total', 250000)
            ->where('sales.open_shifts_count', 1));
    }

    public function test_stall_revenue_page_subtracts_expenses_like_the_dashboard(): void
    {
        $this->closedShift();

        $this->signIn($this->admin)->get('/reports/stall-revenue?from=2026-12-08&to=2026-12-09')->assertOk()
            ->assertInertia(function (AssertableInertia $page) {
                $page->where('report.totals.collected', 1000000)
                    ->where('report.totals.expenses_total', 250000)
                    ->where('report.totals.net_collected', 750000)
                    ->where('report.by_stall.0.net_collected', 750000)
                    ->where('report.by_day.0.date', '2026-12-08')
                    ->where('report.by_day.0.expenses_total', 250000)
                    ->where('report.by_day.0.net_collected', 750000)
                    ->where('report.expenses_by_kind.0.label', 'Bốc xếp')
                    ->where('report.expenses_by_kind.0.amount', 120000)
                    // Ca ngày 09/12 vừa mở sau khi chốt, chưa có phát sinh.
                    ->where('report.open_shifts_count', 1);

                $totals = $page->toArray()['props']['report']['totals'];
                $this->assertSame($totals['profit'] - 250000, $totals['net_profit']);
            });
    }

    public function test_closing_on_behalf_records_the_expenses_the_stall_reports(): void
    {
        $this->sell();
        $shift = app(ShiftService::class)->current($this->stall);
        $this->at('2026-12-09 09:30');

        $this->signIn($this->admin);
        $this->act('post', '/shifts/'.$shift->id.'/close', [
            'expenses' => [['kind' => 'other', 'name' => '', 'amount' => 5000]],
        ])->assertRedirect('/')->assertSessionHasErrors('expenses.0.name');
        $this->assertTrue($shift->refresh()->isOpen());

        $this->act('post', '/shifts/'.$shift->id.'/close', ['expenses' => self::EXPENSES])
            ->assertRedirect('/shifts/'.$shift->id);

        $shift->refresh();
        $this->assertSame(250000, $shift->expenses_total);
        $this->assertSame(750000, $shift->dueAmount());
        $this->assertSame(['Bốc xếp', 'Lương', 'Tiền điện'], $shift->expenses->pluck('name')->all());
    }
}
