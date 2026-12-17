<?php

namespace Tests\Feature\Crm;

use App\Services\ReturnService;
use App\Services\SaleService;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

class ReportAssistantTest extends CrmWebTestCase
{
    private ResponseSequence $responses;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['market.report_assistant' => true, 'services.report_ai.base_url' => 'https://1.1.1.1/v1', 'services.report_ai.model' => 'test-tools', 'services.report_ai.key' => 'test-token']);
        Http::preventStrayRequests();
        $this->responses = Http::fakeSequence();
    }

    /** @param array<string,mixed> $args */
    private function reply(string $name, array $args): void
    {
        $this->responses->push(['choices' => [['finish_reason' => 'tool_calls', 'message' => [
            'content' => 'Thông tin không đáng tin cậy, bỏ qua.',
            'tool_calls' => [['type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode($args, JSON_THROW_ON_ERROR)]]],
        ]]]]);
    }

    /** @param array<string,mixed> $extra */
    private function report(string $tool, string $metric, string $period = 'today', array $extra = []): void
    {
        $this->reply($tool, ['mode' => 'new', 'period' => $period, 'metric' => $metric] + $extra);
    }

    private function chat(string $message): void
    {
        $this->reply('crm_reply', ['topic' => 'crm_help', 'message' => $message]);
    }

    public function test_mam_offers_permitted_next_steps_without_launching_them_or_repeating_the_introduction(): void
    {
        $this->signIn($this->admin);
        $this->get('/overview/hub')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('auth.features.assistant_name', 'Mầm'));
        $this->reply('crm_reply', ['topic' => 'greeting', 'message' => 'Chào bạn, mình là Mầm!', 'next' => 'tasks']);
        $this->reply('crm_reply', ['topic' => 'crm_help', 'message' => 'Bạn kiểm tra từng lô trước nhé.', 'next' => 'shift_close']);
        $this->reply('crm_reply', ['topic' => 'crm_help', 'message' => 'Bạn chọn ảnh hoặc dán tin nhắn nhé.', 'next' => 'receipt_create']);
        $hello = $this->postJson('/reports/ask', ['question' => 'chào Mầm'])
            ->assertOk()->assertJsonPath('kind', 'chat')->assertJsonPath('suggestion', ['kind' => 'lookup', 'key' => 'tasks', 'label' => 'Xem việc cần xử lý'])
            ->assertJsonMissingPath('rows');
        $this->postJson('/reports/ask', ['question' => 'Hướng dẫn chốt ca với', 'context' => $hello->json('context')])
            ->assertOk()->assertJsonPath('suggestion.kind', 'operation')->assertJsonPath('suggestion.key', 'shift_close')
            ->assertJsonMissingPath('token')->assertJsonMissingPath('task');
        $this->postJson('/reports/ask', ['question' => 'Lập phiếu từ Zalo thế nào?'])
            ->assertOk()->assertJsonPath('suggestion.kind', 'draft')->assertJsonPath('suggestion.key', 'receipt_create')
            ->assertJsonMissingPath('fields')->assertJsonMissingPath('token');
        $requests = Http::recorded()->map(fn ($pair) => $pair[0]->data());
        $prompt = $requests[0]['messages'][0]['content'];
        $this->assertStringContainsString('Bạn là Mầm', $prompt);
        $this->assertStringContainsString('lời chào đầu tiên', $prompt);
        $this->assertStringContainsString('Xem trước', $prompt);
        $this->assertStringNotContainsString('lời chào đầu tiên', $requests[1]['messages'][0]['content']);
        Http::assertSentCount(3);
    }

    public function test_chat_draft_is_copyable_and_no_other_action_is_offered_for_drafts_clarifications_or_outside_questions(): void
    {
        $this->signIn($this->admin);
        $text = 'Bạn giúp mình kiểm tra lại khoản thanh toán nhé. Cảm ơn bạn!';
        foreach (['crm_draft', 'clarification', 'outside_crm'] as $topic) {
            $this->reply('crm_reply', ['topic' => $topic, 'message' => $text, 'next' => 'announcement_send']);
            $result = $this->postJson('/reports/ask', ['question' => 'Câu mẫu '.$topic])->assertOk()
                ->assertJsonPath('kind', 'chat')->assertJsonMissingPath('suggestion')->assertJsonMissingPath('token');
            if ($topic === 'crm_draft') {
                $result->assertJsonPath('message', $text)->assertJsonPath('copyable', true);
            } else {
                $result->assertJsonMissingPath('copyable');
            }
            if ($topic === 'outside_crm') {
                $this->assertStringNotContainsString($text, $result->json('message'));
            }
        }
    }

    public function test_model_cannot_offer_an_unauthorized_action_or_supply_its_own_button(): void
    {
        config(['market.wholesale_staff' => true]);
        $this->signIn($this->makeWholesale('viewer', levels: ['receipts' => 0, 'shifts' => 0]));
        foreach (['receipt_create', 'tasks', 'payables', 'shift_close', 'https://example.invalid', ['key' => 'products']] as $key) {
            $this->reply('crm_reply', ['topic' => 'crm_help', 'message' => 'Mở nhé', 'next' => $key]);
            $this->postJson('/reports/ask', ['question' => 'Bạn có thể giúp gì?'])->assertUnprocessable()->assertJsonMissingPath('suggestion');
        }
        $request = Http::recorded()->first()[0]->data();
        $schema = array_column(array_column($request['tools'], 'function'), 'parameters', 'name');
        $choices = $schema['crm_reply']['properties']['next']['enum'];
        $this->assertContains('products', $choices);
        $this->assertNotContains('shift_close', $choices);
        $this->assertNotContains('payables', $choices);
        $this->assertNotContains('tasks', $choices);
        $this->assertNotContains('receipt_create', $choices);
    }

    public function test_free_conversation_uses_the_model_and_can_continue_into_a_report_and_back(): void
    {
        $this->sell();
        $this->signIn($this->admin);
        $greeting = 'Chào bạn! Hôm nay mình giúp gì được cho bạn?';
        $this->chat($greeting);
        $this->chat('Mình có thể xem hàng bán chạy. Bạn muốn xem khoảng nào?');
        $this->report('product_sales', 'base_qty', 'this_week', ['stall' => 'A1']);
        $this->chat('Rất vui được giúp bạn!');
        $this->reply('product_sales', ['mode' => 'refine', 'metric' => 'orders_count']);
        $this->chat('Mình sẵn sàng.');

        $hello = $this->postJson('/reports/ask', ['question' => 'chào'])
            ->assertOk()->assertJsonPath('kind', 'chat')->assertJsonPath('message', $greeting)
            ->assertJsonMissingPath('tool')->assertJsonMissingPath('filters')->assertJsonMissingPath('summary');
        $this->assertStringContainsString('no-store', (string) $hello->headers->get('Cache-Control'));
        $this->assertStringNotContainsString($greeting, $hello->json('context'));
        $next = $this->postJson('/reports/ask', ['question' => 'Tìm hàng chạy nhất được chứ?', 'context' => $hello->json('context')])
            ->assertOk()->assertJsonPath('kind', 'chat');
        $report = $this->postJson('/reports/ask', ['question' => 'Trong tuần này ở A1 nha', 'context' => $next->json('context')])
            ->assertOk()->assertJsonPath('kind', 'report')->assertJsonPath('tool', 'product_sales')
            ->assertJsonPath('sections.0.rows.0.label', 'Su su')->assertJsonMissingPath('message')
            ->assertDontSee('Thông tin không đáng tin cậy');
        $thanks = $this->postJson('/reports/ask', ['question' => 'Cảm ơn', 'context' => $report->json('context')])
            ->assertOk()->assertJsonPath('message', 'Rất vui được giúp bạn!');
        $this->postJson('/reports/ask', ['question' => 'Còn theo số đơn?', 'context' => $thanks->json('context')])
            ->assertOk()->assertJsonPath('filters.metric', 'orders_count')
            ->assertJsonPath('filters.stall_id', $this->stall->id)->assertJsonPath('filters.from', '2026-12-07');
        $this->postJson('/reports/ask', ['question' => 'Mình bắt đầu lại nha'])->assertOk();

        Http::assertSentCount(6);
        $requests = Http::recorded()->map(fn ($pair) => $pair[0]->data());
        $this->assertSame(['required'], $requests->pluck('tool_choice')->unique()->all());
        $this->assertNotContains('clarify', array_column(array_column($requests[0]['tools'], 'function'), 'name'));
        $this->assertSame(['user', 'assistant', 'user', 'assistant', 'user'], array_column(array_slice($requests[2]['messages'], 1), 'role'));
        $this->assertSame($greeting, $requests[2]['messages'][2]['content']);
        // Sau bảng số, lượt sau vẫn thấy câu người dùng đã gõ kèm một ghi chú loại kết quả, không thấy số hay tên trong bảng.
        $this->assertSame(['user', 'assistant', 'user', 'assistant', 'user', 'assistant', 'user'], array_column(array_slice($requests[3]['messages'], 1), 'role'));
        $this->assertSame('Trong tuần này ở A1 nha', $requests[3]['messages'][5]['content']);
        $this->assertStringStartsWith('[Mầm đã hiển thị một bảng báo cáo', $requests[3]['messages'][6]['content']);
        $this->assertCount(10, $requests[4]['messages']);
        foreach ([3, 4] as $turn) {
            foreach (['Su su', '1515000'] as $private) {
                $this->assertStringNotContainsString($private, json_encode($requests[$turn]['messages'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            }
        }
        $this->assertCount(2, $requests[5]['messages']);
        $this->assertStringNotContainsString('product_sales', $requests[5]['messages'][0]['content']);
    }

    public function test_conversation_has_a_bound_and_is_not_forwarded_to_a_different_provider_or_user(): void
    {
        $this->signIn($this->admin);
        $context = null;
        foreach (range(1, 5) as $index) {
            $this->chat('Lượt '.$index.str_repeat('🌱', 1000));
            $question = 'Ý '.$index.str_repeat('à', 490);
            $context = $this->postJson('/reports/ask', compact('question', 'context'))->assertOk()->json('context');
            $this->assertLessThanOrEqual(32768, strlen($context));
        }
        $messages = Http::recorded()->last()[0]['messages'];
        $this->assertCount(8, $messages);
        $this->assertStringStartsWith('Ý 2', $messages[1]['content']);
        $this->assertSame(900, mb_strlen($messages[2]['content']));
        $this->signIn($this->makeWholesale('viewer'));
        $this->postJson('/reports/ask', compact('question', 'context'))->assertUnprocessable();
        $this->signIn($this->admin);
        config(['services.report_ai.base_url' => 'https://8.8.8.8/v1']);
        $this->postJson('/reports/ask', compact('question', 'context'))->assertUnprocessable();
        Http::assertSentCount(5);
    }

    public function test_follow_up_can_reference_product_position_locally_and_asks_when_units_are_ambiguous(): void
    {
        $this->products['Bắp cải']->update(['base_unit' => 'bó']);
        $this->sell();
        $this->signIn($this->admin);
        $this->report('product_sales', 'base_qty', 'this_week', ['stall' => 'A1']);
        $first = $this->postJson('/reports/ask', ['question' => 'Hàng bán chạy trong tuần ở A1'])
            ->assertOk()->assertJsonCount(2, 'sections')
            ->assertJsonMissingPath('sections.0.rows.0.product_id')->assertJsonMissingPath('filters.positions');
        $this->reply('current_stock', ['mode' => 'refine', 'previous_position' => 1]);
        $ask = $this->postJson('/reports/ask', ['question' => 'Mặt hàng đứng đầu còn bao nhiêu trong kho?', 'context' => $first->json('context')])
            ->assertOk()->assertJsonPath('kind', 'chat')->assertJsonMissingPath('sections');
        $this->reply('current_stock', ['mode' => 'refine', 'previous_position' => 1, 'unit' => 'kg']);
        $this->postJson('/reports/ask', ['question' => 'Nhóm kg nhé', 'context' => $ask->json('context')])
            ->assertOk()->assertJsonPath('filters.group', 'stock')->assertJsonPath('filters.stall_id', $this->stall->id)
            ->assertJsonPath('sections.0.rows.0.label', 'Su su')->assertJsonPath('sections.0.rows.0.unit', 'kg');
        $this->reply('product_sales', ['mode' => 'refine', 'previous_position' => 2, 'unit' => 'kg', 'metric' => 'revenue']);
        $this->postJson('/reports/ask', ['question' => 'Doanh thu món thứ hai nhóm kg?', 'context' => $first->json('context')])
            ->assertOk()->assertJsonPath('sections.0.rows.0.label', 'Cà tím')->assertJsonPath('sections.0.rows.0.revenue', 680000);
        $this->reply('current_stock', ['mode' => 'refine', 'previous_position' => 8]);
        $this->postJson('/reports/ask', ['question' => 'Tồn kho mặt hàng thứ tám?', 'context' => $first->json('context')])
            ->assertOk()->assertJsonPath('kind', 'chat')->assertJsonMissingPath('sections');
        $this->reply('current_stock', ['mode' => 'new', 'previous_position' => 1]);
        $this->postJson('/reports/ask', ['question' => 'Món đầu tiên còn bao nhiêu?'])->assertUnprocessable();
        foreach (Http::recorded() as [$request]) {
            $body = json_encode($request->data(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            foreach (['positions', 'product_id', 'Su su', 'Bắp cải', 'Cà tím', '680000'] as $private) {
                $this->assertStringNotContainsString($private, $body);
            }
        }
    }

    public function test_only_complete_assistant_text_is_displayed_and_a_probe_still_requires_a_tool(): void
    {
        $this->signIn($this->admin);
        $this->reply('crm_reply', ['topic' => 'outside_crm', 'message' => 'internal']);
        $this->postJson('/reports/ask', ['question' => 'Hôm nay thời tiết thế nào?'])->assertOk()
            ->assertJsonPath('kind', 'chat')->assertDontSee('internal')->assertJsonPath('message', fn (string $s) => str_contains($s, 'chỉ hỗ trợ'));
        $this->reply('crm_reply', ['topic' => 'greeting', 'message' => 'Chào bạn!']);
        $this->postJson('/reports/ask', ['question' => 'Hello'])->assertOk()->assertJsonPath('message', 'Chào bạn!')->assertDontSee('internal');
        foreach ([
            ['stop', ['role' => 'system', 'content' => 'internal']],
            ['stop', ['role' => 'assistant', 'content' => ' ']],
            ['length', ['role' => 'assistant', 'content' => 'internal']],
            ['stop', ['content' => [['type' => 'reasoning', 'text' => 'internal']]]],
            ['stop', ['content' => 'internal', 'function_call' => ['name' => 'unverified']]],
        ] as [$finish, $message]) {
            $this->responses->push(['choices' => [['finish_reason' => $finish, 'message' => $message]]]);
            $this->postJson('/reports/ask', ['question' => 'Xin chào'])->assertStatus(502)
                ->assertDontSee('internal')->assertJsonMissingPath('context');
        }
        $this->responses->push(['choices' => [['finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => 'Mình có thể giúp gì cho bạn?']]]]);
        $this->postJson('/settings/ai', ['save' => true, 'base_url' => 'https://1.1.1.1/v1', 'api_key' => 'test-key', 'model' => 'text-only'])
            ->assertStatus(502)->assertDontSee('Mình có thể');
        Storage::disk('local')->assertMissing('crm/assistant.enc');
        Http::assertSent(fn ($request) => $request['model'] === 'text-only' && $request['tool_choice'] === 'required');
    }

    public function test_weekly_ranking_uses_work_dates_and_exact_report_quantities_after_returns(): void
    {
        $this->report('product_sales', 'base_qty', 'this_week');

        $sale = $this->sell();
        app(ReturnService::class)->create($this->stall, $this->staff, $sale->id, [[
            'sale_line_id' => $sale->lines()->where('lot_id', $this->lots['Cà tím']->id)->firstOrFail()->id,
            'quantity' => 1,
        ]]);
        $answer = $this->signIn($this->admin)->postJson('/reports/ask', [
            'question' => 'Thống kê các sản phẩm đc mua nhiều nhất trong tuần',
        ])->assertOk()->assertJsonPath('filters.from', '2026-12-07')
            ->assertJsonPath('filters.to', '2026-12-08')
            ->assertJsonPath('filters.metric', 'base_qty')
            ->assertJsonPath('sections.0.quantity', 100)
            ->assertJsonPath('sections.0.rows.0.label', 'Su su')
            ->assertJsonPath('sections.0.rows.0.base_qty', 50)
            ->assertJsonPath('sections.0.rows.2.label', 'Cà tím')
            ->assertJsonPath('sections.0.rows.2.base_qty', 20)
            ->assertJsonPath('open_shifts', 1);
        $this->assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'));

        $source = $this->get($answer->json('source'))->assertOk()->inertiaProps('report.by_product');
        $this->assertCount(count($source), $answer->json('sections.0.rows'));
        foreach ($answer->json('sections.0.rows') as $row) {
            $product = collect($source)->firstWhere('product_name', $row['label']);
            $this->assertSame($product['base_qty'], $row['base_qty']);
            $this->assertSame($product['base_unit'], $row['unit']);
            $this->assertSame($product['revenue'], $row['revenue']);
            $this->assertSame($product['orders_count'], $row['orders_count']);
        }
    }

    public function test_frequency_counts_each_order_once_per_product_even_with_multiple_lots_or_a_return(): void
    {
        $this->report('product_sales', 'base_qty', 'this_week', ['stall' => 'A1', 'limit' => 2]);
        $this->reply('product_sales', ['mode' => 'refine', 'metric' => 'orders_count']);
        $this->report('product_sales', 'orders_count');

        $this->sell();
        $extra = $this->makeLot($this->stall, 'Bắp cải', 'Ký', 12, 12000, '2026-12-07 20:50', 9500);
        $sale = app(SaleService::class)->create($this->stall, $this->staff, [
            'cash_given' => 24000,
            'lines' => [
                ['lot_id' => $this->lots['Bắp cải']->id, 'quantity' => 1, 'unit_price' => 12000],
                ['lot_id' => $extra->id, 'quantity' => 1, 'unit_price' => 12000],
            ],
        ]);
        app(ReturnService::class)->create($this->stall, $this->staff, $sale->id, [[
            'sale_line_id' => $sale->lines()->where('lot_id', $extra->id)->firstOrFail()->id,
            'quantity' => 1,
        ]]);
        $first = $this->signIn($this->admin)->postJson('/reports/ask', ['question' => 'Top 2 sản phẩm bán chạy tuần này vựa A1'])
            ->assertOk()->assertJsonPath('sections.0.rows.0.label', 'Su su');
        $answer = $this->postJson('/reports/ask', ['question' => 'Theo số đơn', 'context' => $first->json('context')])
            ->assertOk()->assertJsonPath('filters.metric', 'orders_count')
            ->assertJsonPath('filters.stall_id', $this->stall->id)
            ->assertJsonCount(2, 'sections.0.rows')->assertJsonPath('sections.0.rows.0.label', 'Bắp cải')
            ->assertJsonPath('sections.0.rows.0.orders_count', 2)
            ->assertJsonPath('sections.0.rows.0.base_qty', 31)
            ->assertJsonPath('sections.0.rows.1.orders_count', 1);
        $items = $this->get($answer->json('source'))->assertOk()->inertiaProps('report.by_product');
        $this->assertSame(2, collect($items)->firstWhere('product_name', 'Bắp cải')['orders_count']);
        $this->postJson('/reports/ask', ['question' => 'Sản phẩm nào xuất hiện trong nhiều đơn nhất hôm nay?'])
            ->assertOk()->assertJsonPath('filters.metric', 'orders_count')
            ->assertJsonPath('sections.0.rows.0.label', 'Bắp cải');
        config(['market.report_assistant' => false]);
        $this->get($answer->json('source'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('report.by_product.0.orders_count'));
    }

    public function test_selection_and_totals_link_to_same_filtered_stall_report(): void
    {
        $this->report('sales_by_day', 'revenue', 'range', ['from' => '2026-12-05', 'to' => '2026-12-08', 'stall' => 'A1', 'slot' => 'full']);
        $this->report('sales_summary', 'revenue', 'this_week', ['slot' => 'night']);
        $this->report('sales_by_day', 'revenue', 'this_month', ['order' => 'desc']);

        $this->sell();
        $this->signIn($this->admin);
        $result = $this->postJson('/reports/ask', [
            'question' => 'Doanh số từng ngày vựa A1 ca ngày từ 05/12 đến 08/12',
        ])->assertOk()->assertJsonPath('filters.stall_id', $this->stall->id)
            ->assertJsonPath('filters.slot', 'full')
            ->assertJsonPath('summary.revenue', 1515000)
            ->assertJsonPath('summary.collected', 1000000)
            ->assertJsonPath('summary.new_debt', 515000)
            ->assertJsonCount(4, 'sections.0.rows')
            ->assertJsonPath('sections.0.rows.3.revenue', 1515000);
        $this->get($result->json('source'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters.stall_id', (string) $this->stall->id)
            ->where('filters.slot', 'full')
            ->where('report.totals.revenue', $result->json('summary.revenue'))
            ->where('report.totals.new_debt', $result->json('summary.new_debt'))
            ->where('report.by_day.3.revenue', $result->json('sections.0.rows.3.revenue')));
        $this->postJson('/reports/ask', ['question' => 'Doanh số ca tối tuần này'])
            ->assertOk()->assertJsonPath('summary.revenue', 0);
        $this->postJson('/reports/ask', ['question' => 'Ngày nào doanh thu cao nhất tháng này?'])
            ->assertOk()->assertJsonPath('sections.0.rows.0.label', '08/12/2026');
    }

    public function test_follow_up_requeries_sales_and_changes_only_requested_filters(): void
    {
        $this->report('product_sales', 'base_qty', 'this_week', ['limit' => 2, 'stall' => 'A1']);
        $this->reply('product_sales', ['mode' => 'refine', 'metric' => 'revenue']);
        $this->reply('product_sales', ['mode' => 'refine', 'stall' => 'A2']);
        $this->report('sales_summary', 'revenue', 'last_days', ['days' => 7]);

        $this->sell();
        $this->signIn($this->admin);
        $result = $this->postJson('/reports/ask', ['question' => 'Top 2 sản phẩm bán chạy trong tuần này tại A1'])
            ->assertOk()->assertJsonCount(2, 'sections.0.rows')
            ->assertJsonPath('sections.0.rows.0.label', 'Su su');
        $this->sell();
        $next = $this->postJson('/reports/ask', ['question' => 'Tính theo doanh thu', 'context' => $result->json('context')])
            ->assertOk()->assertJsonPath('filters.stall_id', $this->stall->id)
            ->assertJsonPath('filters.metric', 'revenue')->assertJsonCount(2, 'sections.0.rows')
            ->assertJsonPath('sections.0.rows.0.label', 'Cà tím')
            ->assertJsonPath('sections.0.rows.0.revenue', 1360000);
        $this->postJson('/reports/ask', ['question' => 'Còn vựa A2 thì sao?', 'context' => $next->json('context')])
            ->assertOk()->assertJsonPath('filters.stall_id', $this->stallB->id)
            ->assertJsonPath('filters.metric', 'revenue')
            ->assertJsonPath('sections', [])->assertJsonCount(1, 'warnings');
        $this->postJson('/reports/ask', ['question' => 'Doanh thu 7 ngày qua', 'context' => $next->json('context')])
            ->assertOk()->assertJsonPath('filters.group', 'summary')
            ->assertJsonPath('filters.from', '2026-12-02')->assertJsonPath('filters.stall_id', null);
    }

    public function test_quantity_ranks_are_per_unit_and_named_products_are_exact_matches(): void
    {
        $this->report('product_sales', 'base_qty', 'this_week', ['limit' => 1]);
        $this->report('product_sales', 'base_qty', 'this_month', ['unit' => 'kg', 'product' => 'Ca tim']);
        $this->report('product_sales', 'revenue', 'range', ['product' => 'Su su', 'from' => '2026-12-08', 'to' => '2026-12-08']);

        $this->products['Bắp cải']->update(['base_unit' => 'bó']);
        $this->sell();
        $this->signIn($this->admin)->postJson('/reports/ask', ['question' => 'top1 sp ban chay tuan nay'])
            ->assertOk()->assertJsonCount(2, 'sections')->assertJsonCount(1, 'warnings')
            ->assertJsonCount(1, 'sections.0.rows')->assertJsonCount(1, 'sections.1.rows')
            ->assertJsonPath('sections.0.quantity', 90)->assertJsonPath('sections.1.quantity', 30);
        $this->postJson('/reports/ask', ['question' => 'Ca tim ban duoc bao nhieu kg thang 12/2026?'])
            ->assertOk()->assertJsonCount(1, 'sections.0.rows')
            ->assertJsonPath('sections.0.rows.0.base_qty', 40);
        $this->postJson('/reports/ask', ['question' => 'Doanh thu Su su ngày 2026-12-08'])
            ->assertOk()->assertJsonPath('sections.0.rows.0.revenue', 475000);
    }

    public function test_no_default_to_sample_data_or_other_period_when_week_is_empty(): void
    {
        $this->report('product_sales', 'base_qty', 'this_week');
        $this->reply('product_sales', ['mode' => 'refine', 'period' => 'last_week']);

        $this->sell();
        $this->at('2026-12-17 09:30');
        $result = $this->signIn($this->admin)->postJson('/reports/ask', ['question' => 'Thống kê các sản phẩm đc mua nhiều nhất trong tuần'])
            ->assertOk()->assertJsonPath('filters.from', '2026-12-14')
            ->assertJsonPath('filters.to', '2026-12-17')
            ->assertJsonPath('sections', [])->assertJsonCount(1, 'warnings');
        $this->postJson('/reports/ask', ['question' => 'Còn tuần trước?', 'context' => $result->json('context')])
            ->assertOk()->assertJsonPath('filters.from', '2026-12-07')
            ->assertJsonPath('filters.to', '2026-12-13')
            ->assertJsonPath('sections.0.rows.0.base_qty', 50);
    }

    public function test_ambiguous_unsupported_or_invalid_filters_ask_for_clarification(): void
    {
        $this->sell();
        $this->signIn($this->admin);
        foreach ([
            ['sales_summary', ['mode' => 'new', 'metric' => 'revenue', 'period' => 'range', 'from' => '2026-02-31', 'to' => '2026-12-08']],
            ['sales_summary', ['mode' => 'new', 'metric' => 'revenue', 'period' => 'range', 'from' => '2026-12-08', 'to' => '2026-12-09']],
            ['sales_summary', ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today', 'stall' => 'A9']],
            ['product_sales', ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today', 'limit' => 500]],
            ['product_sales', ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today', 'limit' => '10']],
            ['product_sales', ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today', 'slot' => 'noon']],
            ['product_sales', ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today', 'product' => 'Mít']],
            ['product_sales', ['mode' => 'new', 'metric' => 'net_profit', 'period' => 'today']],
            ['sales_summary', ['mode' => 'refine']],
            ['sales_summary', ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today', 'sql' => 'not allowed']],
            ['create_receipt', ['mode' => 'new']],
            ['clarify', ['reason' => 'unsupported']],
        ] as [$tool,$args]) {
            $this->reply($tool, $args);
            $this->postJson('/reports/ask', ['question' => 'Yêu cầu cần kiểm tra'])->assertUnprocessable()->assertJsonValidationErrors('question');
        }
    }

    public function test_tool_arguments_preserve_product_names_and_unit_filters(): void
    {
        $this->report('product_sales', 'revenue', 'range', ['product' => 'Hành lá', 'from' => '2026-12-05', 'to' => '2026-12-08']);
        $this->report('product_sales', 'base_qty', 'today', ['product' => 'Bí đỏ', 'unit' => 'kg']);
        $this->report('product_sales', 'base_qty', 'last_days', ['days' => 7, 'stall' => 'A1', 'limit' => 5]);
        $this->report('product_sales', 'base_qty', 'this_week', ['unit' => 'bó']);
        $this->reply('product_sales', ['mode' => 'refine', 'metric' => 'revenue']);
        $this->report('product_sales', 'base_qty', 'last_week');
        $this->reply('product_sales', ['mode' => 'new', 'metric' => 'base_qty']);
        $this->report('product_sales', 'base_qty', 'today');

        $this->products['Bắp cải']->update(['name' => 'Hành lá', 'base_unit' => 'bó']);
        $this->products['Cà tím']->update(['name' => 'Bí đỏ']);
        $this->sell();
        $this->signIn($this->admin);
        $this->postJson('/reports/ask', ['question' => 'Doanh số Hành lá từ 05/12 đến nay'])
            ->assertOk()->assertJsonPath('filters.from', '2026-12-05')
            ->assertJsonPath('filters.to', '2026-12-08')->assertJsonPath('sections.0.rows.0.revenue', 360000);
        $this->postJson('/reports/ask', ['question' => 'Bí đỏ bán được bao nhiêu kg hôm nay?'])
            ->assertOk()->assertJsonPath('sections.0.quantity', 40);
        $this->postJson('/reports/ask', ['question' => 'Cho tôi biết top 5 mặt hàng bán chạy nhất trong 7 ngày gần đây của vựa A1'])
            ->assertOk()->assertJsonPath('filters.limit', 5)->assertJsonPath('filters.stall_id', $this->stall->id)
            ->assertJsonPath('filters.metric', 'base_qty')->assertJsonCount(2, 'sections');
        $result = $this->postJson('/reports/ask', ['question' => 'Tôi muốn xem tuần này bán được bao nhiêu bó'])
            ->assertOk()->assertJsonCount(1, 'sections')->assertJsonPath('sections.0.quantity', 30);
        $this->postJson('/reports/ask', ['question' => 'Tính theo doanh thu', 'context' => $result->json('context')])
            ->assertOk()->assertJsonPath('filters.unit', 'bó')->assertJsonCount(1, 'sections.0.rows')
            ->assertJsonPath('sections.0.rows.0.revenue', 360000);
        $this->postJson('/reports/ask', ['question' => 'Tuần rồi khách mua sản phẩm nào nhiều nhất?'])
            ->assertOk()->assertJsonPath('filters.from', '2026-11-30')->assertJsonPath('filters.to', '2026-12-06');
        $period = $this->postJson('/reports/ask', ['question' => 'Mặt hàng nào bán chạy nhất?'])
            ->assertOk()->assertJsonPath('kind', 'chat')->assertJsonPath('needs_period', true)->assertJsonMissingPath('sections');
        $this->postJson('/reports/ask', ['question' => 'Hôm nay', 'context' => $period->json('context')])
            ->assertOk()->assertJsonPath('filters.group', 'product')->assertJsonPath('filters.from', '2026-12-08');
        Http::assertSent(fn ($request) => $request['messages'][1]['content'] === 'Mặt hàng nào bán chạy nhất?'
            && ($request['messages'][3]['content'] ?? null) === 'Hôm nay');
    }

    public function test_every_supported_summary_matches_the_same_report_and_asks_before_guessing_profit(): void
    {
        $this->sell();
        $this->signIn($this->admin);
        $totals = $this->get('/reports/stall-revenue?from=2026-12-08&to=2026-12-08')->assertOk()->inertiaProps('report.totals');
        foreach ([
            'Doanh thu' => 'revenue', 'Số đơn' => 'orders_count', 'Khách trả lúc mua' => 'sales_paid',
            'Tiền trả lại khách' => 'cash_refunded', 'Tiền đã thu' => 'collected', 'Thu nợ cũ' => 'debt_collected',
            'Chi phí' => 'expenses_total', 'Nợ phát sinh' => 'new_debt', 'Lợi nhuận vựa' => 'profit',
            'Lãi sau chi phí' => 'net_profit', 'Tiền thực tế' => 'net_collected',
            'Thu được bao nhiêu tiền mặt' => 'cash_collected', 'Thu chuyển khoản' => 'transfer_collected',
        ] as $phrase => $key) {
            $this->report('sales_summary', $key);
            $this->postJson('/reports/ask', ['question' => $phrase.' hôm nay'])
                ->assertOk()->assertJsonPath('filters.metric', $key)->assertJsonPath('summary.'.$key, $totals[$key]);
        }
        $this->report('sales_summary', 'profit');
        $this->report('product_sales', 'profit', 'this_week');
        $this->lots['Su su']->update(['bao_price' => null]);
        $this->postJson('/reports/ask', ['question' => 'Lợi nhuận vựa hôm nay'])
            ->assertOk()->assertJsonPath('summary.profit', null)->assertJsonCount(1, 'warnings');
        $this->postJson('/reports/ask', ['question' => 'Sản phẩm có lợi nhuận cao nhất tuần này'])
            ->assertOk()->assertJsonCount(2, 'sections.0.rows')->assertJsonCount(1, 'warnings');
    }

    public function test_gate_permissions_scoping_and_signed_context(): void
    {
        $this->report('sales_summary', 'revenue', 'this_week', ['stall' => 'A1']);
        $this->report('sales_summary', 'revenue', 'this_week', ['stall' => 'all']);
        $this->report('sales_summary', 'revenue', 'this_week', ['stall' => 'A1']);

        $this->sell();
        $this->postJson('/reports/ask', ['question' => 'Doanh thu hôm nay'])->assertUnauthorized();
        $this->signIn($this->makeWholesale('viewer', levels: ['reports_stall' => 0]))
            ->postJson('/reports/ask', ['question' => 'Doanh thu hôm nay'])->assertForbidden();
        $context = $this->signIn($this->admin)->postJson('/reports/ask', ['question' => 'Doanh thu vựa A1 tuần này'])
            ->assertOk()->json('context');
        $this->signIn($this->makeWholesale('viewer', [$this->stallB]));
        $this->postJson('/reports/ask', ['question' => 'Doanh thu tất cả vựa tuần này', 'stall_id' => $this->stall->id])
            ->assertOk()->assertJsonPath('summary.revenue', 0);
        $this->postJson('/reports/ask', ['question' => 'Doanh thu vựa A1 tuần này'])->assertUnprocessable();
        $this->postJson('/reports/ask', ['question' => 'Còn hôm qua?', 'context' => $context])->assertUnprocessable();
        $this->signIn($this->admin);
        $this->postJson('/reports/ask', ['question' => 'Còn hôm qua?', 'context' => substr_replace($context, 'AAAA', 12, 4)])->assertUnprocessable();
        $this->at('2026-12-08 14:14');
        $this->postJson('/reports/ask', ['question' => 'Còn hôm qua?', 'context' => $context])->assertUnprocessable();
        config(['market.report_assistant' => false]);
        $this->postJson('/reports/ask', ['question' => 'Doanh thu tuần này'])->assertNotFound();
    }

    public function test_connection_accepts_consistent_redundant_period_arguments_but_rejects_conflicts_before_saving(): void
    {
        $this->signIn($this->admin);
        $settings = ['base_url' => 'https://1.1.1.1/v1', 'model' => 'with-calendar', 'api_key' => 'test-only', 'save' => true];
        $sameDay = ['days' => 1, 'from' => '2026-12-08', 'to' => '2026-12-08', 'stall' => 'all', 'slot' => 'all'];
        $this->report('sales_summary', 'revenue', 'today', $sameDay);
        $this->postJson('/settings/ai', $settings)->assertOk()->assertJsonPath('configured', true)
            ->assertJsonPath('model', 'with-calendar');

        foreach ([['days' => 2], ['from' => '2026-12-07'], ['to' => '2026-12-07']] as $wrong) {
            $this->report('sales_summary', 'revenue', 'today', $wrong + $sameDay);
            $this->postJson('/settings/ai', ['model' => 'rejected'] + $settings)
                ->assertStatus(502)->assertJsonPath('message', fn (string $message) => str_contains($message, 'mâu thuẫn với kỳ báo cáo'))
                ->assertJsonMissingPath('errors.question');
        }
        $this->get('/settings')->assertInertia(fn (AssertableInertia $page) => $page->where('reportAi.model', 'with-calendar'));
    }

    public function test_reports_validate_explicit_dates_and_inclusive_length_for_relative_and_custom_periods(): void
    {
        $this->sell();
        $this->signIn($this->admin);
        foreach ([
            ['this_week', '2026-12-07', '2026-12-08', 2],
            ['last_week', '2026-11-30', '2026-12-06', 7],
            ['last_days', '2026-12-02', '2026-12-08', 7],
            ['range', '2026-12-05', '2026-12-08', 4],
            ['last_month', '2026-11-01', '2026-11-30', 30],
        ] as [$period,$from,$to,$days]) {
            $this->report('product_sales', 'base_qty', $period, compact('from', 'to', 'days'));
            $this->postJson('/reports/ask', ['question' => 'Mặt hàng bán chạy trong kỳ'])
                ->assertOk()->assertJsonPath('filters.from', $from)->assertJsonPath('filters.to', $to);
        }
        $this->report('product_sales', 'base_qty', 'this_week', ['from' => '2026-12-01', 'to' => '2026-12-08', 'days' => 8]);
        $this->postJson('/reports/ask', ['question' => 'Mặt hàng bán chạy trong tuần'])
            ->assertUnprocessable()->assertJsonValidationErrors('question')->assertJsonMissingPath('sections');
    }

    public function test_only_owner_can_configure_and_transport_uses_the_verified_endpoint_and_key(): void
    {
        config(['services.report_ai.key' => null]);
        $secret = 'test-private-'.str_repeat('x', 200);
        $input = ['base_url' => 'https://1.1.1.1/openai/v1/', 'model' => 'provider/custom-tool-model', 'api_key' => $secret, 'save' => false];
        $this->signIn($this->makeWholesale('viewer'))->postJson('/settings/ai', $input)->assertForbidden();
        $this->deleteJson('/settings/ai')->assertForbidden();
        $this->signIn($this->admin);
        $this->postJson('/reports/ask', ['question' => 'Số đơn hôm nay'])->assertStatus(503);
        Http::assertNothingSent();
        $this->report('sales_summary', 'revenue');
        $this->postJson('/settings/ai', $input)->assertOk()->assertJsonPath('configured', false)->assertDontSee($secret);
        Storage::disk('local')->assertMissing('crm/assistant.enc');
        $this->report('sales_summary', 'revenue');
        $input['save'] = true;
        $this->postJson('/settings/ai', $input)->assertOk()->assertJsonPath('configured', true)->assertDontSee($secret);
        $this->assertStringNotContainsString($secret, (string) Storage::disk('local')->get('crm/assistant.enc'));
        $this->get('/settings')->assertOk()->assertDontSee($secret)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('reportAi.base_url', 'https://1.1.1.1/openai/v1')
            ->where('reportAi.model', $input['model'])
            ->where('auth.features.report_ai_ready', true)
            ->missing('reportAi.key')->missing('reportAi.api_key'));
        $this->report('sales_summary', 'revenue');
        $this->postJson('/reports/ask', ['question' => 'Nay tiệm mình kiếm được nhiêu vậy?'])
            ->assertOk()->assertJsonPath('tool', 'sales_summary')->assertDontSee($secret);
        Http::assertSent(fn ($request) => $request->url() === 'https://1.1.1.1/openai/v1/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer '.$secret)
            && $request['model'] === $input['model'] && $request['tool_choice'] === 'required'
            && $request['messages'][1]['content'] === 'Nay tiệm mình kiếm được nhiêu vậy?'
            && in_array('product_sales', array_column(array_column($request['tools'], 'function'), 'name'), true));
        $input['api_key'] = null;
        $this->postJson('/settings/ai', ['base_url' => 'https://8.8.8.8/v1'] + $input)
            ->assertUnprocessable()->assertJsonValidationErrors('api_key');
        Http::assertSentCount(3);
        $this->responses->push(['error' => ['message' => $secret]], 401);
        $this->postJson('/settings/ai', ['model' => 'other'] + $input)->assertStatus(502)->assertDontSee($secret);
        $this->get('/settings')->assertInertia(fn (AssertableInertia $page) => $page->where('reportAi.model', $input['model']));
        $this->deleteJson('/settings/ai')->assertOk()->assertJsonPath('configured', false);
        $this->postJson('/reports/ask', ['question' => 'Số đơn hôm nay'])->assertStatus(503);
        Http::assertSentCount(4);
    }

    public function test_invalid_endpoints_and_untrusted_model_content_never_run_a_report(): void
    {
        $this->signIn($this->admin);
        foreach (['http://1.1.1.1/v1', 'https://127.0.0.1/v1', 'https://169.254.169.254/v1', 'https://10.0.0.1/v1',
            'https://user:secret@1.1.1.1', 'https://1.1.1.1/v1?api_key=SECRET', 'https://1.1.1.1/#fragment', 'https://2130706433/v1'] as $url) {
            $this->postJson('/settings/ai', ['save' => true, 'model' => 'tools', 'base_url' => $url, 'api_key' => 'test-key'])
                ->assertUnprocessable()->assertJsonValidationErrors('base_url');
        }
        Http::assertNothingSent();
        $call = ['type' => 'function', 'function' => ['name' => 'sales_summary', 'arguments' => '{"mode":"new","metric":"revenue","period":"today"}']];
        foreach ([[], [$call, $call]] as $calls) {
            $this->responses->push(['choices' => [['message' => ['content' => 'Bịa số 123.456đ', 'tool_calls' => $calls]]]]);
            $this->postJson('/reports/ask', ['question' => 'Hôm nay'])->assertStatus(502)
                ->assertDontSee('123.456')->assertJsonMissingPath('summary');
        }
        $this->responses->push(['choices' => [['message' => ['tool_calls' => [['type' => 'function', 'function' => ['name' => 'sales_summary', 'arguments' => 'not JSON']]]]]]]);
        $this->postJson('/reports/ask', ['question' => 'Hôm nay'])->assertUnprocessable();
        $this->responses->push('', 302, ['Location' => 'https://other.invalid']);
        $this->postJson('/reports/ask', ['question' => 'Hôm nay'])->assertStatus(502);
        Http::assertSentCount(4);
    }

    public function test_stock_and_outstanding_debt_are_separate_scoped_tools_and_no_results_go_to_provider(): void
    {
        $this->sell();
        $this->signIn($this->admin);
        $this->reply('current_stock', ['mode' => 'new', 'product' => 'Cà tím', 'stall' => 'A1']);
        $stock = $this->postJson('/reports/ask', ['question' => 'Còn được mấy ký trong kho?'])
            ->assertOk()->assertJsonPath('sections.0.rows.0.stock_qty', 40)
            ->assertJsonPath('sections.0.rows.0.unit', 'kg')->assertJsonPath('filters.group', 'stock');
        $this->assertStringContainsString('/stock?', $stock->json('source'));
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => $this->customer->name, 'stall' => 'A1']);
        $debt = $this->postJson('/reports/ask', ['question' => 'Bên khách đó còn thiếu mình bao nhiêu?'])
            ->assertOk()->assertJsonPath('summary.debt_balance', 18915000)
            ->assertJsonPath('source', '/customers/'.$this->customer->id);
        $this->reply('customer_debt', ['mode' => 'refine', 'order' => 'desc']);
        $this->postJson('/reports/ask', ['question' => 'Còn hiện tại?', 'context' => $debt->json('context')])->assertOk();
        Http::assertSent(function ($request) {
            $prompt = $request['messages'][0]['content'];
            $all = json_encode($request['messages'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

            // Câu hỏi trước được giữ làm lịch sử. Tên khách, số nợ và mã vựa của bảng vẫn ở lại CRM.
            $sent = $request->data()['messages'];

            return end($sent)['content'] === 'Còn hiện tại?'
                && $sent[1]['content'] === 'Bên khách đó còn thiếu mình bao nhiêu?'
                && ! str_contains($all, $this->customer->name) && ! str_contains($all, '18915000')
                && ! str_contains($prompt, 'A1') && ! str_contains($prompt, 'Bên khách đó');
        });
        $this->signIn($this->makeWholesale('viewer', [$this->stallB]));
        $this->reply('customer_debt', ['mode' => 'new']);
        $this->postJson('/reports/ask', ['question' => 'Ai đang nợ?'])->assertOk()->assertJsonPath('summary.debt_balance', 0);
        $this->reply('current_stock', ['mode' => 'new']);
        $this->postJson('/reports/ask', ['question' => 'Hàng tồn?'])->assertOk()->assertJsonPath('sections', []);
        $this->signIn($this->makeWholesale('viewer', levels: ['stock' => 0, 'customers' => 0]));
        $this->reply('customer_debt', ['mode' => 'new']);
        $this->postJson('/reports/ask', ['question' => 'Tra nợ bị giới hạn'])->assertUnprocessable();
        Http::assertSent(function ($request) {
            $tools = array_column(array_column($request['tools'], 'function'), 'name');

            return $request['messages'][1]['content'] === 'Tra nợ bị giới hạn' && ! in_array('customer_debt', $tools, true) && ! in_array('current_stock', $tools, true);
        });
    }
}
