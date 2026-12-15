<?php

namespace Tests\Feature\Crm;

use App\Models\Shift;
use App\Services\Crm\StallReportService;
use App\Services\Crm\TodoService;
use App\Services\ShiftService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

/**
 * Thương lái xác nhận ca: vựa chốt ca thì ca chờ xác nhận, thương lái nhận tiền, đối chiếu rồi xác nhận.
 * Đơn mẫu: 1.515.000đ, khách đưa 1.000.000đ, nên tiền phải nộp của ca là 1.000.000đ.
 */
class ShiftConfirmTest extends CrmWebTestCase
{
    private function closedShift(): Shift
    {
        $this->sell();
        $this->at('2026-12-09 06:30');

        return $this->closeShift($this->stall);
    }

    public function test_closing_puts_the_shift_in_the_waiting_list_and_tells_the_wholesaler(): void
    {
        $shift = $this->closedShift();

        $this->assertTrue($shift->isPendingConfirm());
        $this->assertSame(1, $this->notified($this->admin, 'shift.closed'));
        $notice = $this->admin->notifications()->get()->first(fn ($n): bool => $n->data['kind'] === 'shift.closed');
        $this->assertSame('Sạp A1: ca ngày 08/12 đã chốt, tiền nộp về thương lái 1.000.000đ. Chờ xác nhận.', $notice->data['body']);
        $this->assertSame($shift->id, $notice->data['data']['shift_id']);

        $todos = app(TodoService::class);
        $this->assertSame(1, $todos->counts($this->admin)['unconfirmed_shifts']);
        $this->assertSame([
            'id' => $shift->id,
            'stall' => ['id' => $this->stall->id, 'code' => 'A1', 'name' => 'Sạp A1'],
            'work_date' => '2026-12-08',
            'label' => 'Ca 08/12',
            'due_amount' => 1000000,
        ], array_diff_key($todos->lists($this->admin)['unconfirmed_shifts'][0], ['closed_at' => 1]));

        // Ngoài phạm vi vựa hoặc không có quyền Ca thì không thấy.
        $this->assertSame(0, $todos->counts($this->makeWholesale('warehouse', [$this->stallB]))['unconfirmed_shifts']);
        $this->assertArrayNotHasKey('unconfirmed_shifts', $todos->counts($this->makeWholesale('viewer', levels: ['shifts' => 0])));
    }

    public function test_closing_on_behalf_does_not_notify_the_wholesaler(): void
    {
        $this->sell();
        $shift = app(ShiftService::class)->current($this->stall);
        $this->at('2026-12-09 09:30');

        $this->signIn($this->admin);
        $this->act('post', '/shifts/'.$shift->id.'/close')->assertRedirect('/shifts/'.$shift->id);

        $this->assertSame(0, $this->notified($this->admin, 'shift.closed'));
        $this->assertTrue($shift->refresh()->isPendingConfirm());
    }

    public function test_confirm_with_matching_amount(): void
    {
        $shift = $this->closedShift();
        $this->at('2026-12-09 10:15');

        $this->signIn($this->admin)->get('/shifts/'.$shift->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('shift.confirm_status', 'pending')
            ->where('shift.due_amount', 1000000)
            ->where('shift.received_amount', null)
            ->where('shift.can_confirm', true));

        $this->act('post', '/shifts/'.$shift->id.'/confirm', ['received_amount' => 1000000])
            ->assertRedirect('/')
            ->assertSessionHas('success', 'Đã xác nhận ca ngày 08/12 của Sạp A1.');

        $shift->refresh();
        $this->assertFalse($shift->isPendingConfirm());
        $this->assertSame($this->admin->id, $shift->confirmed_by);
        $this->assertSame(1000000, $shift->received_amount);
        $this->assertNull($shift->confirm_note);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'shift.confirmed', 'user_id' => $this->admin->id, 'subject_id' => $shift->id,
            'before_text' => 'Chờ xác nhận', 'after_text' => 'Đã xác nhận',
        ]);

        // Vựa được báo là thương lái đã nhận đủ.
        $notice = $this->staff->notifications()->get()->first(fn ($n): bool => $n->data['kind'] === 'shift.confirmed');
        $this->assertSame('Ca ngày 08/12: thương lái đã nhận 1.000.000đ, khớp với tiền phải nộp.', $notice->data['body']);
        $this->assertSame(0, $notice->data['data']['diff']);

        $this->get('/shifts/'.$shift->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('shift.confirm_status', 'confirmed')
            ->where('shift.received_amount', 1000000)
            ->where('shift.confirm_diff', 0)
            ->where('shift.confirmed_by', 'Thương lái')
            ->where('shift.can_confirm', false));

        $this->assertSame(0, app(TodoService::class)->counts($this->admin)['unconfirmed_shifts']);

        // Xác nhận lần nữa thì bị từ chối, số đã ghi không đổi.
        $this->act('post', '/shifts/'.$shift->id.'/confirm', ['received_amount' => 5, 'note' => 'Thử lại'])
            ->assertRedirect('/')->assertSessionHas('error');
        $this->assertSame(1000000, $shift->refresh()->received_amount);
    }

    public function test_confirm_with_a_difference_needs_a_note(): void
    {
        $shift = $this->closedShift();
        $this->signIn($this->admin);

        $this->act('post', '/shifts/'.$shift->id.'/confirm', ['received_amount' => 950000])
            ->assertRedirect('/')
            ->assertSessionHasErrors(['domain' => 'Tiền thực nhận khác tiền phải nộp thì phải ghi chú lý do.']);
        $this->assertTrue($shift->refresh()->isPendingConfirm());

        $this->act('post', '/shifts/'.$shift->id.'/confirm', ['received_amount' => 950000, 'note' => '  Vựa giữ lại 50.000đ tiền xe  '])
            ->assertSessionHas('success');

        $shift->refresh();
        $this->assertSame(950000, $shift->received_amount);
        $this->assertSame('Vựa giữ lại 50.000đ tiền xe', $shift->confirm_note);
        $this->assertDatabaseHas('activity_logs', ['action' => 'shift.confirmed', 'after_text' => 'Đã xác nhận, thiếu 50.000đ']);

        $notice = $this->staff->notifications()->get()->first(fn ($n): bool => $n->data['kind'] === 'shift.confirmed');
        $this->assertSame('Ca ngày 08/12: thương lái đã nhận 950.000đ, thiếu 50.000đ so với tiền phải nộp.', $notice->data['body']);
        // App dựa vào phần chênh để tô màu thông báo.
        $this->assertSame(-50000, $notice->data['data']['diff']);

        $this->get('/shifts/'.$shift->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('shift.confirm_diff', -50000)
            ->where('shift.confirm_note', 'Vựa giữ lại 50.000đ tiền xe'));
    }

    public function test_confirm_rules_and_permissions(): void
    {
        // Ca đang mở thì chưa xác nhận được.
        $this->sell();
        $open = app(ShiftService::class)->current($this->stall);
        $this->signIn($this->admin);
        $this->act('post', '/shifts/'.$open->id.'/confirm', ['received_amount' => 1000000])->assertSessionHas('error');
        $this->assertNull($open->refresh()->confirmed_at);

        $this->at('2026-12-09 06:30');
        $shift = $this->closeShift($this->stall);

        // Thiếu số tiền, số âm.
        $this->act('post', '/shifts/'.$shift->id.'/confirm', [])->assertSessionHasErrors('received_amount');
        $this->act('post', '/shifts/'.$shift->id.'/confirm', ['received_amount' => -1])->assertSessionHasErrors('received_amount');

        // Chỉ xem thì không xác nhận được và trang không hiện nút.
        $this->signIn($this->makeWholesale('viewer'));
        $this->get('/shifts/'.$shift->id)->assertInertia(fn (AssertableInertia $page) => $page->where('shift.can_confirm', false));
        $this->act('post', '/shifts/'.$shift->id.'/confirm', ['received_amount' => 1000000])->assertForbidden();

        // Vựa ngoài phạm vi: coi như không có ca này.
        $this->signIn($this->makeWholesale('warehouse', [$this->stallB], ['shifts' => 2]));
        $this->act('post', '/shifts/'.$shift->id.'/confirm', ['received_amount' => 1000000])->assertNotFound();

        $this->assertTrue($shift->refresh()->isPendingConfirm());
    }

    public function test_shift_list_filters_by_confirmation_and_sums_what_is_waiting(): void
    {
        $shift = $this->closedShift();

        $this->signIn($this->admin)->get('/shifts?status=pending')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('shifts.data', 1)
            ->where('shifts.data.0.id', $shift->id)
            ->where('shifts.data.0.confirm_status', 'pending')
            ->where('shifts.data.0.can_confirm', true)
            ->where('summary.pending', ['count' => 1, 'due_amount' => 1000000, 'oldest' => 'Ca 08/12'])
            ->where('filters.status', 'pending'));

        $this->get('/shifts?status=confirmed')->assertInertia(fn (AssertableInertia $page) => $page->has('shifts.data', 0));

        app(ShiftService::class)->confirm($shift, $this->admin, 1000000, null);

        $this->get('/shifts?status=confirmed')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('shifts.data', 1)
            ->where('shifts.data.0.confirmed_by', 'Thương lái')
            ->where('summary.pending', ['count' => 0, 'due_amount' => 0, 'oldest' => null]));
        $this->get('/shifts?status=pending')->assertInertia(fn (AssertableInertia $page) => $page->has('shifts.data', 0));
        // Lọc "Đã chốt" vẫn gồm cả hai loại.
        $this->get('/shifts?status=closed')->assertInertia(fn (AssertableInertia $page) => $page->has('shifts.data', 1));
    }

    public function test_stall_revenue_report_carries_the_money_handed_in(): void
    {
        $shift = $this->closedShift();
        app(ShiftService::class)->confirm($shift, $this->admin, 950000, 'Thiếu 50.000đ');

        $day = CarbonImmutable::parse('2026-12-08');
        $service = app(StallReportService::class);
        $rows = collect($service->summarize($service->shifts($this->admin, $day, $day->addDay()))['by_shift'])->keyBy('shift_id');

        $this->assertSame('confirmed', $rows[$shift->id]['confirm_status']);
        $this->assertSame(1000000, $rows[$shift->id]['due_amount']);
        $this->assertSame(950000, $rows[$shift->id]['received_amount']);
        $this->assertSame('Thiếu 50.000đ', $rows[$shift->id]['confirm_note']);
        // Tiền phải nộp tách ra tiền bán hàng và tiền thu nợ cũ. Đơn mẫu chưa có lần thu nợ nào.
        $this->assertSame(1000000, $rows[$shift->id]['sales_paid']);
        $this->assertSame(0, $rows[$shift->id]['debt_collected']);
        $this->assertSame(0, $rows[$shift->id]['cash_refunded']);

        // Ca kế đang mở: chưa có gì để nộp.
        $open = app(ShiftService::class)->current($this->stall);
        $this->assertNull($rows[$open->id]['confirm_status']);
        $this->assertNull($rows[$open->id]['due_amount']);
    }

    public function test_app_sees_the_confirmation_of_past_shifts(): void
    {
        $shift = $this->closedShift();
        app(ShiftService::class)->confirm($shift, $this->admin, 950000, 'Thiếu 50.000đ');

        $this->actingAs($this->staff, 'sanctum')->getJson('/api/v1/shifts')->assertOk()
            ->assertJsonPath('data.0.id', $shift->id)
            ->assertJsonPath('data.0.confirm_status', 'confirmed')
            ->assertJsonPath('data.0.due_amount', 1000000)
            ->assertJsonPath('data.0.received_amount', 950000)
            ->assertJsonPath('data.0.confirm_diff', -50000)
            ->assertJsonPath('data.0.confirm_note', 'Thiếu 50.000đ');

        $this->getJson('/api/v1/shifts/current')->assertOk()
            ->assertJsonPath('data.confirm_status', null)
            ->assertJsonPath('data.due_amount', null);
    }
}
