<?php

namespace Tests\Feature\Crm;

use App\Enums\ShiftStatus;
use App\Models\MamConversation;
use App\Models\MamDocument;
use App\Models\MamSchedule;
use App\Models\Shift;
use App\Services\Crm\Analytics\DatasetRegistry;
use App\Services\Crm\Analytics\MamWorkbook;
use App\Services\Crm\Analytics\ReportPresentation;
use App\Services\Crm\AssistantHistory;
use App\Services\Crm\MamWatch;
use App\Services\Crm\StallReportService;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Support\MarketTime;
use App\Support\Push\WebPush;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

final class AssistantCopilotTest extends CrmWebTestCase
{
    private const ASK = '/reports/ask';

    private const HISTORY = '/reports/assistant/history';

    private const SAVE = ['X-Mam-History' => '1'];

    private const OPEN = ['mode' => 'new', 'dataset' => 'shifts', 'state' => 'open', 'metrics' => ['shift_count']];

    private const SAMPLE = [['Cà tím', 'Thùng 20 kg', 2, 'Đà Lạt', 350000, 320000, 290000], ['Su su', 'Bịch 10 kg', 4, 'Đà Lạt', 95000, 90000, 74000]];

    private ResponseSequence $responses;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'market.report_assistant' => true, 'market.mam_v2' => true, 'market.mam_v21' => true, 'market.mam_v4' => true,
            'market.mam_history' => true, 'market.mam_brief' => true, 'market.mam_stream' => false, 'market.mam_db_username' => null, 'market.wholesale_staff' => true,
            'services.report_ai.base_url' => 'https://1.1.1.1/v1', 'services.report_ai.key' => 'private-key', 'services.report_ai.model' => 'model',
        ]);
        Http::preventStrayRequests();
        $this->responses = Http::fakeSequence();
        $this->signIn($this->admin);
    }

    /** @param array<string,mixed> $args */
    private function reply(array $args, string $tool = 'query_analytics'): void
    {
        $this->responses->push(['choices' => [['message' => ['tool_calls' => [
            ['id' => 'one', 'type' => 'function', 'function' => ['name' => $tool, 'arguments' => json_encode((object) $args, JSON_THROW_ON_ERROR)]],
        ]]]]], 200, ['Content-Type' => 'application/json']);
    }

    private function extraShift(int $daysAgo = 2): Shift
    {
        $day = MarketTime::today()->subDays($daysAgo);

        return Shift::create(['stall_id' => $this->stallB->id, 'work_date' => $day->toDateString(), 'status' => ShiftStatus::Open, 'opened_at' => $day->utc()]);
    }

    public function test_follow_up_from_quick_lookup_preserves_filters_and_rechecks_latest_data(): void
    {
        $this->sell();
        $this->extraShift();
        $context = $this->postJson('/reports/assistant/lookup', ['resource' => 'shifts_open'])->assertOk()->assertJsonPath('count', 2)->json('context');
        $this->reply(['mode' => 'refine', 'dimensions' => ['stall'], 'filters' => [['field' => 'orders_count', 'op' => 'eq', 'value' => 0]]]);
        $next = $this->postJson(self::ASK, ['question' => 'Tách theo vựa, chỉ ca chưa có đơn', 'context' => $context])
            ->assertOk()->assertJsonPath('values.0.label', 'A2')->assertJsonPath('values.0.shift_count', 1)
            ->assertJsonCount(1, 'values')->assertJsonPath('message', 'Vựa A2 có 1 ca đang mở chưa có đơn.')->json('context');
        $this->extraShift(4);
        $this->reply(['mode' => 'refine', 'dimensions' => []]);
        $this->postJson(self::ASK, ['question' => 'Vậy tổng bao nhiêu?', 'context' => $next])->assertOk()->assertJsonPath('values.0.shift_count', 2);
        $this->assertStringNotContainsString('A2', Http::recorded()[1][0]->body());
    }

    public function test_sales_calendar_matches_crm_and_filters_before_ranking(): void
    {
        $this->sell();
        $this->extraShift(0);
        $service = app(StallReportService::class);
        $today = MarketTime::today();
        $reference = $service->summarize($service->shifts($this->admin, $today, $today), $today, $today);
        $this->reply(['mode' => 'new', 'dataset' => 'sales', 'metrics' => ['revenue', 'orders_count', 'collected'], 'dimensions' => ['stall', 'day'],
            'period' => 'today', 'having' => [['field' => 'revenue', 'op' => 'gt', 'value' => 0]], 'limit' => 1]);
        $this->postJson(self::ASK, ['question' => 'Doanh thu từng vựa và từng ngày'])->assertOk()
            ->assertJsonPath('values.0.revenue', $reference['totals']['revenue'])
            ->assertJsonPath('values.0.collected', $reference['totals']['collected'])
            ->assertJsonPath('values.0.orders_count', 1)->assertJsonPath('total_groups', 1);
    }

    public function test_counts_have_distinct_grain_and_brief_redacts_supplier_names(): void
    {
        $this->receivedReceipt($this->stall, self::SAMPLE, ['Cà tím' => 1, 'Su su' => 1]);
        $this->sendReceipt($this->stallB, self::SAMPLE);
        $this->reply(['mode' => 'new', 'dataset' => 'receipts', 'metrics' => ['receipt_count', 'short_count'], 'dimensions' => ['supplier', 'stall']]);
        $this->reply(['text' => '{A.name} có {A.receipt_count} phiếu.'], 'write_brief');
        $result = $this->postJson(self::ASK, ['question' => 'Đếm phiếu theo từng nhà vườn ở từng vựa'], ['X-Mam-Brief' => '1'])
            ->assertOk()->assertJsonCount(2, 'rows')->assertJsonPath('brief.source', 'ai')->json('values');
        $this->assertSame(2, array_sum(array_column($result, 'receipt_count')));
        $this->assertSame(1, array_sum(array_column($result, 'short_count')));
        $body = Http::recorded()[1][0]->data()['messages'][1]['content'];
        $this->assertStringNotContainsString('Đà Lạt', $body);
        $this->assertStringNotContainsString('A1', $body);
        $this->assertStringNotContainsString('supplier_id', $body);
    }

    public function test_grouped_stock_never_sums_unrelated_units(): void
    {
        $this->makeProduct('Hành lá', 'bó', ['Bó' => ['bó', 1]]);
        $this->makeLot($this->stall, 'Hành lá', 'Bó', 500, 12000, '2026-12-06 20:50', 9500);
        $this->reply(['mode' => 'new', 'dataset' => 'stock', 'metrics' => ['stock_qty']]);
        $response = $this->postJson(self::ASK, ['question' => 'Còn bao nhiêu hàng?'])->assertOk();
        $values = $response->json('values');
        $this->assertSame(count(array_unique(array_column($values, 'unit'))), count($values));
        $this->assertCount(2, $values);
        $context = $response->json('context');
        $this->reply(['mode' => 'refine', 'dimensions' => ['product'], 'limit' => 1]);
        $choose = $this->postJson(self::ASK, ['question' => 'Chọn mặt hàng tồn nhiều nhất', 'context' => $context])
            ->assertOk()->assertJsonPath('kind', 'chat')->assertSee('kg')->json('context');
        $this->reply(['mode' => 'refine', 'unit' => 'KG']);
        $this->postJson(self::ASK, ['question' => 'Chỉ tính kg nhé', 'context' => $choose])->assertOk()
            ->assertJsonPath('message', 'Bắp cải hiện còn 142 kg.')->assertJsonPath('values.0.label', 'Bắp cải')->assertJsonPath('values.0.stock_qty', 142)->assertJsonCount(1, 'values');
        $this->reply(['mode' => 'refine', 'unit' => 'bo', 'filters' => [['field' => 'stock_qty', 'op' => 'gte', 'value' => 2.5]]]);
        $this->postJson(self::ASK, ['question' => 'Lấy tồn từ 2,5 bó', 'context' => $context])->assertOk()
            ->assertJsonPath('values.0.stock_qty', 500)->assertSee('2,5')->assertJsonCount(1, 'values');
    }

    public function test_row_scope_and_invalid_or_unsupported_queries_are_rejected(): void
    {
        $this->extraShift();
        $user = $this->makeWholesale('viewer', [$this->stall], ['customers' => 0]);
        $this->signIn($user);
        $this->assertArrayNotHasKey('customers', DatasetRegistry::available($user));
        $this->reply(self::OPEN);
        $this->postJson(self::ASK, ['question' => 'Tất cả ca mở'])->assertOk()->assertJsonPath('values.0.shift_count', 1);
        foreach ([
            self::OPEN + ['stall' => 'A2'], self::OPEN + ['sql' => 'select *'], self::OPEN + ['dimensions' => ['supplier']],
            self::OPEN + ['limit' => 500], self::OPEN + ['filters' => [['field' => 'orders_count', 'op' => 'raw', 'value' => 2]]],
            ['mode' => 'new', 'dataset' => 'customers', 'metrics' => ['debt_balance']],
            ['mode' => 'new', 'dataset' => 'stock', 'metrics' => ['stock_qty'], 'period' => 'today'],
            ['mode' => 'new', 'dataset' => 'shifts', 'metrics' => ['due_amount'], 'state' => 'open'],
        ] as $args) {
            $this->reply($args);
            $this->postJson(self::ASK, ['question' => 'Lọc'])->assertUnprocessable();
        }
    }

    public function test_scoped_context_with_same_name_uses_the_selected_record_without_sending_identifiers(): void
    {
        $other = $this->makeCustomer($this->stallB, $this->customer->name, null, 120000);
        $this->reply(['target' => 'page'], 'current_record');
        $context = $this->postJson(self::ASK, ['question' => 'Khách này nợ bao nhiêu?', 'page' => ['dataset' => 'customers', 'id' => $other->id]])
            ->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.2', '/customers/'.$other->id)->assertSee('120.000')->json('context');
        $this->reply(['target' => 'previous'], 'current_record');
        $this->postJson(self::ASK, ['question' => 'Kiểm tra lại khách đó', 'context' => $context])->assertOk()->assertSee('120.000');
        foreach (Http::recorded() as [$request]) {
            $payload = $request->data()['messages'][0]['content'];
            $this->assertStringNotContainsString('Út Mười', $payload);
            $this->assertStringNotContainsString('120.000', $payload);
            $this->assertStringNotContainsString('"id":'.$other->id, $payload);
        }
        $this->signIn($this->makeWholesale('viewer', [$this->stall]));
        $this->postJson(self::ASK, ['question' => 'Khách này', 'page' => ['dataset' => 'customers', 'id' => $other->id]])->assertNotFound();
        Http::assertSentCount(2);
    }

    public function test_current_receipt_and_shift_links_and_list_scope(): void
    {
        $receipt = $this->sendReceipt($this->stall, self::SAMPLE);
        $other = $this->sendReceipt($this->stallB, self::SAMPLE);
        $shift = $this->extraShift();
        foreach (['receipts' => $receipt->id, 'shifts' => $shift->id] as $dataset => $id) {
            $this->reply([], 'current_record');
            $answer = $this->postJson(self::ASK, ['question' => 'Xem chi tiết này', 'page' => compact('dataset', 'id')])->assertOk();
            if ($dataset === 'receipts') {
                $answer->assertJsonCount(1, 'rows')->assertDontSee($other->code)->assertJsonPath('rows.0.2', '/receipts/'.$id);
            } else {
                $answer->assertJsonPath('source', '/shifts/'.$id);
            }
        }
        $this->reply(self::OPEN + ['use_page' => true]);
        $this->postJson(self::ASK, ['question' => 'Đếm ca theo bộ lọc', 'page' => ['dataset' => 'shifts', 'stall_id' => $this->stallB->id, 'state' => 'open']])
            ->assertOk()->assertJsonPath('values.0.shift_count', 1);
        $this->reply(self::OPEN + ['use_page' => true]);
        $this->postJson(self::ASK, ['question' => 'Đếm ca', 'page' => ['dataset' => 'shifts', 'unsupported' => true]])->assertUnprocessable();
        $this->postJson(self::ASK, ['question' => 'Đếm ca', 'page' => ['dataset' => 'shifts', 'user_id' => 1]])->assertUnprocessable();
    }

    public function test_page_range_and_explicit_conditions_cannot_silently_disagree(): void
    {
        $today = MarketTime::today()->toDateString();
        $this->sell();
        $args = ['mode' => 'new', 'dataset' => 'sales', 'metrics' => ['orders_count'], 'use_page' => true];
        $page = ['dataset' => 'sales', 'from' => $today, 'to' => $today, 'stall_id' => $this->stall->id];
        $this->reply($args + ['period' => 'today']);
        $this->postJson(self::ASK, ['question' => 'Đơn theo kỳ trên màn hình', 'page' => $page])->assertOk()->assertJsonPath('values.0.orders_count', 1);
        foreach ([['period' => 'yesterday'], ['stall' => 'A2'], ['all_dates' => true]] as $conflict) {
            $this->reply($args + $conflict);
            $this->postJson(self::ASK, ['question' => 'Theo bộ lọc đang xem', 'page' => $page])->assertUnprocessable();
        }
        $this->reply(self::OPEN + ['stall' => 'A2']);
        $this->postJson(self::ASK, ['question' => 'Ca mở ở A2'])->assertOk()->assertJsonPath('message', 'Không có ca nào đang mở.');
    }

    public function test_history_is_encrypted_and_reopens_with_fresh_scoped_context_and_current_numbers(): void
    {
        $q = 'Có bao nhiêu ca đang mở?';
        $this->reply(self::OPEN);
        $id = $this->postJson(self::ASK, ['question' => $q], self::SAVE)->assertOk()->assertJsonPath('values.0.shift_count', 1)->json('thread');
        $this->assertNotEmpty($id);
        $raw = DB::table('mam_conversations')->value('payload');
        $this->assertStringNotContainsString($q, $raw);
        $this->assertStringNotContainsString('shift_count', $raw);
        $payload = MamConversation::query()->whereKey($id)->firstOrFail()->payload;
        $this->assertSame(['question', 'message', 'at'], array_keys($payload['turns'][0]));
        $this->assertStringNotContainsString('private-key', json_encode($payload, JSON_THROW_ON_ERROR));
        $this->getJson(self::HISTORY)->assertOk()->assertJsonPath('rows.0.title', $q)->assertJsonPath('rows.0.count', 1);
        $this->travel(45)->minutes();
        $restored = $this->getJson(self::HISTORY.'/'.$id)->assertOk()->assertJsonMissingPath('filters')->assertJsonPath('turns.0.question', $q)->json('context');
        $this->extraShift();
        $this->reply(['mode' => 'refine']);
        $this->postJson(self::ASK, ['question' => 'Còn bây giờ?', 'thread' => $id, 'context' => $restored], self::SAVE)
            ->assertOk()->assertJsonPath('values.0.shift_count', 2)->assertJsonPath('thread', $id);
        $this->getJson(self::HISTORY)->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.count', 2);
        $this->travel(AssistantHistory::DAYS + 1)->days();
        $this->getJson(self::HISTORY)->assertOk()->assertJsonCount(0, 'rows');
        $this->getJson(self::HISTORY.'/'.$id)->assertNotFound();
    }

    public function test_history_is_bound_to_actor_current_permissions_and_provider(): void
    {
        $staff = $this->makeWholesale('viewer', [$this->stall]);
        $this->signIn($staff);
        $this->reply(self::OPEN);
        $id = $this->postJson(self::ASK, ['question' => 'Ca mở'], self::SAVE)->assertOk()->json('thread');
        $this->signIn($this->admin);
        $this->getJson(self::HISTORY)->assertOk()->assertJsonCount(0, 'rows');
        $this->getJson(self::HISTORY.'/'.$id)->assertNotFound();
        $this->postJson(self::ASK, ['thread' => $id, 'question' => 'Ca bán'], self::SAVE)->assertNotFound();
        $this->signIn($staff);
        config(['services.report_ai.model' => 'another']);
        $this->getJson(self::HISTORY.'/'.$id)->assertNotFound();
        config(['services.report_ai.model' => 'model']);
        $this->getJson(self::HISTORY.'/'.$id)->assertOk();
        $staff->forceFill(['crm_permissions' => ['shifts' => 0] + $staff->crm_permissions])->save();
        $this->signIn($staff->refresh());
        $this->getJson(self::HISTORY.'/'.$id)->assertNotFound();
        Http::assertSentCount(1);
    }

    public function test_private_chat_and_write_drafts_are_never_added_to_history_or_executed(): void
    {
        $this->reply(self::OPEN);
        $this->postJson(self::ASK, ['question' => 'Ca mở'])->assertOk()->assertJsonMissingPath('thread');
        $this->reply(['name' => 'Rau thử', 'base_unit' => 'kg'], 'product_create');
        $this->postJson(self::ASK, ['question' => 'Tạo rau thử'], self::SAVE)->assertOk()->assertJsonMissingPath('thread')->assertJsonMissingPath('token');
        $this->reply(['operation' => 'lot_price', 'query' => 'Su su', 'fields' => ['default_sale_price' => 99000]], 'crm_operation');
        $this->postJson(self::ASK, ['question' => 'Sửa giá su su 99k'], self::SAVE)->assertOk()
            ->assertJsonPath('kind', 'operation')->assertJsonMissingPath('thread')->assertJsonMissingPath('token');
        $this->assertDatabaseMissing('products', ['name' => 'Rau thử']);
        $this->assertSame(95000, $this->lots['Su su']->refresh()->default_sale_price);
        $this->assertDatabaseCount('mam_conversations', 0);
    }

    public function test_copyable_draft_is_not_persisted_by_a_later_exchange(): void
    {
        $this->reply(['topic' => 'crm_draft', 'message' => 'Thư nhắc bí mật'], 'crm_reply');
        $context = $this->postJson(self::ASK, ['question' => 'Soạn lời nhắc'], self::SAVE)->assertOk()
            ->assertJsonMissingPath('thread')->assertJsonPath('copyable', true)->json('context');
        $this->reply(['topic' => 'greeting', 'message' => 'Mình là Mầm đây.'], 'crm_reply');
        $this->postJson(self::ASK, ['question' => 'Chào', 'context' => $context], self::SAVE)->assertOk();
        $payload = MamConversation::query()->sole()->payload;
        $this->assertCount(1, $payload['turns']);
        $this->assertCount(2, $payload['messages']);
        $this->assertStringNotContainsString('Thư nhắc bí mật', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public function test_skill_guides_are_bounded_scoped_and_cannot_grant_new_tools(): void
    {
        $this->reply(['skills' => ['shifts', 'finance']], 'load_skills');
        $this->reply(self::OPEN);
        $this->postJson(self::ASK, ['question' => 'Kiểm tra các ca bán'])->assertOk()->assertJsonPath('values.0.shift_count', 1);
        $sent = Http::recorded();
        $this->assertStringNotContainsString('# Ca bán', $sent[0][0]->data()['messages'][0]['content']);
        $next = $sent[1][0]->data();
        $this->assertStringContainsString('# Ca bán', $next['messages'][0]['content']);
        $this->assertStringContainsString('# Tài chính', $next['messages'][0]['content']);
        $names = array_column(array_column($next['tools'], 'function'), 'name');
        $this->assertContains('query_analytics', $names);
        foreach (['load_skills', 'product_create', 'confirm', 'announcement_send'] as $forbidden) {
            $this->assertNotContains($forbidden, $names);
        }
        $this->signIn($this->makeWholesale('viewer', [$this->stall], ['shifts' => 0]));
        foreach ([['shifts'], ['../../anything'], ['sales', 'management', 'finance', 'inventory']] as $skills) {
            $this->reply(compact('skills'), 'load_skills');
            $this->postJson(self::ASK, ['question' => 'Xem hướng dẫn'])->assertUnprocessable();
        }
        Http::assertSentCount(5);
    }

    public function test_batch_includes_semantic_reads_and_feature_can_be_disabled_independently(): void
    {
        config(['market.mam_usage' => true]);
        $this->reply(['steps' => [['tool' => 'query_analytics'] + self::OPEN,
            ['tool' => 'query_analytics', 'mode' => 'new', 'dataset' => 'customers', 'metrics' => ['debt_balance']]]], 'crm_read_plan');
        $this->postJson(self::ASK, ['question' => 'Ca mở và tổng dư nợ'])->assertOk()->assertJsonPath('kind', 'batch')
            ->assertJsonPath('results.0.values.0.shift_count', 1)->assertJsonPath('results.1.values.0.debt_balance', 18400000);
        $this->assertDatabaseHas('mam_usage', ['steps' => 'crm_read_plan → query_analytics → query_analytics']);
        config(['market.mam_v4' => false]);
        $this->reply(['resource' => 'shifts_open'], 'crm_lookup');
        $this->postJson(self::ASK, ['question' => 'Ca mở'], self::SAVE)->assertOk()->assertJsonPath('count', 1)->assertJsonMissingPath('thread');
        $this->getJson(self::HISTORY)->assertNotFound();
        $this->assertNotContains('query_analytics', array_column(array_column(Http::recorded()[1][0]->data()['tools'], 'function'), 'name'));
    }

    public function test_presentation_contains_only_returned_values_and_download_is_bound_to_user_permissions_and_time(): void
    {
        $this->extraShift();
        $this->reply(self::OPEN + ['dimensions' => ['stall'], 'limit' => 1]);
        $response = $this->postJson(self::ASK, ['question' => 'Vẽ biểu đồ top 1 ca theo vựa'], self::SAVE)
            ->assertOk()->assertJsonCount(1, 'presentation.rows')->assertJsonPath('presentation.total', 2)
            ->assertJsonPath('presentation.rows.0.values.0', 1)->assertJsonPath('presentation.columns.0.key', 'shift_count');
        $ticket = $response->json('presentation.ticket');
        $route = '/reports/assistant/excel';
        $this->assertStringNotContainsString($ticket, json_encode(MamConversation::query()->sole()->payload, JSON_THROW_ON_ERROR));
        $result = $this->postJson($route, compact('ticket'))->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $file = $result->getContent();
        $this->assertIsString($file);
        $this->assertStringStartsWith('PK', $file);
        $this->postJson($route, ['ticket' => $ticket.'oops'])->assertUnprocessable();
        $this->signIn($this->makeWholesale('viewer', [$this->stall]));
        $this->postJson($route, compact('ticket'))->assertForbidden();
        $this->signIn($this->admin);
        $this->travel(11)->minutes();
        $this->postJson($route, compact('ticket'))->assertStatus(410);
        Http::assertSentCount(1);
    }

    public function test_sales_and_comparison_produce_typed_columns_without_interpreting_labels_as_formulas(): void
    {
        $this->sell();
        $this->reply(['mode' => 'new', 'period' => 'this_week', 'metric' => 'revenue'], 'sales_by_day');
        $this->postJson(self::ASK, ['question' => 'Vẽ doanh thu tuần này theo ngày'])->assertOk()
            ->assertJsonPath('presentation.calendar', true)->assertJsonPath('presentation.columns.0.format', 'money');
        $this->reply(['mode' => 'new', 'period' => 'today', 'group' => 'stall', 'metrics' => ['revenue'], 'compare' => 'previous_period'], 'crm_analyze');
        $this->postJson(self::ASK, ['question' => 'So sánh doanh thu vựa'])->assertOk()->assertJsonPath('presentation.columns.0.key', 'revenue');
        $sheet = ReportPresentation::sheet([
            'kind' => 'lookup', 'resource' => 'query_analytics', 'title' => 'Kho', 'total_groups' => 1,
            'metrics' => ['stock_qty'], 'values' => [['label' => '=1+2 & <X>', 'unit' => 'kg', 'stock_qty' => 2.75]]]);
        $this->assertNotNull($sheet);
        $xlsx = MamWorkbook::make($sheet);
        $this->assertStringContainsString('=1+2 &amp; &lt;X&gt;', $xlsx);
        $this->assertStringContainsString('<v>2.75</v>', $xlsx);
        $this->assertStringNotContainsString('<f>', $xlsx);
    }

    /** @param array<string,mixed> $values */
    private function preparePolicy(array $values, string $tool = 'mam_document'): string
    {
        return $this->postJson('/reports/assistant/review', ['tool' => $tool, 'values' => $values, 'nonce' => (string) Str::uuid()])->assertOk()->json('token');
    }

    /** @return TestResponse<Response> */
    private function approve(string $token): TestResponse
    {
        return $this->postJson('/reports/assistant/confirm', ['token' => $token, 'confirmed' => true]);
    }

    public function test_document_approval_revision_scope_and_removal_refresh_retrieval(): void
    {
        $values = ['title' => 'Quy trình Đăng Long', 'body' => "## Kiểm hàng\nĐăng Long phải dán tem bạc trước khi giao.", 'audience' => 'owner'];
        $token = $this->preparePolicy($values);
        $this->assertDatabaseCount('mam_documents', 0);
        $staff = $this->makeWholesale('viewer', [$this->stall]);
        $this->signIn($staff);
        $this->approve($token)->assertUnprocessable();
        $this->signIn($this->admin);
        $this->approve($token)->assertOk();
        $this->approve($token)->assertUnprocessable();
        $record = MamDocument::query()->sole();
        $this->assertStringNotContainsString('Long', DB::table('mam_documents')->value('payload'));
        $this->signIn($staff);
        $this->getJson('/reports/assistant/library')->assertOk()->assertDontSee('Long');
        $this->reply(['query' => 'dang long tem bac'], 'crm_guide');
        $this->postJson(self::ASK, ['question' => 'Hướng dẫn đóng hàng Đăng Long'])->assertOk()->assertJsonCount(0, 'references');
        $this->signIn($this->admin);
        $this->reply(['query' => 'dang long tem bac'], 'crm_guide');
        $this->postJson(self::ASK, ['question' => 'Dán tem ở Đăng Long thế nào?'], self::SAVE)
            ->assertOk()->assertJsonPath('references.0.internal', true)->assertJsonPath('generated', false)
            ->assertJsonPath('message', 'Đăng Long phải dán tem bạc trước khi giao.')->assertJsonMissingPath('thread');
        foreach (Http::recorded() as [$call]) {
            $this->assertStringNotContainsString('dán tem bạc', $call->body());
        }
        Http::assertSentCount(2);
        $values += ['id' => $record->id, 'version' => 1];
        $values['audience'] = 'reports_stall';
        $first = $this->preparePolicy($values);
        $stale = $this->preparePolicy($values);
        $this->approve($first)->assertOk();
        $this->approve($stale)->assertUnprocessable();
        $this->signIn($staff);
        $this->getJson('/reports/assistant/library')->assertOk()->assertJsonPath('documents.0.version', 2);
        $this->postJson('/reports/assistant/review', ['tool' => 'mam_document', 'nonce' => (string) Str::uuid(), 'values' => $values])->assertForbidden();
        $this->signIn($this->admin);
        $delete = $this->preparePolicy(['id' => $record->id, 'version' => 2, 'remove' => true]);
        $this->assertDatabaseCount('mam_documents', 1);
        $this->approve($delete)->assertOk();
        $this->assertDatabaseCount('mam_documents', 0);
        $this->getJson('/reports/assistant/library')->assertOk()->assertDontSee('Long');
    }

    public function test_guide_answers_are_cited_read_only_and_fall_back_to_the_original_passage(): void
    {
        $this->reply(['query' => 'chốt ca thay vựa'], 'crm_guide');
        $this->reply(['reference' => 1, 'text' => 'Chọn đúng ca, kiểm kê từng lô rồi kiểm tra lại trước khi chốt.'], 'cite_guide');
        $answer = $this->postJson(self::ASK, ['question' => 'Hướng dẫn chốt ca thay vựa'], self::SAVE)->assertOk()
            ->assertJsonPath('references.0.title', 'Quản lý ca bán')->assertJsonPath('references.0.version', 1)
            ->assertJsonPath('generated', true)->assertJsonMissingPath('thread');
        $this->assertStringContainsString('Chốt thay', $answer->json('references.0.excerpt'));
        $this->assertSame(['cite_guide'], array_column(array_column(Http::recorded()[1][0]->data()['tools'], 'function'), 'name'));
        $this->reply(['query' => 'chốt ca thay vựa'], 'crm_guide');
        $this->reply(['reference' => 1, 'text' => 'Phải nộp 100 đồng mới cho chốt ca.'], 'cite_guide');
        $this->postJson(self::ASK, ['question' => 'Chốt ca thay'])->assertOk()->assertJsonPath('generated', false)
            ->assertJsonPath('message', $answer->json('references.0.excerpt'));
        $this->reply(['query' => 'Kiểm kê và chốt ca thay vựa; khi nào xác nhận tiền bàn giao ca'], 'crm_guide');
        $both = $this->postJson(self::ASK, ['question' => 'Chốt ca và khi nào xác nhận?'])->assertOk()->json('message');
        $this->assertStringContainsString('Chốt thay', $both);
        $this->assertStringContainsString('nhận đủ tiền', $both);
        $this->reply(['query' => 'chốt ca thay vựa'], 'crm_guide');
        $this->responses->pushStatus(503);
        $this->postJson(self::ASK, ['question' => 'Chốt ca thay'])->assertOk()->assertJsonPath('generated', false)
            ->assertJsonPath('message', $answer->json('references.0.excerpt'));
        $this->signIn($this->makeWholesale('viewer', [$this->stall], ['shifts' => 0]));
        $this->reply(['query' => 'kiểm kê chốt ca thay vựa'], 'crm_guide');
        $this->postJson(self::ASK, ['question' => 'Hướng dẫn chốt ca thay'])->assertOk()->assertJsonCount(0, 'references');
    }

    private const PANEL = '/reports/assistant/schedules';

    private const DAILY = ['mode' => 'digest', 'time' => '07:00', 'weekday' => 1, 'frequency' => 'daily', 'enabled' => true,
        'sections' => ['sales', 'debts', 'shifts', 'receipts', 'expenses'], 'drop' => 20, 'expense' => 10, 'debt' => 5000000];

    public function test_schedule_needs_exact_approval_and_notifies_only_owner_once_with_current_data(): void
    {
        $this->at('2026-12-08 13:42');
        $this->reply(['intent' => 'draft', 'time' => '07:00', 'stall' => 'A1', 'sections' => ['sales', 'debts']], 'crm_schedule');
        $this->postJson(self::ASK, ['question' => 'Mỗi sáng báo tôi doanh thu và công nợ A1'], self::SAVE)
            ->assertOk()->assertJsonPath('kind', 'schedule')->assertJsonPath('draft.stall_id', $this->stall->id)->assertJsonMissingPath('thread');
        $values = self::DAILY + ['stall_id' => $this->stall->id];
        $token = $this->postJson('/reports/assistant/review', ['tool' => 'mam_schedule', 'values' => $values, 'nonce' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('sample.as_of', '13:42 08/12/2026')->json('token');
        $this->assertDatabaseCount('mam_schedules', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->approve($token)->assertOk();
        $this->approve($token)->assertUnprocessable();
        $this->assertDatabaseCount('mam_schedules', 1);
        $this->sell();
        $this->assertSame(0, Artisan::call('mam:deliver'));
        $this->assertDatabaseCount('notifications', 0);
        $this->at('2026-12-09 06:59');
        $this->getJson(self::PANEL)->assertOk()->assertJsonPath('running', false);
        $this->assertSame(0, Artisan::call('mam:deliver'));
        $this->at('2026-12-09 07:00');
        $this->assertSame(0, Artisan::call('mam:deliver', ['--dry-run' => true]));
        $this->getJson(self::PANEL)->assertOk()->assertJsonPath('running', true);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame(0, Artisan::call('mam:deliver'));
        $this->getJson(self::PANEL)->assertOk()->assertJsonPath('running', true);
        $this->at('2026-12-09 08:00');
        $this->getJson(self::PANEL)->assertOk()->assertJsonPath('running', false);
        $this->assertSame(0, Artisan::call('mam:deliver'));
        $notification = $this->admin->notifications()->sole();
        $this->assertSame('mam.digest', $notification->data['kind']);
        $this->assertStringNotContainsString('1.515.000', $notification->data['body']);
        $this->assertDatabaseCount('notifications', 1);
        $data = $this->getJson(self::PANEL)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.latest.notified', true)->json('items.0');
        $this->assertStringContainsString('1.515.000', $data['latest']['lines'][0]);
        $this->assertStringContainsString('A1', $data['latest']['title']);
        $this->assertSame('/?mam_schedule='.$data['id'], WebPush::target('mam.digest', $notification->data['data']));
        $this->assertStringNotContainsString('1.515.000', DB::table('mam_schedules')->value('latest'));
        $disable = $this->preparePolicy(['id' => $data['id'], 'version' => 1, 'enabled' => false] + $values, 'mam_schedule');
        $stale = $this->preparePolicy(['id' => $data['id'], 'version' => 1, 'remove' => true], 'mam_schedule');
        $this->approve($disable)->assertOk();
        $this->approve($stale)->assertUnprocessable();
        $this->at('2026-12-10 08:05');
        $this->assertSame(0, Artisan::call('mam:deliver'));
        $this->assertDatabaseCount('notifications', 1);
        $delete = $this->preparePolicy(['id' => $data['id'], 'version' => 2, 'remove' => true], 'mam_schedule');
        $this->approve($delete)->assertOk();
        $this->assertDatabaseCount('mam_schedules', 0);
        Http::assertSentCount(1);
    }

    public function test_revenue_alert_needs_closed_periods_and_expenses_include_the_exact_threshold(): void
    {
        $this->sell();
        $this->at('2026-12-09 09:00');
        $this->closeShift($this->stall);
        app(SaleService::class)->create($this->stall, $this->staff, [
            'cash_given' => 360000, 'customer_id' => $this->customer->id,
            'lines' => [['lot_id' => $this->lots['Bắp cải']->id, 'quantity' => 30, 'unit_price' => 12000]],
        ]);
        $this->at('2026-12-10 09:00');
        $values = ['mode' => 'alerts', 'sections' => ['sales', 'expenses'], 'stall_id' => $this->stall->id] + self::DAILY;
        $preview = fn () => $this->postJson('/reports/assistant/review', ['tool' => 'mam_schedule', 'values' => $values, 'nonce' => (string) Str::uuid()])->assertOk();
        $preview()->assertJsonCount(0, 'sample.alerts');
        $this->closeShift($this->stall, [['kind' => 'loading', 'amount' => 36000]]);
        $preview()->assertJsonPath('sample.alerts.0', 'Doanh thu giảm 76,2% so với ngày liền trước.')
            ->assertJsonPath('sample.alerts.1', 'Chi phí bằng 10,0% doanh thu.');
        $this->assertDatabaseCount('mam_schedules', 0);
        Http::assertNothingSent();
    }

    public function test_an_inactive_stall_does_not_send_a_report_and_its_schedule_can_still_be_paused(): void
    {
        $values = self::DAILY + ['stall_id' => $this->stall->id];
        $this->approve($this->preparePolicy($values, 'mam_schedule'))->assertOk();
        $this->stall->forceFill(['is_active' => false])->save();
        $this->at('2026-12-09 07:00');
        $this->assertSame(0, Artisan::call('mam:deliver'));
        $this->assertDatabaseCount('notifications', 0);
        $item = $this->getJson(self::PANEL)->assertOk()->assertJsonPath('items.0.available', false)->json('items.0');
        $this->approve($this->preparePolicy(['id' => $item['id'], 'version' => 1, 'enabled' => false] + $values, 'mam_schedule'))->assertOk();
        $this->assertDatabaseHas('mam_schedules', ['id' => $item['id'], 'enabled' => false]);
    }

    public function test_weekly_alerts_are_scoped_quiet_when_empty_and_stop_after_revocation(): void
    {
        $this->at('2026-12-08 13:42');
        $values = ['frequency' => 'weekly', 'weekday' => 3, 'mode' => 'alerts', 'sections' => ['debts'], 'stall_id' => $this->stallB->id] + self::DAILY;
        $this->approve($this->preparePolicy($values, 'mam_schedule'))->assertOk();
        $this->postJson('/reports/assistant/review', ['tool' => 'mam_schedule', 'values' => $values, 'nonce' => (string) Str::uuid()])->assertUnprocessable();
        $this->at('2026-12-09 08:00');
        $this->assertSame(0, Artisan::call('mam:deliver'));
        $this->getJson(self::PANEL)->assertOk()->assertJsonPath('items.0.latest.notified', false)->assertJsonCount(0, 'items.0.latest.alerts')
            ->assertJsonPath('items.0.latest.source', route('crm.customers.index', ['stall_id' => $this->stallB->id, 'owing' => 1, 'include_inactive' => 1], false));
        $this->assertDatabaseCount('notifications', 0);
        $this->makeCustomer($this->stallB, 'Khách kiểm thử', null, 6000000);
        $this->at('2026-12-10 09:30');
        $this->assertSame(0, Artisan::call('mam:deliver'));
        $this->assertDatabaseCount('notifications', 0);
        $this->at('2026-12-16 09:30');
        $this->assertSame(0, Artisan::call('mam:deliver'));
        $this->getJson(self::PANEL)->assertOk()->assertJsonPath('items.0.latest.notified', true)->assertJsonPath('items.0.latest.alerts.0', '1 khách nợ từ 5.000.000 đ.');
        $this->assertDatabaseCount('notifications', 1);
        $staff = $this->makeWholesale('viewer', [$this->stallB]);
        $this->signIn($staff);
        $this->getJson(self::PANEL)->assertForbidden();
        $this->postJson('/reports/assistant/review', ['tool' => 'mam_schedule', 'values' => $values, 'nonce' => (string) Str::uuid()])->assertForbidden();
        $this->admin->forceFill(['is_active' => false])->save();
        $this->at('2026-12-23 09:00');
        $this->assertSame(0, Artisan::call('mam:deliver'));
        $this->assertDatabaseCount('notifications', 1);
        Http::assertNothingSent();
    }

    public function test_dashboard_collects_only_usage_and_distinguishes_missing_tokens_from_free_requests(): void
    {
        config(['market.mam_input_rate' => 20000, 'market.mam_output_rate' => 80000]);
        $this->responses->push(['usage' => ['prompt_tokens' => 150, 'completion_tokens' => 25, 'total_tokens' => 175],
            'choices' => [['message' => ['tool_calls' => [['id' => 'test', 'type' => 'function', 'function' => ['name' => 'query_analytics', 'arguments' => json_encode(self::OPEN)]]]]]]]);
        $this->postJson(self::ASK, ['question' => 'Tin nhắn riêng về ca'])->assertOk();
        $this->getJson(self::PANEL)->assertOk()->assertJsonPath('usage.questions', 1)->assertJsonPath('usage.calls', 1)
            ->assertJsonPath('usage.tokens', 175)->assertJsonPath('usage.estimate', 5)->assertJsonPath('usage.tools.0.tool', 'query_analytics');
        $this->assertStringNotContainsString('Tin nhắn riêng', json_encode(DB::table('mam_usage')->get(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $this->reply(self::OPEN);
        $this->postJson(self::ASK, ['question' => 'Ca mở'])->assertOk();
        $this->getJson(self::PANEL)->assertOk()->assertJsonPath('usage.estimate', null)->assertJsonPath('usage.metered', 1);
        config(['market.mam_usage' => false, 'market.mam_schedules' => false]);
        $this->getJson(self::PANEL)->assertForbidden();
        $this->reply(self::OPEN);
        $this->postJson(self::ASK, ['question' => 'Ca mở'])->assertOk();
        $this->assertDatabaseCount('mam_usage', 2);
    }

    public function test_staff_net_sales_and_forecast_require_closed_history(): void
    {
        $sale = $this->sell();
        $line = $sale->lines()->firstOrFail();
        app(ReturnService::class)->create($this->stall, $this->staff, $sale->id, [['sale_line_id' => $line->id, 'quantity' => 1]]);
        $this->reply(['topic' => 'staff', 'period' => 'today', 'stall' => 'A1'], 'crm_outlook');
        $this->postJson(self::ASK, ['question' => 'Nhân viên nào bán tốt hôm nay?'])->assertOk()
            ->assertJsonPath('values.0.orders', 1)->assertJsonPath('values.0.revenue', 1515000 - $line->unit_price)
            ->assertJsonPath('values.0.returns', $line->unit_price)->assertJsonStructure(['presentation' => ['ticket']]);
        $this->reply(['topic' => 'revenue', 'window' => 'tomorrow'], 'crm_outlook');
        $this->postJson(self::ASK, ['question' => 'Dự báo ngày mai'])->assertOk()->assertJsonCount(0, 'values')->assertJsonMissingPath('presentation');
        $this->at('2026-12-09 10:00');
        $this->closeShift($this->stall);
        foreach (range(1, 6) as $i) {
            $date = MarketTime::today()->subDays($i + 1);
            Shift::create(['stall_id' => $this->stall->id, 'work_date' => $date->toDateString(), 'status' => ShiftStatus::Closed, 'opened_at' => $date->utc(), 'closed_at' => $date->addHour()->utc()]);
        }
        $this->reply(['topic' => 'revenue', 'window' => 'next_week'], 'crm_outlook');
        $this->postJson(self::ASK, ['question' => 'Dự báo tuần tới'])->assertOk()->assertJsonCount(7, 'values')->assertJsonPath('values.0.estimate', (int) round((1515000 - $line->unit_price) / 7));
        $this->reply(['topic' => 'stock', 'horizon' => 7, 'product' => 'Su su'], 'crm_outlook');
        $this->postJson(self::ASK, ['question' => 'Dự báo tồn su su'])->assertOk()->assertJsonCount(1, 'values')->assertJsonPath('values.0.stock', 70)->assertJsonPath('values.0.left', 20);
    }

    public function test_shared_schedules_are_explicit_rechecked_and_never_leak_the_owners_dashboard(): void
    {
        $staff = $this->makeWholesale('viewer', [$this->stall], levels: ['reports_stall' => 1]);
        $outside = $this->makeWholesale('viewer', [$this->stallB], levels: ['reports_stall' => 1]);
        $values = ['sections' => ['sales'], 'stall_id' => $this->stall->id, 'history' => true, 'recipients' => [$outside->id]] + self::DAILY;
        $this->postJson('/reports/assistant/review', ['tool' => 'mam_schedule', 'nonce' => (string) Str::uuid(), 'values' => $values])->assertUnprocessable();
        $values['recipients'] = [$staff->id];
        $this->approve($this->preparePolicy($values, 'mam_schedule'))->assertOk();
        $this->assertDatabaseCount('notifications', 0);
        $this->at('2026-12-09 07:02');
        Artisan::call('mam:deliver');
        $id = MamSchedule::sole()->id;
        $this->assertSame(1, $staff->notifications()->count());
        $this->assertSame(0, $outside->notifications()->count());
        $path = self::PANEL.'?shared='.$id;
        $this->signIn($outside);
        $this->getJson($path)->assertForbidden();
        $this->signIn($staff);
        $this->getJson($path)->assertOk()->assertJsonPath('shared', true)->assertJsonMissingPath('items.0.options.recipients')->assertJsonMissingPath('items.0.latest.delivered')->assertJsonPath('usage', null);
        $this->getJson(self::PANEL)->assertForbidden();
        $staff->scopedStalls()->sync([$this->stallB->id]);
        $this->getJson($path)->assertForbidden();
        $this->at('2026-12-10 07:05');
        Artisan::call('mam:deliver');
        $this->assertSame(1, $staff->notifications()->count());
    }

    public function test_history_alert_needs_four_periods_and_ignores_normal_variation(): void
    {
        $this->assertNull(MamWatch::unusual(300, [100, 102, 103]));
        $this->assertNull(MamWatch::unusual(123, [100, 102, 98, 100]));
        $this->assertSame(100.0, MamWatch::unusual(60, [100, 102, 98, 100, 1000]));
    }

    public function test_guide_uses_model_paraphrases_to_find_approved_private_memory_only_for_its_owner(): void
    {
        $note = ['key' => 'note', 'name' => 'Khay bạc', 'value' => 'Gom thùng đựng hàng về ô S-671.', 'revision' => 0, 'remove' => false];
        $this->approve($this->preparePolicy($note, 'business_memory'))->assertOk();
        $args = ['query' => 'bao bì cất ở đâu', 'related' => ['gom thùng đựng hàng']];
        $this->reply($args, 'crm_guide');
        $this->postJson(self::ASK, ['question' => 'Cất bao bì ở đâu?'], self::SAVE)->assertOk()
            ->assertJsonPath('references.0.title', 'Ghi nhớ · Khay bạc')->assertJsonPath('message', $note['value'])->assertJsonMissingPath('thread');
        $this->assertStringNotContainsString('671', Http::recorded()[0][0]->body());
        $this->signIn($this->makeWholesale('viewer', [$this->stall]));
        $this->reply($args, 'crm_guide');
        $this->postJson(self::ASK, ['question' => 'Cất bao bì ở đâu?'])->assertOk()->assertDontSee('671');
        Http::assertSentCount(2);
    }

    public function test_owner_control_keeps_anonymous_feedback_and_can_invalidate_a_pending_review(): void
    {
        $panel = '/reports/assistant/control';
        $this->reply(self::OPEN);
        $ticket = $this->postJson(self::ASK, ['question' => 'Tên riêng không lưu trong nhật ký'])->assertOk()->json('rating_ticket');
        $rate = '/reports/assistant/rate';
        $rating = ['token' => $ticket, 'rating' => 'wrong_tool'];
        $this->postJson($rate, $rating)->assertOk();
        $this->postJson($rate, $rating)->assertUnprocessable();
        $token = $this->preparePolicy(self::DAILY, 'mam_schedule');
        $decision = $this->getJson($panel)->assertOk()->assertJsonPath('recent.0.rating', 'wrong_tool')->assertJsonPath('decisions.0.state', 'pending')
            ->assertDontSee('Tên riêng')->assertDontSee($token)->json('decisions.0');
        $payload = ['id' => $decision['id'], 'signature' => $decision['signature']];
        $this->postJson('/reports/assistant/reject', $payload)->assertUnprocessable();
        $this->postJson('/reports/assistant/reject', $payload + ['confirmed' => true])->assertOk();
        $this->approve($token)->assertUnprocessable();
        $this->assertDatabaseCount('mam_schedules', 0);
        $next = $this->preparePolicy(self::DAILY, 'mam_schedule');
        $this->approve($next)->assertOk();
        $this->getJson($panel)->assertOk()->assertJsonPath('decisions.0.state', 'approved')->assertJsonPath('decisions.1.state', 'cancelled');
        $this->signIn($this->makeWholesale('viewer', [$this->stall]));
        $this->getJson($panel)->assertForbidden();
        $this->postJson($rate, $rating)->assertUnprocessable();
    }

    public function test_daily_series_agrees_with_the_sales_report_for_returns_zero_sales_and_missing_days(): void
    {
        $sale = $this->sell();
        $line = $sale->lines()->firstOrFail();
        app(ReturnService::class)->create($this->stall, $this->staff, $sale->id, [['sale_line_id' => $line->id, 'quantity' => 1]]);
        $this->extraShift();
        $this->extraShift(0);
        $today = MarketTime::today();
        $reports = app(StallReportService::class);
        $shifts = $reports->shifts($this->admin, $today->subDays(2), $today);
        $expected = $reports->summarize($shifts)['by_day'];
        DB::enableQueryLog();
        DB::flushQueryLog();
        $days = $reports->dailySales($shifts);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame(2, $count);
        $this->assertCount(2, $days);
        $this->assertSame(0, $days[0]['revenue']);
        $this->assertSame(1515000 - $line->unit_price, $days[1]['revenue']);
        foreach (['date', 'orders_count', 'revenue'] as $field) {
            $this->assertSame(array_column($expected, $field), array_column($days, $field));
        }
    }

    public function test_evaluation_is_offline_by_default_and_does_not_dispatch_proposed_operations(): void
    {
        $this->assertSame(0, Artisan::call('mam:evaluate'));
        $this->assertStringContainsString('140 câu', Artisan::output());
        Http::assertNothingSent();
        $before = DB::getDefaultConnection();
        $products = DB::table('products')->count();
        $this->reply(['name' => 'Hàng mẫu', 'base_unit' => 'kg'], 'product_create');
        $this->assertSame(0, Artisan::call('mam:evaluate', ['--live' => true, '--ids' => '51']));
        $this->assertStringContainsString('"passed":1', Artisan::output());
        $this->assertSame($before, DB::getDefaultConnection());
        $this->assertSame($products, DB::table('products')->count());
        $this->reply(['mode' => 'new', 'period' => 'yesterday', 'metric' => 'revenue'], 'sales_summary');
        $this->assertSame(1, Artisan::call('mam:evaluate', ['--live' => true, '--ids' => '11']));
        $this->assertStringContainsString('"missing":["period"]', Artisan::output());
        $this->assertSame(2, Artisan::call('mam:evaluate', ['--live' => true, '--ids' => '141']));
        Http::assertSentCount(2);
    }
}
