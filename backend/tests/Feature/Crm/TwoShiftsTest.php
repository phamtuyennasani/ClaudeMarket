<?php

namespace Tests\Feature\Crm;

use App\Enums\ShiftMode;
use App\Enums\ShiftSlot;
use App\Enums\ShiftStatus;
use App\Models\Shift;
use App\Services\BankTransferService;
use App\Services\Crm\TodoService;
use App\Services\ShiftService;
use App\Support\MarketSettings;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

/** Vựa bán 2 ca mỗi ngày: ca sáng 06:00 đến 18:00, ca tối 18:00 đến 06:00 hôm sau. */
class TwoShiftsTest extends CrmWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Phần lớn bài gọi API bằng tài khoản vựa; bài nào mở trang CRM thì tự signIn().
        Sanctum::actingAs($this->staff, ['stall-app']);
    }

    private function setMode(ShiftMode $mode): void
    {
        $this->stall = app(ShiftService::class)->changeMode($this->stall, $this->admin, $mode);
        $this->staff->unsetRelation('stall');
    }

    /** Bật 2 ca trong ngày 08/12 rồi chốt ca cả ngày 08/12 lúc 06:12 ngày 09/12: ca sáng 09/12 mở. */
    private function startTwoShifts(): void
    {
        $this->setMode(ShiftMode::Two);
        $this->at('2026-12-09 06:12');
        $this->close()->assertOk();
    }

    private function close(?int $shiftId = null): TestResponse
    {
        $lines = array_map(fn (array $l): array => ['lot_id' => $l['lot_id'], 'book_qty' => $l['book_qty'], 'counted_qty' => $l['book_qty']],
            $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()->json('lines'));

        return $this->postJson('/api/v1/shifts/current/close', ['lines' => $lines] + ($shiftId === null ? [] : ['shift_id' => $shiftId]));
    }

    private function sellOne(): TestResponse
    {
        return $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => 12000,
            'lines' => [['lot_id' => $this->lots['Bắp cải']->id, 'quantity' => 1, 'unit_price' => 12000]],
        ])->assertCreated();
    }

    private function collect(): TestResponse
    {
        return $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 1000])->assertCreated();
    }

    private function assertOpen(string $date, string $slot): void
    {
        $shift = Shift::query()->where('stall_id', $this->stall->id)->where('status', ShiftStatus::Open)->sole();
        $this->assertSame([$date, $slot], [$shift->work_date->toDateString(), $shift->slot->value]);
    }

    public function test_two_shifts_start_on_the_next_business_day(): void
    {
        $this->setMode(ShiftMode::Two);
        $this->assertSame('2026-12-09', $this->stall->shift_mode_from->toDateString());
        $this->assertDatabaseHas('activity_logs', ['action' => 'stall.shift_mode_changed', 'before_text' => '1 ca mỗi ngày', 'after_text' => '2 ca mỗi ngày, từ ngày 09/12']);

        // Hôm nay vẫn là ca cả ngày và chưa chốt được, kể cả sau 18:00.
        $this->assertOpen('2026-12-08', 'full');
        $this->at('2026-12-08 18:30');
        $this->close()->assertStatus(409)->assertJsonPath('code', 'SHIFT_NOT_DUE')
            ->assertJsonPath('message', 'Ca ngày 08/12 chốt được từ ngày 09/12. Mỗi ngày vựa chỉ chốt ca một lần.');

        // Chốt trước giờ chuyển ngày vẫn mở đúng ca sáng của ngày mới.
        $this->at('2026-12-09 05:20');
        $this->close()->assertOk()
            ->assertJsonPath('closed.label', 'Ca ngày 08/12')
            ->assertJsonPath('closed.slot', 'full')
            ->assertJsonPath('closed.starts_at', null)
            ->assertJsonPath('current.label', 'Ca sáng 09/12')
            ->assertJsonPath('current.slot', 'morning')
            ->assertJsonPath('current.starts_at', '2026-12-09T06:00:00+07:00')
            ->assertJsonPath('current.ends_at', '2026-12-09T18:00:00+07:00')
            ->assertJsonPath('current.due_at', '2026-12-09T17:30:00+07:00');
    }

    public function test_a_pending_change_can_be_cancelled(): void
    {
        $this->setMode(ShiftMode::Two);
        $this->setMode(ShiftMode::One);
        $this->assertNull($this->stall->shift_mode_from);

        $this->at('2026-12-09 06:12');
        $this->close()->assertOk()->assertJsonPath('current.slot', 'full')->assertJsonPath('current.work_date', '2026-12-09');
    }

    public function test_each_shift_closes_only_from_half_an_hour_before_it_ends(): void
    {
        $this->startTwoShifts();
        $this->sellOne();

        $this->at('2026-12-09 17:29');
        $this->close()->assertStatus(409)->assertJsonPath('code', 'SHIFT_NOT_DUE')
            ->assertJsonPath('message', 'Ca sáng 09/12 chốt được từ 17:30 ngày 09/12.')
            ->assertJsonPath('meta.due_at', '2026-12-09T17:30:00+07:00');

        // Chốt sớm: đơn bán sau đó, dù chưa tới 18:00, vào ca tối.
        $this->at('2026-12-09 17:30');
        $this->close()->assertOk()->assertJsonPath('current.label', 'Ca tối 09/12')->assertJsonPath('current.ends_at', '2026-12-10T06:00:00+07:00');
        $this->at('2026-12-09 17:45');
        $this->sellOne();
        $this->assertOpen('2026-12-09', 'night');

        // Qua nửa đêm ca tối vẫn chưa chốt được và vẫn nhận đơn.
        foreach (['2026-12-10 00:30', '2026-12-10 05:29'] as $at) {
            $this->at($at);
            $this->sellOne();
            $this->assertOpen('2026-12-09', 'night');
            $this->close()->assertStatus(409)->assertJsonPath('code', 'SHIFT_NOT_DUE');
        }

        $this->at('2026-12-10 05:30');
        $this->close()->assertOk()->assertJsonPath('closed.orders_count', 3)->assertJsonPath('current.label', 'Ca sáng 10/12');
    }

    public function test_sales_after_18h_stay_in_the_morning_shift_until_it_is_closed(): void
    {
        $this->startTwoShifts();
        $this->sellOne();
        $this->at('2026-12-09 18:20');
        $this->sellOne();
        $this->assertOpen('2026-12-09', 'morning');

        // Để tới sáng hôm sau mới chốt: ngày 09 không có ca tối, ca kế là ca sáng ngày 10.
        $this->at('2026-12-10 07:00');
        $this->close()->assertOk()->assertJsonPath('closed.label', 'Ca sáng 09/12')->assertJsonPath('current.label', 'Ca sáng 10/12');
    }

    public function test_an_empty_shift_keeps_its_day_and_slot_until_it_is_closed(): void
    {
        $this->startTwoShifts();
        $this->sellOne();
        $this->at('2026-12-09 18:05');
        $this->close()->assertOk();
        $this->assertOpen('2026-12-09', 'night');

        // Ca tối rỗng qua sáng hôm sau: đơn đầu tiên vẫn vào ca tối, chốt rồi mới có ca sáng.
        $this->at('2026-12-10 06:00');
        $this->sellOne()->assertJsonPath('data.code', 'DB-A1-091226-002');
        $this->assertOpen('2026-12-09', 'night');
        $this->close()->assertOk()->assertJsonPath('closed.label', 'Ca tối 09/12')->assertJsonPath('current.label', 'Ca sáng 10/12');

        // Ca sáng rỗng thì đơn đầu tiên sau 18:00 vẫn vào ca sáng.
        $this->at('2026-12-10 19:00');
        $this->sellOne();
        $this->assertOpen('2026-12-10', 'morning');
    }

    public function test_document_codes_continue_through_the_day_and_transfers_still_match(): void
    {
        $this->startTwoShifts();
        $this->sellOne()->assertJsonPath('data.code', 'DB-A1-091226-001');
        $this->sellOne()->assertJsonPath('data.code', 'DB-A1-091226-002');
        $this->collect()->assertJsonPath('data.code', 'TN-A1-091226-001');

        $this->at('2026-12-09 18:05');
        $this->close()->assertOk()->assertJsonPath('current.next_order_no', 1);

        // Mã đếm tiếp trong ngày, số thứ tự trong ca đếm lại từ 1.
        $this->sellOne()->assertJsonPath('data.code', 'DB-A1-091226-003');
        $this->collect()->assertJsonPath('data.code', 'TN-A1-091226-002');
        $this->getJson('/api/v1/shifts/current')->assertJsonPath('data.next_order_no', 2);

        $match = app(BankTransferService::class)->findDocument('CK DBA1091226003 cam on');
        $this->assertSame('DB-A1-091226-003', $match['code'] ?? null);

        $this->at('2026-12-10 06:05');
        $this->close()->assertOk();
        $this->sellOne()->assertJsonPath('data.code', 'DB-A1-101226-001');
    }

    public function test_a_second_device_cannot_close_the_shift_that_just_opened(): void
    {
        $this->startTwoShifts();
        $this->sellOne();
        $seen = (int) $this->getJson('/api/v1/shifts/current')->json('data.id');

        // Ca sáng để tới 05:40 hôm sau mới chốt thì ca tối vừa mở đã tới hạn: chỉ mã ca mới chặn được máy thứ hai.
        $this->at('2026-12-10 05:40');
        $this->close($seen)->assertOk()->assertJsonPath('current.label', 'Ca tối 09/12');
        $this->close($seen)->assertStatus(409)->assertJsonPath('code', 'SHIFT_ALREADY_CLOSED');
        $this->assertOpen('2026-12-09', 'night');
    }

    public function test_going_back_to_one_shift_waits_for_the_next_day(): void
    {
        $this->startTwoShifts();
        $this->sellOne();
        $this->setMode(ShiftMode::One);
        $this->assertSame('2026-12-10', $this->stall->shift_mode_from->toDateString());

        $this->at('2026-12-09 18:05');
        $this->close()->assertOk()->assertJsonPath('current.label', 'Ca tối 09/12');
        $this->sellOne();

        $this->at('2026-12-10 05:45');
        $this->close()->assertOk()->assertJsonPath('current.label', 'Ca ngày 10/12');
        $this->at('2026-12-10 20:00');
        $this->close()->assertStatus(409)->assertJsonPath('code', 'SHIFT_NOT_DUE');
    }

    public function test_the_morning_shift_is_reminded_the_same_day_and_the_night_shift_the_next_morning(): void
    {
        $this->startTwoShifts();
        $this->sellOne();

        $this->at('2026-12-09 18:29');
        $this->artisan('market:remind-shift-close')->assertSuccessful();
        $this->assertSame(0, $this->notified($this->staff, 'shift.close_reminder'));

        $this->at('2026-12-09 18:30');
        $this->artisan('market:remind-shift-close')->assertSuccessful();
        $this->artisan('market:alert-unclosed-shifts')->assertSuccessful();
        $this->assertSame(1, $this->notified($this->staff, 'shift.close_reminder'));
        $this->assertSame(0, $this->notified($this->admin, 'shift.close_alert'));
        $body = $this->staff->notifications()->get()->first(fn ($n): bool => $n->data['kind'] === 'shift.close_reminder')->data['body'];
        $this->assertStringContainsString('ca sáng 09/12 chưa chốt', $body);

        $this->at('2026-12-09 20:00');
        $this->artisan('market:alert-unclosed-shifts')->assertSuccessful();
        $this->assertSame(1, $this->notified($this->admin, 'shift.close_alert'));

        $this->close()->assertOk();
        $this->sellOne();
        $todos = app(TodoService::class);

        $this->at('2026-12-10 06:59');
        $this->assertSame(0, $todos->dueShifts('close_remind_time')->count());
        $this->at('2026-12-10 07:00');
        $this->assertSame(1, $todos->dueShifts('close_remind_time')->count());
        $this->assertSame(0, $todos->dueShifts('close_alert_time')->count());

        // Giờ nhắc đặt sớm hơn lúc chốt được thì ca tối đợi tới lúc chốt được.
        MarketSettings::put(['close_remind_time' => '05:00']);
        $this->at('2026-12-10 05:15');
        $this->assertSame(0, $todos->dueShifts('close_remind_time')->count());
        $this->at('2026-12-10 05:30');
        $this->assertSame(1, $todos->dueShifts('close_remind_time')->count());
    }

    /** Ca sáng nhắc lần đầu ngay chiều tối hôm đó; vẫn chưa chốt thì từ hôm sau nhắc lại theo giờ nhắc buổi sáng. */
    public function test_a_forgotten_morning_shift_is_reminded_again_every_morning(): void
    {
        $this->startTwoShifts();
        $this->sellOne();

        foreach (['2026-12-09 18:30' => 1, '2026-12-09 22:00' => 1, '2026-12-10 06:59' => 1, '2026-12-10 07:00' => 2, '2026-12-10 18:30' => 2, '2026-12-11 07:00' => 3] as $time => $sent) {
            $this->at($time);
            $this->artisan('market:remind-shift-close')->assertSuccessful();
            $this->assertSame($sent, $this->notified($this->staff, 'shift.close_reminder'), $time);
        }

        $this->assertTrue($this->staff->notifications()->get()->pluck('data.body')->contains(fn (string $b): bool => str_contains($b, 'ca sáng 09/12 chưa chốt, đã trễ 2 ngày.')));
    }

    public function test_both_shifts_of_a_day_are_listed_newest_first_and_reported_under_that_day(): void
    {
        $this->startTwoShifts();
        $this->sellOne();
        $this->at('2026-12-09 18:05');
        $this->close()->assertOk();
        $this->sellOne();
        $this->at('2026-12-10 06:05');
        $this->close()->assertOk();

        $this->assertSame(['Ca tối 09/12', 'Ca sáng 09/12', 'Ca ngày 08/12'], array_column($this->getJson('/api/v1/shifts')->json('data'), 'label'));
        $this->assertSame(['Ca sáng 10/12', 'Ca tối 09/12', 'Ca sáng 09/12'], array_column($this->getJson('/api/v1/periods')->json('shifts'), 'label'));
        $this->getJson('/api/v1/reports/summary?from=2026-12-09&to=2026-12-09')->assertOk()
            ->assertJsonPath('shifts_count', 2)
            ->assertJsonPath('summary.revenue', 24000)
            ->assertJsonPath('revenue_by_shift.0.slot', 'morning')
            ->assertJsonPath('revenue_by_shift.1.slot', 'night');
    }

    public function test_the_wholesaler_closes_the_morning_shift_on_behalf_once_it_is_due(): void
    {
        $this->startTwoShifts();
        $this->sellOne();
        $shift = Shift::query()->where('stall_id', $this->stall->id)->where('slot', ShiftSlot::Morning)->sole();

        $this->at('2026-12-09 17:00');
        $this->signIn($this->admin)->get('/shifts')->assertInertia(fn ($page) => $page->where('shifts.data.0.can_close', false));

        $this->at('2026-12-09 18:10');
        $this->get('/shifts')->assertInertia(fn ($page) => $page->where('shifts.data.0.can_close', true));
        $this->act('post', '/shifts/'.$shift->id.'/close')->assertSessionHas('success', 'Đã chốt thay Sạp A1 ca sáng 09/12.');
        $this->assertOpen('2026-12-09', 'night');
    }

    public function test_shift_hours_in_settings_must_be_in_order(): void
    {
        $this->signIn($this->admin);
        $data = MarketSettings::all();

        $this->act('put', '/settings', ['night_start_time' => '05:00'] + $data)->assertSessionHasErrors('night_start_time');
        $this->act('put', '/settings', ['morning_remind_time' => '17:00'] + $data)->assertSessionHasErrors('morning_remind_time');
        $this->act('put', '/settings', ['morning_alert_time' => '18:15'] + $data)->assertSessionHasErrors('morning_alert_time');
        $this->act('put', '/settings', ['close_early_minutes' => 15] + $data)->assertSessionHasNoErrors();
        $this->assertSame(15, MarketSettings::int('close_early_minutes'));
    }

    public function test_the_stall_page_switches_the_mode_and_shows_when_it_applies(): void
    {
        $this->signIn($this->admin);
        $url = '/catalog/stalls/'.$this->stall->id;
        $data = ['code' => 'A1', 'name' => 'Sạp A1'];

        $this->get('/catalog/stalls')->assertInertia(fn ($page) => $page
            ->where('stalls.0.shift_mode', 'one')
            ->where('stalls.0.shift_mode_pending_from', null)
            ->where('stalls.0.shift_mode_change_from', '2026-12-09')
            ->where('stalls.0.open_shift.label', 'Ca 08/12'));

        $this->act('put', $url, $data + ['shift_mode' => 'ba'])->assertSessionHasErrors('shift_mode');
        $this->act('put', $url, $data + ['shift_mode' => 'two'])->assertSessionHas('success');
        $this->get('/catalog/stalls')->assertInertia(fn ($page) => $page
            ->where('stalls.0.shift_mode', 'two')
            ->where('stalls.0.shift_mode_pending_from', '2026-12-09'));

        // Sửa vựa mà không gửi số ca thì giữ nguyên.
        $this->act('put', $url, $data)->assertSessionHas('success');
        $this->assertSame(ShiftMode::Two, $this->stall->refresh()->shift_mode);

        $this->at('2026-12-09 06:12');
        $this->closeShift($this->stall);
        $this->get('/catalog/stalls')->assertInertia(fn ($page) => $page
            ->where('stalls.0.shift_mode_pending_from', null)
            ->where('stalls.0.open_shift.label', 'Ca sáng 09/12'));

        // Vựa mới chọn 2 ca thì ca đầu tiên đã là ca của giờ lúc tạo.
        $this->at('2026-12-09 19:00');
        $this->act('post', '/catalog/stalls', ['code' => 'B9', 'name' => 'Sạp B9', 'shift_mode' => 'two'])->assertSessionHas('success');
        $this->assertSame(ShiftSlot::Night, Shift::query()->whereRelation('stall', 'code', 'B9')->sole()->slot);
    }

    public function test_crm_pages_name_filter_and_compare_the_two_shifts(): void
    {
        $this->signIn($this->admin);
        $this->get('/shifts')->assertInertia(fn ($page) => $page->where('two_shifts', false));

        Sanctum::actingAs($this->staff, ['stall-app']);
        $this->startTwoShifts();
        $this->sellOne();
        $this->sellOne();
        $this->at('2026-12-09 18:05');
        $this->close()->assertOk();
        $this->sellOne();

        $this->signIn($this->admin);
        $this->get('/shifts')->assertInertia(fn ($page) => $page
            ->where('two_shifts', true)
            ->where('shifts.data.0.short_label', 'Ca tối 09/12')
            ->where('shifts.data.1.short_label', 'Ca sáng 09/12')
            ->where('shifts.data.2.short_label', 'Ca 08/12')
            ->where('summary.open_by_label', [['label' => 'Ca tối 09/12', 'count' => 1]])
            ->where('summary.closed_today.by_label', [['label' => 'Ca 08/12', 'count' => 1], ['label' => 'Ca sáng 09/12', 'count' => 1]])
            ->where('summary.pending.oldest', 'Ca 08/12'));
        $this->get('/shifts?slot=morning')->assertInertia(fn ($page) => $page->has('shifts.data', 1)->where('shifts.data.0.slot', 'morning')->where('filters.slot', 'morning'));

        $range = 'from=2026-12-09&to=2026-12-09';
        $this->get('/reports/stall-revenue?'.$range)->assertInertia(fn ($page) => $page
            ->where('report.totals.revenue', 36000)
            ->has('report.by_day', 1)
            ->where('report.by_day.0.revenue', 36000)
            ->where('report.by_slot.0.slot', 'morning')
            ->where('report.by_slot.0.revenue', 24000)
            ->where('report.by_slot.0.shifts_count', 1)
            ->where('report.by_slot.1.slot', 'night')
            ->where('report.by_slot.1.revenue', 12000)
            ->where('report.by_shift.0.label', 'Ca sáng 09/12'));
        $this->get('/reports/stall-revenue?slot=night&'.$range)->assertInertia(fn ($page) => $page->where('report.totals.revenue', 12000)->has('report.by_shift', 1));

        // Cột "Ca gần nhất" ở Tổng quan là ca sáng vừa chốt trong ngày, không phải ca tối đang mở.
        $this->get('/')->assertInertia(fn ($page) => $page->where('stalls.0.last_shift.label', 'Ca sáng 09/12')->where('stalls.0.open_shift.label', 'Ca tối 09/12'));

        $this->get('/stock/closed?date=2026-12-09')->assertInertia(fn ($page) => $page->has('shifts', 1)->where('shifts.0.shift.short_label', 'Ca sáng 09/12'));
    }

    public function test_the_shift_page_points_out_offline_sales_made_before_it_opened(): void
    {
        $this->startTwoShifts();
        $this->sellOne();
        $this->at('2026-12-09 18:05');
        $this->close()->assertOk();

        // Bán lúc 17:50 khi mất mạng, có mạng lại lúc 18:10: vào ca tối.
        $this->at('2026-12-09 18:10');
        $this->postJson('/api/v1/sales', [
            'customer_id' => null, 'cash_given' => 12000, 'offline_at' => '2026-12-09T17:50:00+07:00',
            'lines' => [['lot_id' => $this->lots['Bắp cải']->id, 'quantity' => 1, 'unit_price' => 12000]],
        ])->assertCreated();
        $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 5000, 'offline_at' => '2026-12-09T17:55:00+07:00'])->assertCreated();
        // Mất mạng sau khi ca đã mở thì không tính.
        $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 7000, 'offline_at' => '2026-12-09T18:06:00+07:00'])->assertCreated();

        $night = Shift::query()->where('stall_id', $this->stall->id)->where('slot', ShiftSlot::Night)->sole();
        $this->signIn($this->admin)->get('/shifts/'.$night->id)->assertInertia(fn ($page) => $page
            ->where('offline_before', ['sales_count' => 1, 'collections_count' => 1, 'amount' => 17000])
            ->where('shift.label', 'Ca tối 09/12'));
    }

    public function test_count_sheet_tells_which_shift_opens_next(): void
    {
        $sheet = fn () => $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk();

        // Vựa 1 ca: ca ngày hôm sau, kể cả khi mở bảng đếm ngay trong ngày.
        $sheet()->assertJsonPath('next_shift', ['work_date' => '2026-12-09', 'slot' => 'full', 'label' => 'Ca ngày 09/12']);

        $this->setMode(ShiftMode::Two);
        $this->at('2026-12-09 06:12');
        $sheet()->assertJsonPath('next_shift.label', 'Ca sáng 09/12');
        $this->close()->assertOk()->assertJsonPath('current.label', 'Ca sáng 09/12');

        $this->sellOne();
        $this->at('2026-12-09 17:40');
        $sheet()->assertJsonPath('next_shift', ['work_date' => '2026-12-09', 'slot' => 'night', 'label' => 'Ca tối 09/12']);
        $this->close()->assertOk()->assertJsonPath('current.label', 'Ca tối 09/12');

        $this->sellOne();
        $this->at('2026-12-10 05:45');
        $sheet()->assertJsonPath('next_shift.label', 'Ca sáng 10/12');
    }
}
