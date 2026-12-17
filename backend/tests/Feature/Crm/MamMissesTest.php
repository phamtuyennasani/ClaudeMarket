<?php

namespace Tests\Feature\Crm;

use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Sổ câu Mầm chưa trả lời được: ghi đúng loại, mã hóa câu hỏi, không gắn tài khoản, không lộ ra trình duyệt. */
class MamMissesTest extends CrmWebTestCase
{
    private const ASK = '/reports/ask';

    private const TODAY = ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today'];

    private ResponseSequence $responses;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'market.report_assistant' => true, 'market.mam_misses' => true, 'market.mam_db_username' => null,
            'services.report_ai.base_url' => 'https://1.1.1.1/v1', 'services.report_ai.model' => 'test-tools', 'services.report_ai.key' => 'test-token',
        ]);
        Http::preventStrayRequests();
        $this->responses = Http::fakeSequence();
        $this->signIn($this->admin);
    }

    /** @param array<string,mixed> $args */
    private function reply(string $name, array $args): void
    {
        $this->responses->push(['choices' => [['finish_reason' => 'tool_calls', 'message' => [
            'tool_calls' => [['type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode((object) $args, JSON_THROW_ON_ERROR)]]],
        ]]]]);
    }

    /** @return list<string> */
    private function reasons(): array
    {
        return DB::table('mam_misses')->orderBy('id')->pluck('reason')->all();
    }

    public function test_each_kind_of_miss_is_recorded_once_and_ordinary_answers_are_not(): void
    {
        $this->sell();
        // Trả lời bình thường và câu hỏi lại kỳ báo cáo không phải câu trượt.
        $this->reply('sales_summary', self::TODAY);
        $this->postJson(self::ASK, ['question' => 'Doanh thu hôm nay'])->assertOk();
        $this->reply('sales_summary', ['mode' => 'new', 'metric' => 'revenue']);
        $this->postJson(self::ASK, ['question' => 'Doanh thu bao nhiêu?'])->assertOk()->assertJsonPath('needs_period', true);
        $this->reply('crm_reply', ['topic' => 'greeting', 'message' => 'Chào bạn, mình là Mầm.']);
        $this->postJson(self::ASK, ['question' => 'Chào Mầm'])->assertOk();
        $this->assertSame([], $this->reasons());

        $this->reply('crm_reply', ['topic' => 'clarification', 'message' => 'Bạn muốn xem khách nợ mình hay khoản mình cần trả?']);
        $this->postJson(self::ASK, ['question' => 'xem nợ đi'])->assertOk()->assertJsonPath('kind', 'chat')->assertJsonMissingPath('miss');
        $this->reply('crm_reply', ['topic' => 'outside_crm']);
        $this->postJson(self::ASK, ['question' => 'Viết bài thơ mùa thu'])->assertOk()->assertJsonMissingPath('miss');
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'Ông Tèo']);
        $this->postJson(self::ASK, ['question' => 'Ông Tèo nợ bao nhiêu?'])->assertUnprocessable();
        $this->reply('run_sql', ['query' => 'select 1']);
        $this->postJson(self::ASK, ['question' => 'Chạy truy vấn giúp mình'])->assertUnprocessable();
        $this->responses->pushStatus(500);
        $this->postJson(self::ASK, ['question' => 'Tồn kho thế nào?'])->assertStatus(502);

        $this->assertSame(['clarify', 'outside', 'asked', 'bad_plan', 'ai_error'], $this->reasons());
        // Câu hỏi được mã hóa, bảng không có cột tài khoản.
        $raw = json_encode(DB::table('mam_misses')->get(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        foreach (['xem nợ đi', 'Ông Tèo', 'user_id', (string) $this->admin->phone] as $private) {
            $this->assertStringNotContainsString($private, $raw);
        }

        $this->assertSame(0, Artisan::call('mam:misses'));
        $output = Artisan::output();
        $this->assertStringContainsString('1 · asked · CRM phải hỏi lại', $output);
        $this->assertStringContainsString('· asked · Ông Tèo nợ bao nhiêu?', $output);
        $this->assertStringContainsString('· clarify · xem nợ đi', $output);
        $this->assertSame(0, Artisan::call('mam:misses', ['--reason' => 'bad_plan']));
        $this->assertStringNotContainsString('Ông Tèo', Artisan::output());
        $this->assertSame(2, Artisan::call('mam:misses', ['--reason' => 'khac']));
    }

    public function test_a_table_without_an_ai_answer_counts_and_receipts_or_the_switch_do_not(): void
    {
        $this->sell();
        config(['market.mam_reason' => true, 'market.mam_brief' => true]);
        $this->reply('sales_summary', self::TODAY);
        $this->responses->pushStatus(500)->pushStatus(500);
        $this->postJson(self::ASK, ['question' => 'Hôm nay bán thế nào?'], ['X-Mam-Brief' => '1'])->assertOk()
            ->assertJsonPath('summary.revenue', 1515000)->assertJsonMissingPath('miss');
        $this->assertSame(['no_answer'], $this->reasons());

        // Nội dung dán để lập phiếu không vào sổ, kể cả khi AI lỗi.
        $this->responses->pushStatus(500);
        $this->postJson(self::ASK, ['question' => 'Su Hà = 6b, Su Minh An 8b', 'intent' => 'receipt_create'])->assertStatus(502);
        $this->assertSame(['no_answer'], $this->reasons());

        config(['market.mam_misses' => false]);
        $this->reply('crm_reply', ['topic' => 'outside_crm']);
        $this->postJson(self::ASK, ['question' => 'Viết bài thơ mùa thu'])->assertOk()->assertJsonMissingPath('miss');
        $this->assertSame(['no_answer'], $this->reasons());
    }
}
