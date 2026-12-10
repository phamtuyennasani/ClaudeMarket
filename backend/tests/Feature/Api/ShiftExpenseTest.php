<?php

namespace Tests\Feature\Api;

use App\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/**
 * Sạp ghi các khoản chi trong ca lúc chốt ca: bốc xếp, cước xe, lương và khoản khác.
 * Tiền báo cáo (tiền nộp về đầu mối) là tiền đã thu trừ tổng chi.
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
}
