<?php

namespace Tests\Feature\Api;

use App\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;

/** Ghi chú của vựa cho cả ca, gửi lúc chốt ca trên app. Không bắt buộc. */
class ShiftNoteTest extends MarketTestCase
{
    /** @param array<string, mixed> $extra */
    private function close(array $extra = []): TestResponse
    {
        $lines = $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()->json('lines');

        return $this->postJson('/api/v1/shifts/current/close', $extra + [
            'lines' => array_map(fn (array $line): array => [
                'lot_id' => $line['lot_id'],
                'book_qty' => $line['book_qty'],
                'counted_qty' => $line['book_qty'],
            ], $lines),
        ]);
    }

    private function nextMorning(): void
    {
        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();
        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:12:00', 'Asia/Ho_Chi_Minh'));
    }

    public function test_closing_with_a_note_keeps_it_on_the_closed_shift(): void
    {
        $this->nextMorning();

        $this->close(['note' => '  Anh Bảy hẹn mai trả 515.000đ '])
            ->assertOk()
            ->assertJsonPath('closed.close_note', 'Anh Bảy hẹn mai trả 515.000đ')
            // Ghi chú là của ca vừa chốt, ca mới không mang theo.
            ->assertJsonPath('current.close_note', null);

        $this->getJson('/api/v1/shifts')->assertOk()->assertJsonPath('data.0.close_note', 'Anh Bảy hẹn mai trả 515.000đ');
        $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()->assertJsonPath('expense_draft', null);
    }

    public function test_the_note_is_optional_and_limited_to_500_characters(): void
    {
        $this->nextMorning();

        $this->close(['note' => str_repeat('a', 501)])->assertStatus(422)->assertJsonValidationErrors('note');
        $this->getJson('/api/v1/shifts/current')->assertOk()->assertJsonPath('data.work_date', '2026-12-08');

        $this->close(['note' => '   '])->assertOk()->assertJsonPath('closed.close_note', null);
    }

    public function test_the_note_is_saved_with_the_draft_until_closing(): void
    {
        $this->putJson('/api/v1/shifts/current/expense-draft', ['expenses' => [], 'note' => ' Xe về trễ '])
            ->assertOk()
            ->assertJsonPath('data.note', 'Xe về trễ')
            ->assertJsonPath('data.expenses', []);

        // Ca còn mở: ghi chú mới là nháp, chưa phải ghi chú của ca đã chốt.
        $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()
            ->assertJsonPath('expense_draft.note', 'Xe về trễ')
            ->assertJsonPath('shift.close_note', null);

        // App bản cũ lưu nháp khoản chi mà không gửi ghi chú thì ghi chú còn nguyên.
        $this->putJson('/api/v1/shifts/current/expense-draft', ['expenses' => [['kind' => 'loading', 'amount' => 80000]]])
            ->assertOk()->assertJsonPath('data.note', 'Xe về trễ')->assertJsonPath('data.total', 80000);

        $this->nextMorning();
        $this->close()->assertOk()->assertJsonPath('closed.close_note', 'Xe về trễ');
    }

    public function test_clearing_the_note_removes_the_saved_draft(): void
    {
        $draft = fn (?string $note) => $this->putJson('/api/v1/shifts/current/expense-draft', ['expenses' => [], 'note' => $note]);

        $draft('Xe về trễ')->assertOk();
        $draft('')->assertOk()->assertJsonPath('data.note', null);
        $draft(str_repeat('a', 501))->assertStatus(422)->assertJsonValidationErrors('note');

        // Bỏ ghi chú ngay ở lệnh chốt thì ghi chú nháp cũng không theo ca.
        $draft('Xe về trễ')->assertOk();
        $this->nextMorning();
        $this->close(['note' => ''])->assertOk()->assertJsonPath('closed.close_note', null);
        $this->assertNull(Shift::query()->whereDate('work_date', '2026-12-08')->firstOrFail()->close_note);
    }
}
