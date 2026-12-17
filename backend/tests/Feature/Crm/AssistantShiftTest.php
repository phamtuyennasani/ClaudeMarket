<?php

namespace Tests\Feature\Crm;

use App\Enums\ShiftSlot;
use App\Enums\ShiftStatus;
use App\Models\Shift;
use App\Services\Crm\AssistantTools;
use App\Support\MarketTime;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

final class AssistantShiftTest extends CrmWebTestCase
{
    private const LOOKUP = '/reports/assistant/lookup';

    private const OPEN = ['resource' => 'shifts_open'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'market.report_assistant' => true, 'market.mam_v2' => true, 'market.mam_v21' => true,
            'market.mam_brief' => true, 'market.wholesale_staff' => true, 'market.mam_db_username' => null,
            'services.report_ai.base_url' => 'https://1.1.1.1/v1', 'services.report_ai.key' => 'test', 'services.report_ai.model' => 'model',
        ]);
        Http::preventStrayRequests();
        $this->signIn($this->admin);
    }

    private function otherShift(int $daysAgo, ShiftSlot $slot = ShiftSlot::Full, ShiftStatus $status = ShiftStatus::Open): Shift
    {
        $day = MarketTime::today()->subDays($daysAgo);

        return Shift::create([
            'stall_id' => $this->stallB->id, 'work_date' => $day->toDateString(), 'slot' => $slot,
            'opened_at' => $day->utc(), 'status' => $status,
            'closed_at' => $status === ShiftStatus::Closed ? $day->addDay()->utc() : null,
        ]);
    }

    /** @param array<string,mixed> $args */
    private function reply(string $tool, array $args): void
    {
        Http::fakeSequence()->push(['choices' => [['message' => ['tool_calls' => [
            ['id' => 'one', 'type' => 'function', 'function' => ['name' => $tool, 'arguments' => json_encode($args, JSON_THROW_ON_ERROR)]],
        ]]]]], 200, ['Content-Type' => 'application/json']);
    }

    public function test_asking_for_open_shifts_matches_the_crm_even_with_an_old_shift_without_sales(): void
    {
        $old = $this->otherShift(15);
        $this->otherShift(1, status: ShiftStatus::Closed);
        $this->get('/shifts')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('summary.open_count', 2));
        $this->reply('crm_lookup', self::OPEN);

        $this->postJson('/reports/ask', ['question' => 'có bao nhiêu ca đang mở'], ['X-Mam-Brief' => '1'])
            ->assertOk()->assertJsonPath('kind', 'lookup')->assertJsonPath('resource', 'shifts_open')
            ->assertJsonPath('count', 2)->assertJsonPath('message', 'Hiện có 2 ca đang mở.')
            ->assertJsonPath('source', '/shifts?status=open')->assertJsonCount(2, 'rows')
            ->assertJsonPath('rows.0.2', '/shifts/'.$old->id)->assertJsonStructure(['rows' => [[3 => ['tools' => ['shift_close']]]]]);
        $this->assertSame(ShiftStatus::Open, $old->refresh()->status);
        Http::assertSentCount(1);
        $this->postJson(self::LOOKUP, ['resource' => 'shifts_pending'])->assertOk()->assertJsonPath('count', 1);
        $this->postJson(self::LOOKUP, ['resource' => 'shifts_due'])->assertOk()->assertJsonPath('count', 0);
        $this->postJson(self::LOOKUP, ['resource' => 'tasks'])->assertOk()->assertDontSee('shifts_open');
    }

    public function test_shift_counts_remain_separate_when_the_ai_plans_multiple_reads(): void
    {
        $this->otherShift(3, ShiftSlot::Morning);
        $this->otherShift(2, ShiftSlot::Night, ShiftStatus::Closed);
        $this->otherShift(1, ShiftSlot::Morning, ShiftStatus::Closed);
        $this->reply('crm_read_plan', ['steps' => [
            ['tool' => 'crm_lookup', 'resource' => 'shifts_open', 'stall' => 'A2', 'slot' => 'morning'],
            ['tool' => 'crm_lookup', 'resource' => 'shifts_pending'],
            ['tool' => 'crm_lookup', 'resource' => 'shifts_due'],
        ]]);
        $this->postJson('/reports/ask', [
            'question' => 'Vựa A2 còn mấy ca sáng đang mở? Tất cả vựa có bao nhiêu ca chờ xác nhận và ca trễ hạn?',
        ], ['X-Mam-Brief' => '1'])->assertOk()->assertJsonPath('kind', 'batch')
            ->assertJsonPath('results.0.scope', 'A2 · Ca sáng')->assertJsonPath('results.0.count', 1)
            ->assertJsonPath('results.1.count', 2)->assertJsonPath('results.2.count', 0)
            ->assertJsonPath('results.2.message', 'Hiện không có ca nào đến hạn mà chưa chốt.');
        Http::assertSentCount(1);
    }

    public function test_quick_lookup_counts_all_matching_shifts_before_limiting_details(): void
    {
        for ($i = 1; $i <= 23; $i++) {
            $this->otherShift($i);
        }
        $this->getJson('/reports/assistant/menu')->assertOk()->assertJsonPath('reads.shifts_open', 'Ca đang mở');
        $this->postJson(self::LOOKUP, self::OPEN)->assertOk()->assertJsonCount(20, 'rows')
            ->assertJsonPath('count', 24)->assertJsonPath('message', 'Hiện có 24 ca đang mở.');
        $this->postJson(self::LOOKUP, self::OPEN + ['period' => 'today'])->assertOk()->assertJsonPath('count', 1);
        Http::assertNothingSent();
    }

    public function test_filters_use_work_date_stall_and_slot_and_preserve_the_link(): void
    {
        $morning = $this->otherShift(1, ShiftSlot::Morning);
        $this->otherShift(1, ShiftSlot::Night);
        $this->otherShift(2, ShiftSlot::Morning);
        $this->postJson(self::LOOKUP, self::OPEN + ['stall' => 'A2', 'slot' => 'morning', 'period' => 'yesterday'])
            ->assertOk()->assertJsonPath('count', 1)->assertJsonPath('rows.0.2', '/shifts/'.$morning->id)
            ->assertJsonPath('source', '/shifts?status=open&stall_id='.$this->stallB->id.'&slot=morning&from=2026-12-07&to=2026-12-07');
        $this->postJson(self::LOOKUP, self::OPEN + ['slot' => 'late'])->assertUnprocessable();
        $this->postJson(self::LOOKUP, self::OPEN + ['query' => 'không rõ vựa'])->assertUnprocessable();
        $this->postJson(self::LOOKUP, self::OPEN + ['from' => '2026-12-07'])->assertUnprocessable();
        $this->postJson(self::LOOKUP, ['resource' => 'tasks', 'slot' => 'morning'])->assertUnprocessable();
    }

    public function test_zero_is_a_real_answer_and_permissions_apply_to_both_count_and_links(): void
    {
        $this->signIn($this->makeWholesale('viewer', [$this->stallB]));
        $this->postJson(self::LOOKUP, self::OPEN)->assertOk()->assertJsonPath('count', 0)
            ->assertJsonPath('message', 'Hiện không có ca nào đang mở.')->assertJsonCount(0, 'rows');
        $allowed = $this->otherShift(10);
        $response = $this->postJson(self::LOOKUP, self::OPEN)->assertOk()->assertJsonPath('count', 1)->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.1', 'A2 · Sạp A2')->assertJsonPath('rows.0.2', '/shifts/'.$allowed->id)
            ->assertJsonPath('rows.0.3.tools', [])->json();
        // Chuỗi mã hóa ngẫu nhiên của ngữ cảnh có thể chứa hai ký tự A1.
        unset($response['context']);
        $this->assertStringNotContainsString('A1', json_encode($response, JSON_THROW_ON_ERROR));
        $this->postJson(self::LOOKUP, self::OPEN + ['stall' => 'A1'])->assertUnprocessable();

        $hidden = $this->makeWholesale('viewer', levels: ['shifts' => 0]);
        $this->signIn($hidden);
        $this->getJson('/reports/assistant/menu')->assertOk()->assertJsonMissingPath('reads.shifts_open');
        $this->assertArrayNotHasKey('shifts_open', AssistantTools::suggestions($hidden));
        $fields = AssistantTools::available($hidden)['crm_lookup']['function']['parameters']['properties'];
        $this->assertNotContains('shifts_open', $fields['resource']['enum']);
        $this->assertArrayNotHasKey('slot', $fields);
        $this->postJson(self::LOOKUP, self::OPEN)->assertForbidden();
        Http::assertNothingSent();
    }
}
