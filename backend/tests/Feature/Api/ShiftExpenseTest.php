<?php

namespace Tests\Feature\Api;

use App\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/**
 * Vựa ghi các khoản chi trong ca lúc chốt ca: bốc xếp, cước xe, lương và khoản khác.
 * Tiền báo cáo (tiền nộp về thương lái) là tiền đã thu trừ tổng chi.
 * Đơn mẫu: khách đưa 1.000.000đ nên tiền đã thu của ca là 1.000.000đ.
 */
class ShiftExpenseTest extends MarketTestCase
{
    /** @return array<int, array<string, mixed>> */
    private function countLines(): array
    {
        $sheet = $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()->json('lines');

        return array_map(fn (array $line): array => [
            'lot_id' => $line['lot_id'],
            'book_qty' => $line['book_qty'],
            'counted_qty' => $line['book_qty'],
        ], $sheet);
    }

    private function nextMorning(): void
    {
        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();
        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:12:00', 'Asia/Ho_Chi_Minh'));
    }

    public function test_closing_records_expenses_and_the_report_amount(): void
    {
        $this->nextMorning();

        $this->postJson('/api/v1/shifts/current/close', [
            'lines' => $this->countLines(),
            'expenses' => [
                ['kind' => 'loading', 'amount' => 120000],
                // Khoản cố định để 0 thì không ghi.
                ['kind' => 'freight', 'amount' => 0],
                ['kind' => 'wage', 'amount' => 100000, 'note' => ''],
                ['kind' => 'other', 'name' => '  Tiền điện ', 'amount' => 30000, 'note' => 'Tháng 12'],
            ],
        ])->assertOk()
            ->assertJsonPath('closed.collected', 1000000)
            ->assertJsonPath('closed.expenses_total', 250000)
            ->assertJsonPath('closed.due_amount', 750000)
            ->assertJsonCount(3, 'closed.expenses')
            ->assertJsonPath('closed.expenses.0.kind', 'loading')
            ->assertJsonPath('closed.expenses.0.name', 'Bốc xếp')
            ->assertJsonPath('closed.expenses.0.amount', 120000)
            ->assertJsonPath('closed.expenses.1.name', 'Lương')
            ->assertJsonPath('closed.expenses.1.note', null)
            ->assertJsonPath('closed.expenses.2.kind', 'other')
            ->assertJsonPath('closed.expenses.2.name', 'Tiền điện')
            ->assertJsonPath('closed.expenses.2.note', 'Tháng 12')
            // Ca mới chưa có khoản chi nào.
            ->assertJsonPath('current.expenses_total', 0)
            ->assertJsonPath('current.due_amount', null);

        $shift = Shift::query()->whereDate('work_date', '2026-12-08')->firstOrFail();
        $this->assertSame(250000, $shift->expenses_total);
        $this->assertSame(750000, $shift->dueAmount());
        $this->assertDatabaseCount('shift_expenses', 3);
        $this->assertDatabaseMissing('shift_expenses', ['kind' => 'freight']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'shift.closed', 'subject_id' => $shift->id]);

        // Danh sách ca trước của app có tổng chi, các khoản chi và tiền nộp đã trừ chi.
        $this->getJson('/api/v1/shifts')
            ->assertOk()
            ->assertJsonPath('data.0.expenses_total', 250000)
            ->assertJsonPath('data.0.due_amount', 750000)
            ->assertJsonCount(3, 'data.0.expenses');
    }

    public function test_closing_without_expenses_hands_in_what_was_collected(): void
    {
        $this->nextMorning();

        $this->postJson('/api/v1/shifts/current/close', ['lines' => $this->countLines()])
            ->assertOk()
            ->assertJsonPath('closed.expenses_total', 0)
            ->assertJsonPath('closed.expenses', [])
            ->assertJsonPath('closed.due_amount', 1000000);
    }

    public function test_other_expense_needs_a_name_and_an_amount(): void
    {
        $this->nextMorning();
        $lines = $this->countLines();

        $this->postJson('/api/v1/shifts/current/close', [
            'lines' => $lines,
            'expenses' => [['kind' => 'other', 'name' => '', 'amount' => 30000]],
        ])->assertStatus(422)->assertJsonValidationErrors('expenses.0.name');

        $this->postJson('/api/v1/shifts/current/close', [
            'lines' => $lines,
            'expenses' => [['kind' => 'gas', 'amount' => 30000], ['kind' => 'loading', 'amount' => -5]],
        ])->assertStatus(422)->assertJsonValidationErrors(['expenses.0.kind', 'expenses.1.amount']);

        $this->postJson('/api/v1/shifts/current/close', [
            'lines' => $lines,
            'expenses' => [['kind' => 'loading', 'amount' => 50000], ['kind' => 'other', 'name' => 'Tiền nước', 'amount' => 0]],
        ])->assertStatus(422)
            ->assertJsonPath('code', 'EXPENSE_AMOUNT_REQUIRED')
            ->assertJsonPath('meta.index', 1);

        // Bị từ chối thì ca vẫn mở và chưa ghi khoản chi nào.
        $this->assertDatabaseCount('shift_expenses', 0);
        $this->getJson('/api/v1/shifts/current')->assertOk()->assertJsonPath('data.work_date', '2026-12-08');
    }

    public function test_expense_draft_is_kept_on_the_open_shift_until_closing(): void
    {
        $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()->assertJsonPath('expense_draft', null);

        Date::setTestNow(CarbonImmutable::parse('2026-12-08 10:20:00', 'Asia/Ho_Chi_Minh'));
        $this->putJson('/api/v1/shifts/current/expense-draft', [
            'expenses' => [
                ['kind' => 'loading', 'amount' => 120000],
                // Khoản cố định để 0 thì bỏ.
                ['kind' => 'freight', 'amount' => 0],
                // Nháp giữ cả khoản khác còn thiếu tên hoặc số tiền, để nhập tiếp.
                ['kind' => 'other', 'name' => '', 'amount' => 50000, 'note' => ' Đá lạnh '],
                ['kind' => 'other', 'name' => 'Tiền nước', 'amount' => 0],
                // Khoản khác trống hẳn thì bỏ.
                ['kind' => 'other', 'name' => ' ', 'amount' => 0, 'note' => ''],
            ],
        ])->assertOk()
            ->assertJsonPath('data.total', 170000)
            ->assertJsonPath('data.saved_at', '2026-12-08T10:20:00+07:00')
            ->assertJsonPath('data.saved_by', $this->staff->name)
            ->assertJsonCount(3, 'data.expenses')
            ->assertJsonPath('data.expenses.0', ['kind' => 'loading', 'name' => 'Bốc xếp', 'amount' => 120000, 'note' => null])
            ->assertJsonPath('data.expenses.1', ['kind' => 'other', 'name' => '', 'amount' => 50000, 'note' => 'Đá lạnh'])
            ->assertJsonPath('data.expenses.2.name', 'Tiền nước');

        // Mở lại màn chốt ca (máy nào cũng vậy) thì có bản nháp. Nháp chưa phải khoản chi của ca.
        $this->getJson('/api/v1/shifts/current/count-sheet')
            ->assertOk()
            ->assertJsonPath('expense_draft.total', 170000)
            ->assertJsonPath('expense_draft.saved_by', $this->staff->name)
            ->assertJsonPath('shift.expenses_total', 0);
        $this->assertDatabaseCount('shift_expenses', 0);

        // Lần lưu sau thay cả bản nháp.
        $this->putJson('/api/v1/shifts/current/expense-draft', [
            'expenses' => [['kind' => 'wage', 'amount' => 100000]],
        ])->assertOk()
            ->assertJsonCount(1, 'data.expenses')
            ->assertJsonPath('data.total', 100000);

        $this->nextMorning();
        $this->postJson('/api/v1/shifts/current/close', [
            'lines' => $this->countLines(),
            'expenses' => [['kind' => 'wage', 'amount' => 100000]],
        ])->assertOk()->assertJsonPath('closed.expenses_total', 100000);

        // Chốt xong thì bỏ nháp; ca mới chưa có nháp.
        $closed = Shift::query()->whereDate('work_date', '2026-12-08')->firstOrFail();
        $this->assertNull($closed->expense_draft);
        $this->assertNull($closed->expense_draft_at);
        $this->assertNull($closed->expense_draft_by);
        $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()->assertJsonPath('expense_draft', null);
    }

    public function test_saving_an_empty_draft_clears_it_and_bad_lines_are_refused(): void
    {
        $this->putJson('/api/v1/shifts/current/expense-draft', [
            'expenses' => [['kind' => 'loading', 'amount' => 80000]],
        ])->assertOk();

        $this->putJson('/api/v1/shifts/current/expense-draft', ['expenses' => []])
            ->assertOk()
            ->assertJsonPath('data.expenses', [])
            ->assertJsonPath('data.total', 0);

        $this->putJson('/api/v1/shifts/current/expense-draft', [])
            ->assertStatus(422)->assertJsonValidationErrors('expenses');

        $this->putJson('/api/v1/shifts/current/expense-draft', [
            'expenses' => [['kind' => 'gas', 'amount' => 30000], ['kind' => 'loading', 'amount' => -5]],
        ])->assertStatus(422)->assertJsonValidationErrors(['expenses.0.kind', 'expenses.1.amount']);

        $this->getJson('/api/v1/shifts/current/count-sheet')
            ->assertOk()
            ->assertJsonPath('expense_draft.expenses', [])
            ->assertJsonPath('expense_draft.total', 0);
    }

    public function test_report_shows_what_the_stall_spent_per_shift(): void
    {
        // Ca 08/12: lưu nháp rồi chốt với khoản chi khác bản nháp; báo cáo lấy số chốt.
        $this->putJson('/api/v1/shifts/current/expense-draft', ['expenses' => [['kind' => 'loading', 'amount' => 100000]]])->assertOk();
        $this->nextMorning();
        $this->postJson('/api/v1/shifts/current/close', [
            'lines' => $this->countLines(),
            'expenses' => [['kind' => 'wage', 'amount' => 250000]],
        ])->assertOk();

        // Ca 09/12 đang mở: khoản chi đã lưu nháp là số tạm tính.
        $this->putJson('/api/v1/shifts/current/expense-draft', [
            'expenses' => [['kind' => 'other', 'name' => 'Đá lạnh', 'amount' => 40000]],
        ])->assertOk();

        $rows = $this->getJson('/api/v1/reports/summary?range=7d')
            ->assertOk()
            ->assertJsonPath('summary.spent', 290000)
            ->assertJsonPath('summary.spent_draft', 40000)
            ->json('revenue_by_shift');
        $spent = array_column($rows, 'spent', 'work_date');
        $this->assertSame(250000, $spent['2026-12-08']);
        $this->assertSame(40000, $spent['2026-12-09']);

        // Khoản chi là của cả ca: lọc khách không đổi tiền đã chi.
        $this->getJson('/api/v1/reports/summary?range=7d&customers[]=retail')
            ->assertOk()
            ->assertJsonPath('filtered', true)
            ->assertJsonPath('summary.spent', 290000);
    }
}
