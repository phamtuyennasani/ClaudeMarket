<?php

namespace Tests\Feature\Crm;

use App\Services\SaleService;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

final class AssistantBriefTest extends CrmWebTestCase
{
    private const ASK = '/reports/ask';

    private const HEADERS = ['X-Mam-Brief' => '1'];

    private const SALES = ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today'];

    private ResponseSequence $responses;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'market.report_assistant' => true, 'market.mam_v2' => true, 'market.mam_v21' => true, 'market.mam_stream' => true,
            'market.mam_brief' => true, 'market.wholesale_staff' => true, 'market.mam_db_username' => null,
            'services.report_ai.base_url' => 'https://1.1.1.1/v1', 'services.report_ai.key' => 'brief-key', 'services.report_ai.model' => 'model',
        ]);
        Http::preventStrayRequests();
        $this->responses = Http::fakeSequence();
        $this->signIn($this->admin);
    }

    /** @param array<string,mixed> $args */
    private function reply(string $tool, array $args = []): void
    {
        $this->responses->push(['choices' => [['message' => ['content' => 'PRIVATE_PROVIDER_TEXT', 'tool_calls' => [
            ['id' => 'one', 'type' => 'function', 'function' => ['name' => $tool, 'arguments' => json_encode((object) $args, JSON_THROW_ON_ERROR)]],
        ]]]]], 200, ['Content-Type' => 'application/json']);
    }

    /** @return array<string,mixed> */
    private function facts(int $index): array
    {
        $body = Http::recorded()[$index][0]->data();
        $this->assertSame(['write_brief'], array_column(array_column($body['tools'], 'function'), 'name'));
        $this->assertCount(2, $body['messages']);
        $this->assertSame('required', $body['tool_choice']);
        $facts = $body['messages'][1]['content'];
        foreach (['A1', 'Sạp', 'bịch', 'Cà tím', 'Su su', 'Bắp cải', 'Quán cơm', 'Út Mười', '0908555214', 'PRIVATE', 'context', 'token', 'url', 'source', 'product_id', 'stall_id', 'customer_id', '_evidence', 'report_calendar', 'title', 'assistant.enc'] as $value) {
            $this->assertStringNotContainsString($value, $facts);
        }

        return json_decode($facts, true, 16, JSON_THROW_ON_ERROR);
    }

    public function test_stream_synthesizes_after_read_and_remembers_only_the_safe_follow_up(): void
    {
        $this->sell();
        $this->reply('sales_summary', self::SALES);
        $next = 'Khách nào phát sinh nợ nhiều nhất trong kỳ này?';
        $this->reply('write_brief', ['text' => 'Hôm nay doanh thu đạt {A.revenue} từ {A.orders_count}. Ghi nợ mới {A.new_debt}.', 'next' => $next]);
        $body = $this->postJson(self::ASK, ['question' => 'PRIVATE doanh thu hôm nay'], self::HEADERS + ['X-Mam-Stream' => '1'])->assertOk()->assertStreamed()->streamedContent();
        $this->assertStringContainsString('đang đọc số liệu', $body);
        $this->assertStringNotContainsString('PRIVATE_PROVIDER_TEXT', $body);
        $lines = explode("\n", trim($body));
        $answer = json_decode(end($lines), true, 32, JSON_THROW_ON_ERROR)['answer'];
        $this->assertSame('ai', $answer['brief']['source']);
        $this->assertSame('Hôm nay doanh thu đạt 1.515.000 đ từ 1 đơn. Ghi nợ mới 515.000 đ.', $answer['brief']['text']);
        $this->assertSame($next, $answer['brief']['next']);
        $this->assertSame(1515000, $answer['summary']['revenue']);
        $this->assertNotEmpty($answer['brief']['notes']);
        $row = $this->facts(1)['tables'][0]['rows'][0];
        $this->assertSame(1515000, $row['{A.revenue}']);
        $this->assertSame(1515000, $row['{A.basket}']);
        $this->reply('crm_reply', ['topic' => 'crm_help', 'message' => 'Để mình đối chiếu nhé.']);
        $this->postJson(self::ASK, ['question' => 'Ừ', 'context' => $answer['context']], self::HEADERS)->assertOk();
        $follow = Http::recorded()[2][0]['messages'][0]['content'];
        $this->assertStringContainsString('suggested_read', $follow);
        foreach (['1515000', '1.515.000', '{A.revenue}', 'PRIVATE'] as $secret) {
            $this->assertStringNotContainsString($secret, $follow);
        }
        Http::assertSentCount(3);
    }

    public function test_ranked_products_have_local_names_units_and_shares_over_the_whole_group(): void
    {
        $this->sell();
        $this->reply('product_sales', ['mode' => 'new', 'period' => 'today', 'metric' => 'base_qty', 'stall' => 'A1', 'limit' => 1]);
        $this->reply('write_brief', ['text' => '{A.name} bán chạy nhất với {A.base_qty}, chiếm {A.share_pct} lượng bán cùng đơn vị.']);
        $this->postJson(self::ASK, ['question' => 'Top 1 PRIVATE'], self::HEADERS)->assertOk()
            ->assertJsonPath('brief.text', 'Su su bán chạy nhất với 50 kg, chiếm 41,7% lượng bán cùng đơn vị.')
            ->assertJsonPath('sections.0.count', 3)->assertJsonCount(1, 'sections.0.rows');
        $row = $this->facts(1)['tables'][0]['rows'][0];
        $this->assertSame('product', $row['{A.name}']);
        $this->assertSame(50, $row['{A.base_qty}']);
        $this->assertArrayNotHasKey('{A.profit}', $row);
        Http::assertSentCount(2);
    }

    public function test_investigation_writes_once_at_the_end_with_both_periods_and_no_raw_tables(): void
    {
        $this->sell();
        $this->at('2026-12-09 13:42');
        $this->closeShift($this->stall);
        app(SaleService::class)->create($this->stall, $this->staff, [
            'cash_given' => 95000, 'lines' => [['lot_id' => $this->lots['Su su']->id, 'quantity' => 1, 'unit_price' => 95000]],
        ]);
        $this->reply('crm_investigate', self::SALES + ['targets' => ['product']]);
        $this->reply('inspect_products', ['scope' => 'all']);
        $this->reply('finish', ['highlight' => 'E2']);
        $this->reply('write_brief', ['text' => 'Doanh thu giảm {A.growth_pct}. Số đơn vẫn là {A.orders_count}, giá trị mỗi đơn giảm từ {A.prior_basket} xuống {A.basket}. {B.name} giảm {B.change}.']);
        $answer = $this->postJson(self::ASK, ['question' => 'Vì sao giảm?'], self::HEADERS)->assertOk()
            ->assertJsonPath('brief.source', 'ai')->assertJsonCount(2, 'results')->assertJsonMissingPath('results.0._evidence');
        $this->assertSame('Doanh thu giảm 93,7%. Số đơn vẫn là 1 đơn, giá trị mỗi đơn giảm từ 1.515.000 đ xuống 95.000 đ. Cà tím giảm 680.000 đ.', $answer->json('brief.text'));
        $facts = $this->facts(3);
        $this->assertSame('explain_change', $facts['purpose']);
        $this->assertSame(-1420000, $facts['tables'][0]['rows'][0]['{A.change}']);
        $this->assertSame('product', $facts['tables'][1]['group']);
        $this->assertStringNotContainsString('1515000', Http::recorded()[2][0]->body());
        Http::assertSentCount(4);
    }

    public function test_reversed_direction_is_rejected_even_for_a_known_amount(): void
    {
        $this->sell();
        $this->reply('crm_analyze', ['mode' => 'new', 'group' => 'summary', 'metrics' => ['revenue'], 'period' => 'today', 'compare' => 'previous_period']);
        $this->reply('write_brief', ['text' => 'Doanh thu giảm {A.change} so với hôm qua.']);
        $this->postJson(self::ASK, ['question' => 'So với hôm qua'], self::HEADERS)
            ->assertOk()->assertJsonPath('brief.source', 'crm')->assertJsonPath('rows.0.values.change', 1515000)
            ->assertDontSee('giảm 1.515.000');
        Http::assertSentCount(2);
    }

    public function test_no_extra_ai_request_for_a_day_without_sales_data(): void
    {
        $this->reply('sales_summary', ['period' => 'yesterday'] + self::SALES);
        $this->postJson(self::ASK, ['question' => 'Doanh thu hôm qua'], self::HEADERS)
            ->assertOk()->assertJsonMissingPath('brief')->assertJsonCount(1, 'warnings');
        Http::assertSentCount(1);
    }

    public function test_customer_ledger_only_discloses_the_selected_balance_never_the_ledger_or_identity(): void
    {
        $this->sell();
        $this->reply('crm_lookup', ['resource' => 'customer_ledger', 'query' => $this->customer->phone]);
        $this->reply('write_brief', ['text' => '{A.name} còn nợ {A.debt_balance}.']);
        $this->postJson(self::ASK, ['question' => 'Mở sổ nợ'], self::HEADERS)->assertOk()
            ->assertJsonPath('brief.text', 'Quán cơm Út Mười · A1 còn nợ 18.915.000 đ.');
        $this->assertEquals(['{A.name}' => 'customer_ledger', '{A.debt_balance}' => 18915000], $this->facts(1)['tables'][0]['rows'][0]);
        Http::assertSentCount(2);
    }

    public function test_bad_references_invented_figures_write_calls_or_provider_failures_preserve_original_figures(): void
    {
        $this->sell();
        foreach (['Doanh thu {A.revenue} từ 77 đơn.', 'Doanh thu {A.revenue}, {Z.name}.', 'Đã gửi và cập nhật {A.revenue}.', 'Doanh thu {A.not_real}.', 'bad_tool', 'timeout'] as $invalid) {
            $this->reply('sales_summary', self::SALES);
            match ($invalid) {
                'timeout' => $this->responses->push('PRIVATE_ERROR', 503),
                'bad_tool' => $this->reply('product_create', ['name' => 'PRIVATE', 'base_unit' => 'kg']),
                default => $this->reply('write_brief', ['text' => $invalid]),
            };
            $this->postJson(self::ASK, ['question' => 'Tổng doanh thu'], self::HEADERS)->assertOk()
                ->assertJsonPath('brief.source', 'crm')->assertJsonPath('summary.revenue', 1515000)
                ->assertJsonMissingPath('token')->assertJsonMissingPath('fields')->assertDontSee('PRIVATE_ERROR')->assertDontSee($invalid);
        }
        Http::assertSentCount(12);
        $this->assertDatabaseCount('products', 3);
    }

    public function test_an_admin_draft_chat_and_disabled_feature_never_request_an_extra_turn(): void
    {
        $this->sell();
        $this->reply('product_create', ['name' => 'Rau thử', 'base_unit' => 'kg']);
        $this->postJson(self::ASK, ['question' => 'Thêm Rau thử'], self::HEADERS)->assertOk()
            ->assertJsonPath('kind', 'draft')->assertJsonMissingPath('brief')->assertJsonMissingPath('token');
        $this->reply('crm_reply', ['topic' => 'outside_crm']);
        $this->postJson(self::ASK, ['question' => 'Ngoài CRM'], self::HEADERS)->assertOk()->assertJsonMissingPath('brief');
        config(['market.mam_brief' => false]);
        $this->reply('sales_summary', self::SALES);
        $this->postJson(self::ASK, ['question' => 'Doanh thu'], self::HEADERS)->assertOk()
            ->assertJsonMissingPath('brief')->assertJsonPath('summary.revenue', 1515000);
        Http::assertSentCount(3);
        $this->assertDatabaseCount('products', 3);
    }

    public function test_access_revocation_during_final_call_also_hides_source_tables(): void
    {
        $this->sell();
        $user = $this->makeWholesale('viewer', [$this->stall]);
        $this->signIn($user);
        $this->reply('sales_summary', self::SALES);
        $this->reply('write_brief', ['text' => 'Hôm nay được {A.revenue}.']);
        Event::listen(ResponseReceived::class, static function (ResponseReceived $event) use ($user) {
            if (str_contains($event->request->body(), 'write_brief')) {
                $user->scopedStalls()->detach();
            }
        });
        $this->postJson(self::ASK, ['question' => 'Doanh thu'], self::HEADERS)->assertForbidden()->assertJsonMissingPath('summary');
        Http::assertSentCount(2);
    }
}
