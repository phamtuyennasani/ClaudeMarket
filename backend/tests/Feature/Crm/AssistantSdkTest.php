<?php

namespace Tests\Feature\Crm;

use App\Ai\Agents\Mam;
use App\Ai\Tools\CrmTool;
use App\Services\Crm\AssistantAgentTools;
use App\Services\Crm\AssistantTools;
use App\Services\Crm\ReportTools;
use Closure;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Events\StartingStep;
use Laravel\Ai\Providers\OpenAiCompatibleProvider;

class AssistantSdkTest extends CrmWebTestCase
{
    private ResponseSequence $responses;

    private const SALES = ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today'];

    private const PRODUCT = ['name' => 'Rau mẫu', 'base_unit' => 'kg', 'packagings' => [['unit_name' => 'sọt', 'label' => 'Sọt 10 kg', 'base_qty' => 10]]];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'market.report_assistant' => true, 'market.mam_v2' => true, 'market.mam_v21' => true, 'market.mam_stream' => true,
            'market.wholesale_staff' => true, 'market.mam_db_username' => null,
            'services.report_ai.base_url' => 'https://1.1.1.1/compatible/v1', 'services.report_ai.model' => 'private/model',
            'services.report_ai.key' => 'secret-sdk-test',
        ]);
        Http::preventStrayRequests();
        $this->responses = Http::fakeSequence();
        $this->signIn($this->admin);
    }

    /** @param array<string,mixed> $args */
    private function jsonTool(string $name, array $args): void
    {
        $this->responses->push(['choices' => [['message' => ['role' => 'assistant', 'content' => 'SECRET_PROVIDER_PROSE', 'tool_calls' => [
            ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode((object) $args, JSON_THROW_ON_ERROR)]],
        ]]]]], 200, ['Content-Type' => 'application/json']);
    }

    /** @param list<array{string,array<string,mixed>|string}> $calls */
    private function streamTools(array $calls, ?string $finish = 'tool_calls'): void
    {
        $part = static fn (array $delta, ?string $reason = null): string => 'data: '.json_encode(['choices' => [['index' => 0, 'delta' => $delta, 'finish_reason' => $reason]]], JSON_THROW_ON_ERROR)."\n\n";
        $body = $part(['role' => 'assistant', 'content' => 'SECRET_PROVIDER_PROSE', 'reasoning_content' => 'SECRET_REASONING']);
        foreach ($calls as $i => [$name,$args]) {
            $arguments = is_string($args) ? $args : json_encode((object) $args, JSON_THROW_ON_ERROR);
            $fragments = str_split($arguments, 9);
            $body .= $part(['tool_calls' => [['index' => $i, 'id' => 'call_'.$i, 'type' => 'function', 'function' => ['name' => $name, 'arguments' => array_shift($fragments)]]]]);
            foreach ($fragments as $fragment) {
                $body .= $part(['tool_calls' => [['index' => $i, 'function' => ['arguments' => $fragment]]]]);
            }
        }
        if ($finish) {
            $body .= $part([], $finish)."data: [DONE]\n\n";
        }
        $this->responses->push($body, 200, ['Content-Type' => 'text/event-stream']);
    }

    /** @return non-empty-list<array<string,mixed>> */
    private function frames(string $question, ?string $context = null): array
    {
        $response = $this->postJson('/reports/ask', compact('question', 'context'), ['X-Mam-Stream' => '1'])
            ->assertOk()->assertStreamed()->assertHeader('X-Accel-Buffering', 'no');
        $body = $response->streamedContent();
        foreach (['SECRET_PROVIDER_PROSE', 'SECRET_REASONING', 'secret-sdk-test', 'tool_calls', '_evidence', 'PRIVATE_ERROR'] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
        $frames = array_map(static fn (string $line) => json_decode($line, true, 32, JSON_THROW_ON_ERROR), explode("\n", trim($body)));
        $this->assertNotEmpty($frames);
        $this->assertCount(1, array_column($frames, 'status'));
        $this->assertArrayHasKey('status', end($frames));
        $this->assertArrayHasKey('answer', end($frames));

        return $frames;
    }

    /**
     * JSON Schema treats an empty required list the same as an omitted one.
     *
     * @param  array<array-key,mixed>  $schema
     * @return array<array-key,mixed>
     */
    private static function normalizeSchema(array $schema): array
    {
        if (($schema['required'] ?? null) === []) {
            unset($schema['required']);
        }
        foreach ($schema as $key => $value) {
            if (is_array($value)) {
                $schema[$key] = self::normalizeSchema($value);
            }
        }

        return $schema;
    }

    public function test_sdk_executes_the_authorized_tool_and_never_sends_a_second_prompt_or_report(): void
    {
        $this->sell();
        $steps = $tools = [];
        Event::listen(StartingStep::class, static function (StartingStep $e) use (&$steps) {
            $steps[] = $e;
        });
        Event::listen(InvokingTool::class, static function (InvokingTool $e) use (&$tools) {
            $tools[] = $e;
        });
        $this->jsonTool('sales_summary', self::SALES);
        $this->postJson('/reports/ask', ['question' => 'Doanh thu hôm nay'])->assertOk()
            ->assertJsonPath('summary.revenue', 1515000)->assertDontSee('SECRET_PROVIDER_PROSE');
        Http::assertSentCount(1);
        $this->assertCount(1, $steps);
        $this->assertInstanceOf(Mam::class, $steps[0]->agent);
        $this->assertInstanceOf(OpenAiCompatibleProvider::class, $steps[0]->provider);
        $this->assertCount(1, $tools);
        $this->assertInstanceOf(CrmTool::class, $tools[0]->tool);
        $this->assertSame('sales_summary', $tools[0]->tool->name());
        $request = Http::recorded()[0][0];
        $this->assertSame('https://1.1.1.1/compatible/v1/chat/completions', $request->url());
        $this->assertTrue($request->hasHeader('Authorization', 'Bearer secret-sdk-test'));
        $this->assertSame('private/model', $request['model']);
        $this->assertSame('required', $request['tool_choice']);
        $this->assertFalse($request['stream']);
        $allowed = AssistantAgentTools::extend($this->admin, AssistantTools::available($this->admin) + ReportTools::available($this->admin, true), []);
        $sent = array_column(array_column($request['tools'], 'function'), null, 'name');
        $this->assertSame(array_keys($allowed), array_keys($sent));
        foreach ($allowed as $name => $tool) {
            $this->assertEquals(self::normalizeSchema($tool['function']['parameters']), self::normalizeSchema($sent[$name]['parameters']), $name);
        }
        $this->assertArrayNotHasKey('confirm', $sent);
        $this->assertArrayNotHasKey('mam-crm', config('ai.providers'));
    }

    public function test_streamed_analysis_shows_progress_and_transmits_only_sanitized_observations(): void
    {
        $this->sell();
        $this->streamTools([['crm_investigate', self::SALES + ['targets' => ['stall', 'stock']]]]);
        $this->streamTools([['inspect_stalls', ['scope' => 'all']]]);
        $this->streamTools([['inspect_stock', ['scope' => 'S1']]]);
        $this->streamTools([['finish', ['highlight' => 'E3']]], 'stop');
        $frames = $this->frames('Vì sao doanh thu hôm nay tăng, xem vựa và tồn kho');
        $this->assertSame([1, 2, 3], array_values(array_filter(array_column($frames, 'step'))));
        $end = end($frames);
        $this->assertSame(200, $end['status']);
        $this->assertSame('complete', $end['answer']['investigation']['stop']);
        $this->assertSame('Vựa A1', $end['answer']['results'][2]['scope']);
        $this->assertSame(1515000, $end['answer']['results'][0]['rows'][0]['values']['revenue']);
        Http::assertSentCount(4);
        foreach (Http::recorded()->slice(1) as [$request]) {
            $this->assertTrue($request['stream']);
            $this->assertCount(2, $request['messages']);
            $this->assertStringContainsString('observations', $request->body());
            foreach (['A1', '1515000', 'Su su', 'product_create', 'crm_operation', 'crm_memory'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $request->body());
            }
        }
    }

    public function test_partial_or_forbidden_commands_in_stream_never_open_forms_or_commit(): void
    {
        $this->streamTools([['product_create', self::PRODUCT]], null);
        $this->streamTools([['product_create', self::PRODUCT]], 'length');
        $this->streamTools([['product_create', '{"name":']]);
        $this->streamTools([['confirm', ['confirmed' => true]]]);
        $this->streamTools([['sales_summary', self::SALES], ['product_create', self::PRODUCT]]);
        $this->streamTools([['crm_memory', ['action' => 'remember', 'key' => 'report_days', 'value' => '7', 'confirmed' => true]]]);
        foreach ([502, 502, 422, 422, 502, 422] as $status) {
            $frames = $this->frames('Thử đề xuất');
            $last = end($frames);
            $this->assertSame($status, $last['status']);
            foreach (['token', 'draft', 'task', 'summary', 'results', 'fields'] as $key) {
                $this->assertArrayNotHasKey($key, $last['answer']);
            }
        }
        $this->assertDatabaseCount('assistant_business_memories', 0);
        $this->assertDatabaseCount('products', 3);
        Http::assertSentCount(6);
    }

    public function test_sdk_proposals_and_disable_analysis_switch_cannot_bypass_owner_review(): void
    {
        config(['market.mam_v2' => false]);
        $this->streamTools([['product_create', self::PRODUCT]]);
        $frames = $this->frames('Thêm sản phẩm');
        $draft = end($frames)['answer'];
        $this->assertSame('draft', $draft['kind']);
        $this->assertSame(self::PRODUCT, $draft['fields']);
        $this->assertArrayNotHasKey('token', $draft);
        $this->assertDatabaseCount('products', 3);
        $review = ['tool' => 'product_create', 'values' => $draft['fields'], 'nonce' => (string) Str::uuid()];
        $this->signIn($this->makeWholesale('warehouse', [$this->stall], ['cat_products' => 2, 'reports_stall' => 1]));
        $token = $this->postJson('/reports/assistant/review', $review)->assertOk()->json('token');
        $this->postJson('/reports/assistant/confirm', compact('token') + ['confirmed' => true])->assertForbidden();
        $this->signIn($this->admin);
        $this->postJson('/reports/assistant/confirm', compact('token') + ['confirmed' => true])->assertUnprocessable();
        $token = $this->postJson('/reports/assistant/review', $review)->assertOk()->json('token');
        $this->postJson('/reports/assistant/confirm', compact('token') + ['confirmed' => false])->assertUnprocessable();
        $this->assertDatabaseCount('products', 3);
        $this->postJson('/reports/assistant/confirm', compact('token') + ['confirmed' => true])->assertOk();
        $this->postJson('/reports/assistant/confirm', compact('token') + ['confirmed' => true])->assertUnprocessable();
        $this->assertDatabaseCount('products', 4);
        Http::assertSentCount(1);
    }

    public function test_json_only_gateway_and_signed_chat_history_work_without_retries(): void
    {
        $this->jsonTool('crm_reply', ['topic' => 'greeting', 'message' => 'Chào bạn, mình là Mầm']);
        $first = $this->frames('Xin chào');
        $this->assertSame('chat', end($first)['answer']['kind']);
        $this->assertTrue(Http::recorded()[0][0]['stream']);
        config(['market.mam_stream' => false]);
        $this->jsonTool('crm_memory', ['action' => 'remember', 'key' => 'report_days', 'value' => '7']);
        $frames = $this->frames('Nhớ kỳ 7 ngày', end($first)['answer']['context']);
        $this->assertSame('7', end($frames)['answer']['draft']['value']);
        $request = Http::recorded()[1][0];
        $this->assertFalse($request['stream']);
        $this->assertSame('Xin chào', $request['messages'][1]['content']);
        $this->assertSame('Chào bạn, mình là Mầm', $request['messages'][2]['content']);
        $this->assertDatabaseCount('assistant_business_memories', 0);
        Http::assertSentCount(2);
    }

    public function test_provider_errors_are_sanitized_and_http_options_remain_pinned(): void
    {
        $options = [];
        Http::globalMiddleware(static function (callable $handler) use (&$options): Closure {
            return static function ($request, array $settings) use ($handler, &$options) {
                $options[] = [(string) $request->getUri(), $settings['allow_redirects'], $settings['proxy'], $settings['curl'][CURLOPT_RESOLVE]];

                return $handler($request, $settings);
            };
        });
        $this->responses->push(['error' => ['message' => 'PRIVATE_ERROR']], 429, ['Retry-After' => '1']);
        $this->responses->push('', 302, ['Location' => 'https://example.org/redirect']);
        foreach (['giới hạn', 'chưa phản hồi'] as $message) {
            $frames = $this->frames('Chào');
            $end = end($frames);
            $this->assertSame(502,$end['status']);
            $this->assertStringContainsString($message,$end['answer']['message']);
        }
        Http::assertSentCount(2);
        $this->assertSame(array_fill(0,2,['https://1.1.1.1/compatible/v1/chat/completions', false, '', ['1.1.1.1:443:1.1.1.1']]),$options);
    }
}
