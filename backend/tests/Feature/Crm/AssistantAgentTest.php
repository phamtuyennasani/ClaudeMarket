<?php

namespace Tests\Feature\Crm;

use App\Services\Crm\AssistantReadSession;
use App\Services\Crm\ReportAiSettings;
use App\Services\ReturnService;
use App\Services\SaleService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AssistantAgentTest extends CrmWebTestCase
{
    private ResponseSequence $responses;

    private const SALES = ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today'];

    private const PRODUCT = ['mode' => 'new', 'period' => 'today', 'group' => 'product', 'metrics' => ['base_qty', 'stock_qty', 'days_left']];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'market.report_assistant' => true, 'market.mam_v2' => true, 'market.wholesale_staff' => true,
            'market.mam_db_username' => null, 'services.report_ai.base_url' => 'https://1.1.1.1/v1',
            'services.report_ai.model' => 'test-tools', 'services.report_ai.key' => 'sample-key',
        ]);
        Http::preventStrayRequests();
        $this->responses = Http::fakeSequence();
        $this->signIn($this->admin);
    }

    /** @param array{string,array<string,mixed>} ...$steps */
    private function reply(array ...$steps): void
    {
        $this->responses->push(['choices' => [['message' => [
            'content' => 'Đã lưu phiếu ảo',
            'tool_calls' => array_map(static fn ($step) => ['type' => 'function', 'function' => [
                'name' => $step[0], 'arguments' => json_encode($step[1], JSON_THROW_ON_ERROR),
            ]], $steps),
        ]]]]);
    }

    public function test_multiple_calls_and_dependent_stock_query_in_one_round_trip(): void
    {
        $this->sell();
        $this->reply(
            ['sales_summary', self::SALES],
            ['product_sales', ['metric' => 'base_qty', 'stall' => 'A1', 'limit' => 1] + self::SALES],
            ['current_stock', ['mode' => 'refine', 'previous_position' => 1]],
            ['crm_lookup', ['resource' => 'tasks']],
        );
        $this->postJson('/reports/ask', ['question' => 'Doanh thu hôm nay, hàng đầu bảng, tồn của nó và các việc cần làm'])
            ->assertOk()->assertJsonPath('kind', 'batch')->assertJsonCount(4, 'results')
            ->assertJsonPath('results.0.summary.revenue', 1515000)
            ->assertJsonPath('results.1.sections.0.rows.0.label', 'Su su')
            ->assertJsonPath('results.2.sections.0.rows.0.label', 'Su su')
            ->assertJsonPath('results.2.sections.0.rows.0.stock_qty', 70)
            ->assertJsonPath('results.3.resource', 'tasks')
            ->assertJsonMissingPath('results.0.context')->assertDontSee('Đã lưu phiếu ảo');
        Http::assertSentCount(1);
    }

    public function test_plan_joins_debt_and_sales_and_filters_before_limiting(): void
    {
        $this->sell();
        $this->reply(['crm_read_plan', ['steps' => [
            ['tool' => 'sales_summary'] + self::SALES,
            ['tool' => 'crm_analyze', 'mode' => 'new', 'group' => 'customer', 'metrics' => ['revenue', 'new_debt', 'debt_balance'],
                'period' => 'today', 'limit' => 1, 'conditions' => [['field' => 'debt_balance', 'op' => 'gt', 'value' => 1000000]]],
        ]]]);
        $this->postJson('/reports/ask', ['question' => 'Xem doanh thu và top khách còn nợ hơn một triệu'])
            ->assertOk()->assertJsonPath('results.0.summary.revenue', 1515000)
            ->assertJsonPath('results.1.rows.0.values.revenue', 1515000)
            ->assertJsonPath('results.1.rows.0.values.new_debt', 515000)
            ->assertJsonPath('results.1.rows.0.values.debt_balance', 18915000);
        Http::assertSentCount(1);
    }

    public function test_two_periods_stock_thresholds_and_live_restock_draft_without_sending_results_or_saving(): void
    {
        app(SaleService::class)->create($this->stall, $this->staff, [
            'cash_given' => 190000,
            'lines' => [['lot_id' => $this->lots['Su su']->id, 'quantity' => 2, 'unit_price' => 95000]],
        ]);
        $this->at('2026-12-09 13:42');
        $this->closeShift($this->stall);
        $this->sell();
        $this->reply(['crm_analyze', self::PRODUCT + [
            'stall' => 'A1', 'compare' => 'previous_period',
            'conditions' => [['field' => 'growth_pct', 'op' => 'gt', 'value' => 30], ['field' => 'days_left', 'op' => 'lt', 'value' => 2]],
        ]]);
        $this->reply(['restock_draft', ['target_days' => 5]]);
        $analysis = $this->postJson('/reports/ask', ['question' => 'Tìm hàng tăng trên 30% và còn dưới hai ngày'])
            ->assertOk()->assertJsonPath('kind', 'analysis')->assertJsonPath('can_restock', true)
            ->assertJsonPath('compare_from', '2026-12-08')->assertJsonPath('total', 1)
            ->assertJsonPath('rows.0.label', 'Su su')->assertJsonMissingPath('rows.0.product_id')
            ->assertJsonPath('rows.0.values.previous', 20)->assertJsonPath('rows.0.values.base_qty', 50)
            ->assertJsonPath('rows.0.values.growth_pct', 150)->assertJsonPath('rows.0.values.change', 30)
            ->assertJsonPath('rows.0.values.stock_qty', 50)->assertJsonPath('rows.0.values.days_left', 1);
        $this->makeLot($this->stall, 'Su su', 'Ký', 6, 12000, '2026-12-09 13:43', 9500);
        $this->postJson('/reports/ask', ['question' => 'Soạn phiếu nhập đủ 5 ngày', 'context' => $analysis->json('context')])
            ->assertOk()->assertJsonPath('kind', 'draft')->assertJsonPath('tool', 'receipt_create')
            ->assertJsonPath('fields.stall', 'A1')->assertJsonCount(1, 'fields.lines')
            ->assertJsonPath('fields.lines.0.product', 'Su su')->assertJsonPath('fields.lines.0.quantity', 194)
            ->assertJsonPath('fields.lines.0.packaging', 'Ký')->assertJsonMissingPath('token')->assertJsonMissingPath('fields.supplier');
        $this->postJson('/reports/assistant/confirm', ['token' => $analysis->json('context'), 'confirmed' => true])->assertUnprocessable();
        $this->assertDatabaseCount('receipts', 0);
        Http::assertSentCount(2);
        Http::assertSent(function ($request) {
            $messages = json_encode($request['messages'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

            // Lượt sau giữ câu hỏi trước và một ghi chú loại kết quả, không giữ dòng nào của bảng.
            $sent = $request->data()['messages'];

            return end($sent)['content'] === 'Soạn phiếu nhập đủ 5 ngày'
                && $sent[1]['content'] === 'Tìm hàng tăng trên 30% và còn dưới hai ngày'
                && str_starts_with($sent[2]['content'], '[Mầm đã hiển thị một bảng phân tích')
                && ! str_contains($messages, 'Su su') && ! str_contains($messages, 'product_ids')
                && ! str_contains($messages, 'A1') && ! str_contains($messages, '1515000');
        });
    }

    public function test_returns_missing_baseline_ties_and_follow_up_use_filtered_business_data(): void
    {
        $sale = $this->sell();
        app(ReturnService::class)->create($this->stall, $this->staff, $sale->id, [[
            'sale_line_id' => $sale->lines()->where('lot_id', $this->lots['Cà tím']->id)->firstOrFail()->id,
            'quantity' => 1,
        ]]);
        $this->reply(['crm_analyze', self::PRODUCT + ['compare' => 'previous_period', 'stall' => 'A1', 'sort' => 'days_left', 'order' => 'asc']]);
        $answer = $this->postJson('/reports/ask', ['question' => 'So sánh lượng bán và số ngày đủ hàng'])
            ->assertOk()->assertJsonPath('rows.0.label', 'Su su')->assertJsonPath('rows.0.values.days_left', 1.4)
            ->assertJsonPath('rows.0.values.growth_pct', null)->assertJsonPath('rows.0.values.previous', 0)
            ->assertJsonPath('rows.1.label', 'Cà tím')->assertJsonPath('rows.1.values.base_qty', 20)
            ->assertJsonPath('rows.1.values.stock_qty', 60)->assertJsonPath('rows.1.values.days_left', 3);
        $this->reply(['crm_analyze', ['mode' => 'refine', 'conditions' => [['field' => 'days_left', 'op' => 'gt', 'value' => 1.4]], 'limit' => 1]]);
        $this->postJson('/reports/ask', ['question' => 'Chỉ một hàng còn trên 1,4 ngày', 'context' => $answer->json('context')])
            ->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('total', 2)
            ->assertJsonPath('scope', 'Vựa A1')->assertJsonPath('rows.0.label', 'Cà tím');
    }

    public function test_all_sources_filter_by_scope_and_recheck_signed_filters_after_permission_changes(): void
    {
        $this->sell();
        $this->signIn($this->makeWholesale('viewer', [$this->stallB]));
        $this->reply(['crm_analyze', self::PRODUCT], ['crm_analyze', ['mode' => 'new', 'group' => 'customer', 'metrics' => ['debt_balance', 'revenue'], 'period' => 'today']]);
        $this->postJson('/reports/ask', ['question' => 'Đối chiếu kho và khách nợ'])
            ->assertOk()->assertJsonCount(0, 'results.0.rows')->assertJsonCount(0, 'results.1.rows');
        $this->reply(['crm_analyze', self::PRODUCT + ['stall' => 'A1']]);
        $this->postJson('/reports/ask', ['question' => 'Vựa kia'])->assertUnprocessable();
        $viewer = $this->makeWholesale('viewer', [$this->stall]);
        $this->signIn($viewer);
        $this->reply(['crm_analyze', self::PRODUCT]);
        $result = $this->postJson('/reports/ask', ['question' => 'Kho và bán hôm nay'])->assertOk();
        $viewer->forceFill(['crm_permissions' => ['reports_stall' => 1, 'stock' => 0]])->save();
        $this->reply(['crm_analyze', ['mode' => 'refine', 'limit' => 1]]);
        $this->postJson('/reports/ask', ['question' => 'Top 1', 'context' => $result->json('context')])->assertForbidden();
    }

    public function test_no_write_or_arbitrary_sql_or_bad_step_can_join_a_read_plan(): void
    {
        $base = ['sales_summary', self::SALES];
        $this->reply($base, ['product_create', ['name' => 'Cải xanh']]);
        $this->reply($base, $base, $base, $base, $base);
        $this->reply(['crm_analyze', self::PRODUCT + ['sql' => 'select * from users']]);
        $this->reply(['crm_read_plan', ['steps' => [
            ['tool' => 'sales_summary'] + self::SALES, ['tool' => 'current_stock', 'mode' => 'new', 'period' => 'today'],
        ]]]);
        $this->reply(['crm_analyze', self::PRODUCT + ['conditions' => [['field' => 'growth_pct', 'op' => 'gt', 'value' => 30]]]]);
        $this->reply(['crm_analyze', self::PRODUCT + ['target_days' => 0]]);
        foreach ([502, 502, 422, 422, 422, 422] as $code) {
            $this->postJson('/reports/ask', ['question' => 'Kiểm tra tham số'])->assertStatus($code)->assertJsonMissingPath('results')->assertJsonMissingPath('token');
        }
        $this->assertDatabaseCount('products', 3);
    }

    public function test_reader_rejects_accidental_writes_and_restores_normal_connection_even_after_failure(): void
    {
        try {
            AssistantReadSession::readOnly(fn () => DB::table('products')->where('id', 0)->update(['name' => 'blocked']));
            $this->fail('Kết nối phân tích phải từ chối UPDATE.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('readonly', $exception->getMessage());
        }
        $this->makeProduct('Mướp', 'kg', ['Ký' => ['kg', 1]]);
        $this->assertDatabaseCount('products', 4);
    }

    public function test_employee_can_preview_but_only_owner_can_confirm_their_own_review(): void
    {
        $this->signIn($this->makeWholesale('warehouse', [$this->stall], ['reports_stall' => 1, 'receipts' => 2]));
        $values = ['stall_id' => $this->stall->id, 'receipt_date' => '2026-12-08', 'lines' => [[
            'product_id' => $this->products['Cà tím']->id, 'supplier_id' => $this->suppliers['Đà Lạt']->id,
            'packaging_id' => $this->packagings['Cà tím|Thùng 20 kg']->id, 'expected_qty' => 2,
        ]]];
        $request = ['tool' => 'receipt_create', 'nonce' => (string) Str::uuid(), 'values' => $values];
        $employee = $this->postJson('/reports/assistant/review', $request)->assertOk()->json('token');
        $path = '/reports/assistant/confirm';
        $this->postJson($path, ['token' => $employee, 'confirmed' => true])->assertForbidden();
        $this->signIn($this->admin);
        $this->postJson($path, ['token' => $employee, 'confirmed' => true])->assertUnprocessable();
        $owner = $this->postJson('/reports/assistant/review', $request)->assertOk()->json('token');
        $this->postJson($path, ['token' => $owner, 'confirmed' => false])->assertUnprocessable();
        $this->assertDatabaseCount('receipts', 0);
        $this->postJson($path, ['token' => $owner, 'confirmed' => true])->assertOk();
        $this->postJson($path, ['token' => $owner, 'confirmed' => true])->assertUnprocessable()->assertJsonValidationErrors('draft');
        $this->assertDatabaseCount('receipts', 1);
        Http::assertNothingSent();
    }

    public function test_migration_diagnostic_is_offline_by_default_and_fails_closed_on_lost_key(): void
    {
        $this->assertSame(0, Artisan::call('mam:check'));
        Http::assertNothingSent();
        $this->reply(['crm_analyze', ['mode' => 'new', 'group' => 'stall', 'metrics' => ['revenue'], 'period' => 'this_week', 'compare' => 'last_week']]);
        $this->assertSame(0, Artisan::call('mam:check', ['--test-ai' => true]));
        Storage::disk('local')->put('crm/assistant.enc', 'damaged');
        $this->assertSame(1, Artisan::call('mam:check'));
        Http::assertSentCount(1);
    }

    public function test_disable_v2_keeps_previous_single_tool_flow(): void
    {
        config(['market.mam_v2' => false]);
        $this->reply(['sales_summary', self::SALES]);
        $this->postJson('/reports/ask', ['question' => 'Doanh thu'])->assertOk()->assertJsonPath('kind', 'report');
        Http::assertSent(fn ($request) => ! str_contains(json_encode($request['tools'], JSON_THROW_ON_ERROR), 'crm_analyze'));
    }

    public function test_group_ranking_keeps_each_unit_and_refuses_to_combine_stalls_in_a_single_receipt(): void
    {
        $this->sell();
        $this->makeProduct('Cải xanh', 'bó', ['Bó' => ['bó', 1]]);
        $lot = $this->makeLot($this->stall, 'Cải xanh', 'Bó', 10, 2000, '2026-12-08 06:00', 1000);
        app(SaleService::class)->create($this->stall, $this->staff, [
            'cash_given' => 6000, 'lines' => [['lot_id' => $lot->id, 'quantity' => 3, 'unit_price' => 2000]],
        ]);
        $this->reply(['crm_analyze', self::PRODUCT + ['limit' => 1]]);
        $this->reply(['restock_draft', ['target_days' => 5]]);
        $report = $this->postJson('/reports/ask', ['question' => 'Top mặt hàng theo lượng bán hôm nay'])
            ->assertOk()->assertJsonCount(2, 'rows')->assertJsonPath('can_restock', false);
        $this->assertEqualsCanonicalizing(['bó', 'kg'], array_column($report->json('rows'), 'unit'));
        $this->postJson('/reports/ask', ['question' => 'Soạn phiếu', 'context' => $report->json('context')])
            ->assertUnprocessable()->assertJsonValidationErrors('question')->assertJsonMissingPath('fields');
        $this->assertDatabaseCount('receipts', 0);
    }

    public function test_failed_separate_connection_does_not_fall_back_or_disclose_configuration(): void
    {
        config(['market.mam_db_username' => 'separate-reader', 'market.mam_db_password' => 'fake-private-test']);
        $this->reply(['sales_summary', self::SALES]);
        $this->postJson('/reports/ask', ['question' => 'Doanh thu hôm nay'])
            ->assertStatus(503)->assertJsonMissingPath('summary')->assertDontSee('fake-private-test')->assertDontSee('separate-reader');
        $this->assertSame(1, Artisan::call('mam:check'));
    }

    public function test_restore_validates_the_backup_and_never_replaces_another_configuration(): void
    {
        $disk = Storage::disk('local');
        $file = 'crm/assistant.enc';
        $settings = app(ReportAiSettings::class);
        $backup = ['base_url' => 'https://1.1.1.1/v1', 'model' => 'portable', 'key' => 'private-test-key'];
        $settings->save($backup);
        $disk->move($file, 'backup.enc');
        $disk->put('damaged.enc', 'not-a-backup');
        $this->assertSame(1, Artisan::call('mam:restore', ['file' => $disk->path('damaged.enc')]));
        $disk->assertMissing($file);
        $args = ['file' => $disk->path('backup.enc')];
        $this->assertSame(0, Artisan::call('mam:restore', $args));
        $this->assertStringNotContainsString($backup['key'], Artisan::output());
        $this->assertSame($backup, $settings->current());
        $this->assertSame(0, Artisan::call('mam:restore', $args));
        $settings->save(['model' => 'newer'] + $backup);
        $this->assertSame(1, Artisan::call('mam:restore', $args));
        $this->assertSame('newer', $settings->current()['model']);
        Http::assertNothingSent();
    }

    public function test_follow_up_can_use_a_regular_top_report_as_input_for_analysis_or_draft(): void
    {
        $this->sell();
        $this->reply(['product_sales', ['mode' => 'new', 'period' => 'today', 'metric' => 'base_qty', 'stall' => 'A1', 'limit' => 1]]);
        $this->reply(['crm_analyze', ['mode' => 'refine', 'target_days' => 5]]);
        $this->reply(['restock_draft', ['target_days' => 5]]);
        $context = $this->postJson('/reports/ask', ['question' => 'Top 1 tại A1 hôm nay'])->assertOk()->json('context');
        $this->postJson('/reports/ask', ['question' => 'Nhập thêm bao nhiêu để đủ bán 5 ngày?', 'context' => $context])
            ->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.values.reorder_qty', 180)
            ->assertJsonPath('rows.0.values.stock_qty', 70)->assertJsonPath('scope', 'Vựa A1');
        $this->postJson('/reports/ask', ['question' => 'Lập phiếu 5 ngày', 'context' => $context])
            ->assertOk()->assertJsonPath('fields.lines.0.quantity', 180)->assertJsonCount(1, 'fields.lines');
        $this->assertDatabaseCount('receipts', 0);
    }

    public function test_comparison_uses_correct_dates_per_group_and_links_to_report(): void
    {
        $this->sell();
        foreach (['day', 'stall', 'slot', 'summary'] as $group) {
            $this->reply(['crm_analyze', [
                'mode' => 'new', 'period' => 'this_week', 'group' => $group, 'metrics' => ['revenue', 'new_debt', 'orders_count'],
                'compare' => 'previous_period', 'conditions' => [['field' => 'revenue', 'op' => 'gt', 'value' => 0]],
            ]]);
            $result = $this->postJson('/reports/ask', ['question' => 'So sánh hai kỳ'])->assertOk()
                ->assertJsonPath('from', '2026-12-07')->assertJsonPath('compare_from', '2026-12-05')->assertJsonPath('compare_to', '2026-12-06')
                ->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.values.revenue', 1515000)
                ->assertJsonPath('rows.0.values.new_debt', 515000)->assertJsonPath('rows.0.values.orders_count', 1);
            $this->assertSame($result->json('rows.0.values.revenue'), $this->get($result->json('source'))->assertOk()->inertiaProps('report.totals.revenue'));
        }
    }
}
