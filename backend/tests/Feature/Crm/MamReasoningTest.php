<?php

namespace Tests\Feature\Crm;

use App\Services\Crm\AssistantReasoning;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\Http;

/** AI đọc bảng kết quả thật, tra tiếp khi còn thiếu, rồi tự viết câu trả lời. Mọi lượt đọc vẫn theo quyền người hỏi. */
class MamReasoningTest extends CrmWebTestCase
{
    private const ASK = '/reports/ask';

    private const HEADERS = ['X-Mam-Brief' => '1'];

    private const TODAY = ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today'];

    private ResponseSequence $responses;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'market.report_assistant' => true, 'market.wholesale_staff' => true, 'market.mam_reason' => true,
            'market.mam_brief' => true, 'market.mam_db_username' => null,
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
            'content' => 'PRIVATE_PROVIDER_TEXT',
            'tool_calls' => [['type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode((object) $args, JSON_THROW_ON_ERROR)]]],
        ]]]]);
    }

    /** @return list<string> */
    private function tools(int $index): array
    {
        return array_column(array_column(Http::recorded()[$index][0]->data()['tools'], 'function'), 'name');
    }

    private function sent(int $index): string
    {
        $messages = Http::recorded()[$index][0]->data()['messages'];

        return end($messages)['content'];
    }

    /** @return array<string,mixed> */
    private function payload(int $index): array
    {
        return json_decode($this->sent($index), true, 32, JSON_THROW_ON_ERROR);
    }

    public function test_the_ai_reads_the_real_table_and_its_answer_returns_with_the_figures(): void
    {
        $this->sell();
        $this->reply('sales_summary', self::TODAY);
        $this->reply('crm_answer', ['text' => "**Hôm nay** doanh thu đạt 1.515.000 đ từ 1 đơn.\n\n\n* Ghi nợ mới 515.000 đ.", 'next' => "Khách nào nợ\nnhiều nhất?"]);

        $answer = $this->postJson(self::ASK, ['question' => 'Hôm nay bán được bao nhiêu?'], self::HEADERS)->assertOk()
            ->assertJsonPath('kind', 'report')->assertJsonPath('summary.revenue', 1515000)
            ->assertJsonPath('brief.source', 'ai')->assertJsonPath('brief.reasoned', true)
            ->assertJsonPath('brief.text', "Hôm nay doanh thu đạt 1.515.000 đ từ 1 đơn.\n\n- Ghi nợ mới 515.000 đ.")
            ->assertJsonPath('brief.next', 'Khách nào nợ nhiều nhất?')->json();
        // Mọi số trong lời đáp đều có trong bảng nên không có ghi chú tự tính.
        $this->assertStringNotContainsString('tự tính', implode(' ', $answer['brief']['notes']));
        $this->assertStringNotContainsString('PRIVATE_PROVIDER_TEXT', json_encode($answer, JSON_THROW_ON_ERROR));

        Http::assertSentCount(2);
        // Lượt đầu được báo trước là sẽ có lượt đọc kết quả.
        $this->assertStringContainsString('bạn sẽ được xem số liệu thật', Http::recorded()[0][0]->data()['messages'][0]['content']);
        // Lượt đọc kết quả chỉ có công cụ đọc và crm_answer.
        $tools = $this->tools(1);
        $this->assertContains('crm_answer', $tools);
        $this->assertContains('crm_read_plan', $tools);
        $this->assertContains('current_stock', $tools);
        foreach (['crm_reply', 'crm_operation', 'receipt_create', 'crm_memory', 'crm_schedule', 'open_crm', 'restock_draft', 'load_skills', 'announcement_send', 'crm_investigate'] as $write) {
            $this->assertNotContains($write, $tools);
        }
        $this->assertStringContainsString('Bước đọc kết quả', Http::recorded()[1][0]->data()['messages'][0]['content']);

        $payload = $this->payload(1);
        $this->assertSame('Hôm nay bán được bao nhiêu?', $payload['question']);
        $this->assertSame(2, $payload['reads_left']);
        $table = $payload['results'][0];
        $this->assertSame(['T1', 'sales_summary'], [$table['id'], $table['tool']]);
        $this->assertSame(1515000, $table['summary']['revenue']);
        $this->assertSame(1, $table['open_shifts']);
        // Không gửi token ngữ cảnh, đường dẫn hay mã nội bộ.
        foreach (['context', 'eyJ', '/reports', 'source', 'filters', 'stall_id', 'product_id', 'rating_ticket'] as $private) {
            $this->assertStringNotContainsString($private, $this->sent(1));
        }
    }

    public function test_the_ai_can_read_again_and_refine_from_the_latest_table(): void
    {
        $this->sell();
        $this->reply('product_sales', ['mode' => 'new', 'period' => 'today', 'metric' => 'base_qty', 'stall' => 'A1']);
        $this->reply('current_stock', ['mode' => 'refine', 'previous_position' => 1]);
        $this->reply('crm_answer', ['text' => 'Su su bán chạy nhất hôm nay và trong kho vẫn còn hàng.']);

        $body = $this->postJson(self::ASK, ['question' => 'Món bán chạy nhất còn hàng không?'], self::HEADERS + ['X-Mam-Stream' => '1'])
            ->assertOk()->assertStreamed()->streamedContent();
        $this->assertStringContainsString('đang đọc kết quả và cân nhắc câu trả lời', $body);
        $lines = explode("\n", trim($body));
        $answer = json_decode(end($lines), true, 32, JSON_THROW_ON_ERROR)['answer'];
        $this->assertSame('batch', $answer['kind']);
        $this->assertCount(2, $answer['results']);
        $this->assertSame('Su su', $answer['results'][0]['sections'][0]['rows'][0]['label']);
        $this->assertSame('Su su', $answer['results'][1]['sections'][0]['rows'][0]['label']);
        $this->assertSame('Su su bán chạy nhất hôm nay và trong kho vẫn còn hàng.', $answer['brief']['text']);
        $this->assertArrayNotHasKey('context', $answer['results'][0]);

        Http::assertSentCount(3);
        // Lượt đọc thứ hai thấy bảng trước là bảng sản phẩm nên mới refine được theo vị trí.
        $this->assertStringContainsString('"tool":"product_sales"', Http::recorded()[1][0]->data()['messages'][0]['content']);
        $second = $this->payload(2);
        $this->assertSame(1, $second['reads_left']);
        $this->assertSame(['T1', 'T2'], array_column($second['results'], 'id'));
        $this->assertSame('Su su', $second['results'][0]['groups'][0]['rows'][0]['label']);
        $this->assertSame('current_stock', $second['results'][1]['tool']);
        $this->assertSame('Su su', $second['results'][1]['groups'][0]['rows'][0]['label']);
        $this->assertSame('hiện tại', $second['results'][1]['period']);
    }

    public function test_later_errors_become_observations_and_a_repeated_read_forces_an_answer(): void
    {
        $this->reply('customer_debt', ['mode' => 'new']);
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'Ông Tèo']);
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'Ông Tèo']);
        $this->reply('crm_answer', ['text' => 'Mình chưa thấy khách tên Tèo. Hiện Quán cơm Út Mười còn nợ 18.400.000 đ.']);

        $this->postJson(self::ASK, ['question' => 'Khách nào còn nợ, có ông Tèo không?'], self::HEADERS)->assertOk()
            ->assertJsonPath('kind', 'report')->assertJsonPath('summary.debt_balance', 18400000)
            ->assertJsonPath('brief.text', 'Mình chưa thấy khách tên Tèo. Hiện Quán cơm Út Mười còn nợ 18.400.000 đ.');

        Http::assertSentCount(4);
        $second = $this->payload(2);
        $this->assertStringContainsString('Mình chưa thấy khách nào có tên gần với', $second['results'][1]['error']);
        $this->assertArrayNotHasKey('rows', $second['results'][1]);
        // AI xin lại đúng bảng đó. Lượt cuối chỉ còn crm_answer và không đọc thêm lần nào.
        $this->assertSame(['crm_answer'], $this->tools(3));
        $this->assertSame(0, $this->payload(3)['reads_left']);
        $this->assertCount(2, $this->payload(3)['results']);
    }

    public function test_reading_stops_after_three_rounds(): void
    {
        $this->sell();
        $this->reply('sales_summary', self::TODAY);
        $this->reply('sales_by_day', self::TODAY);
        $this->reply('sales_by_stall', self::TODAY);
        $this->reply('crm_answer', ['text' => 'Hôm nay chỉ có Sạp A1 bán, doanh thu 1.515.000 đ.']);

        $this->postJson(self::ASK, ['question' => 'Tình hình hôm nay thế nào?'], self::HEADERS)->assertOk()
            ->assertJsonPath('kind', 'batch')->assertJsonCount(3, 'results')->assertJsonPath('brief.reasoned', true);
        Http::assertSentCount(4);
        $this->assertSame([2, 1, 0], [$this->payload(1)['reads_left'], $this->payload(2)['reads_left'], $this->payload(3)['reads_left']]);
        $this->assertContains('crm_read_plan', $this->tools(2));
        $this->assertSame(['crm_answer'], $this->tools(3));
    }

    public function test_figures_the_ai_worked_out_itself_are_flagged(): void
    {
        $this->sell();
        $this->reply('sales_summary', self::TODAY);
        $this->reply('crm_answer', ['text' => 'Doanh thu 1.515.000 đ, tức khoảng 1,5 triệu. Nếu giữ nhịp này cả tuần sẽ đạt 10.605.000 đ, tăng 12% so với 9,4 triệu.']);

        $notes = $this->postJson(self::ASK, ['question' => 'Ước tính doanh thu cả tuần'], self::HEADERS)->assertOk()->json('brief.notes');
        $flag = collect($notes)->first(fn (string $note) => str_contains($note, 'tự tính'));
        $this->assertNotNull($flag);
        $this->assertStringContainsString('10.605.000', $flag);
        $this->assertStringContainsString('9,4 triệu', $flag);
        // Số lấy từ bảng, số làm tròn sát bảng và tỷ lệ phần trăm không bị gắn cờ.
        $this->assertStringNotContainsString('1.515.000', $flag);
        $this->assertStringNotContainsString('1,5 triệu', $flag);
        $this->assertStringNotContainsString('12', str_replace('10.605.000', '', $flag));
        $this->assertContains('Có ca đang mở, số liệu có thể thay đổi.', $notes);
    }

    public function test_tables_stay_inside_the_askers_scope_and_private_details_are_withheld(): void
    {
        $this->makeCustomer($this->stallB, 'Bà Ba', null, 300000);
        $this->signIn($this->makeWholesale('viewer', [$this->stallB]));
        $this->reply('customer_debt', ['mode' => 'new']);
        $this->reply('crm_answer', ['text' => 'Bà Ba còn nợ 300.000 đ.']);
        $this->postJson(self::ASK, ['question' => 'Ai còn nợ?'], self::HEADERS)->assertOk()->assertJsonPath('summary.debt_balance', 300000);
        // Khách của vựa A1 không nằm trong bảng gửi đi.
        $this->assertStringContainsString('Bà Ba', $this->sent(1));
        $this->assertStringNotContainsString('Út Mười', $this->sent(1));
        $this->assertStringNotContainsString('18400000', $this->sent(1));
        // AI được biết người hỏi chỉ xem được vựa nào, để không nói thay cho vựa khác.
        $this->assertSame(['A2'], $this->payload(1)['visible_stalls']);
        $this->assertStringContainsString('visible_stalls', Http::recorded()[1][0]->data()['messages'][0]['content']);
        foreach (['crm_memory', 'crm_operation'] as $tool) {
            $this->assertNotContains($tool, $this->tools(1));
        }

        // Số điện thoại và cấu hình không rời máy chủ, kể cả với chủ CRM.
        $this->signIn($this->admin);
        $this->reply('crm_lookup', ['resource' => 'customers', 'query' => 'Út Mười']);
        $this->reply('crm_answer', ['text' => 'Khách này có trong danh sách bên dưới.']);
        $this->postJson(self::ASK, ['question' => 'Tìm khách Út Mười'], self::HEADERS)->assertOk()->assertJsonPath('kind', 'lookup');
        $this->assertStringContainsString('Út Mười', $this->sent(3));
        $this->assertStringNotContainsString('0908555214', $this->sent(3));
        $this->assertArrayNotHasKey('visible_stalls', $this->payload(3));

        $this->reply('crm_lookup', ['resource' => 'settings']);
        $this->reply('crm_answer', ['text' => 'Cấu hình hiện ở bảng bên dưới.']);
        $this->postJson(self::ASK, ['question' => 'Xem cấu hình'], self::HEADERS)->assertOk()->assertJsonPath('kind', 'lookup');
        $settings = $this->payload(5)['results'][0];
        $this->assertTrue($settings['withheld']);
        $this->assertArrayNotHasKey('rows', $settings);
        $this->assertStringNotContainsString('1.1.1.1', $this->sent(5));
        $this->assertStringNotContainsString('test-token', $this->sent(5));
    }

    public function test_percentages_and_days_left_reach_the_ai_with_one_decimal(): void
    {
        $row = (new \ReflectionMethod(AssistantReasoning::class, 'row'))->invoke(null, [
            'label' => 'Su su', 'growth_pct' => 72.19847, 'share_pct' => 33.333333, 'days_left' => 1.4567, 'base_qty' => 12.3456, 'product_id' => 7,
        ]);
        $this->assertSame(['label' => 'Su su', 'growth_pct' => 72.2, 'share_pct' => 33.3, 'days_left' => 1.5, 'base_qty' => 12.346], $row);
    }

    public function test_the_answer_is_remembered_for_the_next_question(): void
    {
        $this->sell();
        $this->reply('sales_summary', self::TODAY);
        $this->reply('crm_answer', ['text' => 'Hôm nay doanh thu đạt 1.515.000 đ từ 1 đơn.']);
        $context = $this->postJson(self::ASK, ['question' => 'Hôm nay bán được bao nhiêu?'], self::HEADERS)->assertOk()->json('context');

        $this->reply('crm_reply', ['topic' => 'crm_help', 'message' => 'Mình đối chiếu giúp bạn nhé.']);
        $this->postJson(self::ASK, ['question' => 'Vậy là cao hay thấp?', 'context' => $context], self::HEADERS)->assertOk();
        $messages = Http::recorded()[2][0]->data()['messages'];
        $this->assertSame(['Hôm nay bán được bao nhiêu?', 'Hôm nay doanh thu đạt 1.515.000 đ từ 1 đơn.', 'Vậy là cao hay thấp?'],
            array_column(array_slice($messages, 1), 'content'));
        $this->assertStringContainsString('Lời đáp không có ngoặc vuông là câu Mầm đã trả lời', $messages[0]['content']);
    }

    public function test_saved_history_reopens_with_the_answer_the_ai_wrote(): void
    {
        $this->sell();
        $this->reply('sales_summary', self::TODAY);
        $this->reply('crm_answer', ['text' => 'Hôm nay doanh thu đạt 1.515.000 đ từ 1 đơn.']);
        $thread = $this->postJson(self::ASK, ['question' => 'Hôm nay bán được bao nhiêu?'], self::HEADERS + ['X-Mam-History' => '1'])
            ->assertOk()->json('thread');
        $this->assertNotNull($thread);

        $opened = $this->getJson('/reports/assistant/history/'.$thread)->assertOk()
            ->assertJsonPath('turns.0.message', 'Hôm nay doanh thu đạt 1.515.000 đ từ 1 đơn.')->json();
        $this->reply('crm_reply', ['topic' => 'crm_help', 'message' => 'Mình đối chiếu giúp bạn nhé.']);
        $this->postJson(self::ASK, ['question' => 'Vậy là cao hay thấp?', 'context' => $opened['context'], 'thread' => $thread], self::HEADERS + ['X-Mam-History' => '1'])->assertOk();
        $this->assertSame(['Hôm nay bán được bao nhiêu?', 'Hôm nay doanh thu đạt 1.515.000 đ từ 1 đơn.', 'Vậy là cao hay thấp?'],
            array_column(array_slice(Http::recorded()[2][0]->data()['messages'], 1), 'content'));
    }

    public function test_a_failed_reading_turn_still_returns_the_tables(): void
    {
        $this->sell();
        $this->reply('sales_summary', self::TODAY);
        $this->responses->pushStatus(500)->pushStatus(500);

        $this->postJson(self::ASK, ['question' => 'Hôm nay bán được bao nhiêu?'], self::HEADERS)->assertOk()
            ->assertJsonPath('summary.revenue', 1515000)->assertJsonPath('brief.source', 'crm')
            ->assertJsonMissingPath('brief.reasoned');
        // Lượt đọc kết quả hỏng, CRM thử lượt nhận xét bằng mã tạm rồi tự tóm tắt.
        Http::assertSentCount(3);
        $this->assertSame(['write_brief'], $this->tools(2));

        // AI gọi một công cụ ngoài danh sách ở lượt đọc kết quả thì không có gì được chạy.
        $this->reply('sales_summary', self::TODAY);
        $this->reply('crm_operation', ['operation' => 'sale_create']);
        $this->responses->pushStatus(500);
        $this->postJson(self::ASK, ['question' => 'Hôm nay bán được bao nhiêu?'], self::HEADERS)->assertOk()
            ->assertJsonPath('kind', 'report')->assertJsonPath('brief.source', 'crm');
    }

    public function test_first_round_questions_and_the_switches_keep_the_old_behaviour(): void
    {
        $this->sell();
        // Thiếu kỳ ở lượt đầu vẫn hỏi lại người dùng như cũ, không gọi thêm AI.
        $this->reply('sales_summary', ['mode' => 'new', 'metric' => 'revenue']);
        $this->postJson(self::ASK, ['question' => 'Doanh thu bao nhiêu?'], self::HEADERS)->assertOk()
            ->assertJsonPath('kind', 'chat')->assertJsonPath('needs_period', true);
        Http::assertSentCount(1);

        // Trình duyệt không xin lời đáp thì chỉ có bảng.
        $this->reply('sales_summary', self::TODAY);
        $this->postJson(self::ASK, ['question' => 'Doanh thu hôm nay'])->assertOk()->assertJsonMissingPath('brief');
        Http::assertSentCount(2);
        $this->assertStringNotContainsString('bạn sẽ được xem số liệu thật', Http::recorded()[1][0]->data()['messages'][0]['content']);

        // Tắt công tắc thì quay về lượt nhận xét bằng mã tạm, tên và số không gửi đi.
        config(['market.mam_reason' => false]);
        $this->reply('product_sales', ['mode' => 'new', 'period' => 'today', 'metric' => 'base_qty']);
        $this->reply('write_brief', ['text' => '{A.name} bán chạy nhất với {A.base_qty}.']);
        $this->postJson(self::ASK, ['question' => 'Món nào bán chạy?'], self::HEADERS)->assertOk()
            ->assertJsonPath('brief.text', 'Su su bán chạy nhất với 50 kg.')->assertJsonMissingPath('brief.reasoned');
        $this->assertSame(['write_brief'], $this->tools(3));
        $this->assertStringNotContainsString('Su su', $this->sent(3));
    }
}
