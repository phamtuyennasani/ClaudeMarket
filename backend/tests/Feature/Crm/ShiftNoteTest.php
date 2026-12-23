<?php

namespace Tests\Feature\Crm;

use App\Models\Lot;
use App\Models\Shift;
use App\Services\ShiftService;
use Inertia\Testing\AssertableInertia;

/** Ghi chú vựa gửi lúc chốt ca: thương lái đọc trong thông báo, danh sách ca và chi tiết ca. */
class ShiftNoteTest extends CrmWebTestCase
{
    private function closedWith(?string $note): Shift
    {
        $this->sell();
        $this->at('2026-12-09 06:30');
        $lines = Lot::query()->where('stall_id', $this->stall->id)->where('remaining_qty', '>', 0)->get()
            ->map(fn (Lot $lot): array => ['lot_id' => $lot->id, 'book_qty' => $lot->remaining_qty / 1000, 'counted_qty' => $lot->remaining_qty / 1000])->all();

        return app(ShiftService::class)->close($this->stall, $this->staff, $lines, note: $note)['closed'];
    }

    private function noticeBody(): string
    {
        return $this->admin->notifications()->get()->first(fn ($n): bool => $n->data['kind'] === 'shift.closed')->data['body'];
    }

    public function test_wholesaler_reads_the_note_in_the_notice_the_list_and_the_shift_page(): void
    {
        $shift = $this->closedWith('Thiếu 50.000đ, khách hẹn mai trả');

        $this->assertSame(
            'Sạp A1: ca ngày 08/12 đã chốt, tiền nộp về thương lái 1.000.000đ. Chờ xác nhận. Ghi chú của vựa: Thiếu 50.000đ, khách hẹn mai trả',
            $this->noticeBody(),
        );

        $this->signIn($this->admin)->get('/shifts/'.$shift->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('shift.close_note', 'Thiếu 50.000đ, khách hẹn mai trả'));
        $this->get('/shifts?status=pending')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('shifts.data.0.close_note', 'Thiếu 50.000đ, khách hẹn mai trả'));

        // Xác nhận ca có ghi chú riêng của thương lái, không đè lên ghi chú của vựa.
        $this->act('post', '/shifts/'.$shift->id.'/confirm', ['received_amount' => 950000, 'note' => 'Đã hỏi vựa'])->assertRedirect('/');
        $shift->refresh();
        $this->assertSame('Thiếu 50.000đ, khách hẹn mai trả', $shift->close_note);
        $this->assertSame('Đã hỏi vựa', $shift->confirm_note);
    }

    public function test_a_long_note_is_cut_in_the_notice_but_kept_whole_on_the_shift(): void
    {
        $note = str_repeat('Xe về trễ ', 49).'hết';
        $shift = $this->closedWith($note);

        $this->assertStringEndsWith('...', $this->noticeBody());
        $this->assertLessThan(450, mb_strlen($this->noticeBody()));
        $this->assertSame($note, $shift->refresh()->close_note);
    }

    public function test_closing_on_behalf_shows_and_keeps_the_note_the_stall_drafted(): void
    {
        $this->sell();
        app(ShiftService::class)->saveExpenseDraft($this->stall, $this->staff, [['kind' => 'loading', 'amount' => 80000]], 'Quên chốt, nhờ chốt giúp');
        $shift = app(ShiftService::class)->current($this->stall);
        $this->at('2026-12-09 09:30');

        $this->signIn($this->admin)->get('/shifts?close='.$shift->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('closing.expense_draft.note', 'Quên chốt, nhờ chốt giúp'));

        $this->act('post', '/shifts/'.$shift->id.'/close', ['expenses' => [['kind' => 'loading', 'amount' => 80000]]])
            ->assertRedirect('/shifts/'.$shift->id);
        $this->assertSame('Quên chốt, nhờ chốt giúp', $shift->refresh()->close_note);
    }
}
