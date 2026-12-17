<?php

namespace Tests\Feature\Crm;

use App\Models\Product;
use App\Services\Crm\CrmAccess;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\Http;

/** Tìm tên gần đúng, giữ câu hỏi cũ sau bảng số, và gọi lại AI một lần khi lời gọi công cụ sai. */
class MamSmarterTest extends CrmWebTestCase
{
    private ResponseSequence $responses;

    private const TODAY = ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today'];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'market.report_assistant' => true, 'market.wholesale_staff' => true, 'market.mam_retry' => true,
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
            'tool_calls' => [['type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode($args, JSON_THROW_ON_ERROR)]]],
        ]]]]);
    }

    /** @param array<string,mixed> $args */
    private function ask(string $tool, array $args, string $question = 'Câu hỏi mẫu', ?string $context = null)
    {
        $this->reply($tool, $args);

        return $this->postJson('/reports/ask', compact('question', 'context'));
    }

    public function test_debt_lookup_finds_a_customer_by_title_partial_name_or_typo(): void
    {
        $ba = $this->makeCustomer($this->stall, 'Ba', null, 500000);

        // Người dùng gõ “Cô Ba”, CRM lưu “Ba”.
        $found = $this->ask('customer_debt', ['mode' => 'new', 'customer' => 'Cô Ba'])->assertOk()
            ->assertJsonPath('summary.debt_balance', 500000)->assertJsonPath('sections.0.rows.0.label', 'Ba · A1')
            ->assertJsonPath('source', '/customers/'.$ba->id);
        $this->assertStringContainsString('tên gần nhất là Ba · A1', implode(' ', $found->json('warnings')));

        // Chỉ gõ một phần tên, hoặc gõ thừa một ký tự.
        foreach (['Út Mười', 'chị Út Mười', 'quan com ut muoii'] as $typed) {
            $this->ask('customer_debt', ['mode' => 'new', 'customer' => $typed])->assertOk()
                ->assertJsonPath('summary.debt_balance', 18400000)->assertJsonPath('source', '/customers/'.$this->customer->id);
        }

        // Tên khớp nguyên văn thì không kèm lời báo đoán tên.
        $exact = $this->ask('customer_debt', ['mode' => 'new', 'customer' => 'Quán cơm Út Mười'])->assertOk();
        $this->assertStringNotContainsString('tên', implode(' ', $exact->json('warnings')));

        $this->ask('customer_debt', ['mode' => 'new', 'customer' => 'Ông Tèo'])->assertUnprocessable()
            ->assertJsonPath('errors.question.0', 'Mình chưa thấy khách nào có tên gần với “ong teo” trong phạm vi bạn được xem. Bạn kiểm tra lại tên hoặc mã vựa nhé.');
    }

    public function test_a_stall_is_understood_with_any_place_word_in_front(): void
    {
        $this->sell();
        foreach (['Kho A1', 'vựa a1', 'quầy hàng A1', 'A1'] as $said) {
            $this->ask('current_stock', ['mode' => 'new', 'stall' => $said])->assertOk()->assertJsonPath('filters.stall_id', $this->stall->id);
        }
        $this->ask('current_stock', ['mode' => 'new', 'stall' => 'Kho A9'])->assertUnprocessable()
            ->assertJsonPath('errors.question.0', 'Mình chưa tìm được đúng vựa trong phạm vi bạn được xem. Bạn kiểm tra giúp mình mã vựa nhé.');
    }

    public function test_an_unsaved_low_stock_rule_falls_back_to_the_default_instead_of_asking(): void
    {
        config(['market.mam_v2' => true]);
        $this->sell();
        $this->ask('crm_analyze', ['mode' => 'new', 'period' => 'today', 'group' => 'product', 'metrics' => ['base_qty'], 'use_rules' => ['low_stock_days']])
            ->assertOk()->assertJsonPath('kind', 'analysis')->assertJsonPath('conditions.0.field', 'days_left')->assertJsonPath('conditions.0.value', 2)
            ->assertJsonPath('applied.0', 'Chưa lưu quy tắc hàng sắp hết, tạm lấy mốc còn dưới 2 ngày bán');
        // AI đòi cả quy tắc số ngày nhập đủ chưa lưu: vẫn ra bảng hàng sắp hết, chỉ bỏ cột lượng cần nhập và nói rõ.
        $table = $this->ask('crm_analyze', ['mode' => 'new', 'period' => 'last_days', 'days' => 7, 'stall' => 'Sạp A1', 'group' => 'product',
            'metrics' => ['days_left', 'stock_qty', 'reorder_qty'], 'sort' => 'reorder_qty', 'use_rules' => ['low_stock_days', 'restock_days']])
            ->assertOk()->assertJsonPath('kind', 'analysis')->assertJsonPath('conditions.0.value', 2)->assertJsonPath('target_days', null)->json();
        $this->assertNotContains('reorder_qty', array_column($table['columns'], 'key'));
        $this->assertContains('Chưa lưu số ngày nhập đủ nên chưa tính lượng cần nhập, bạn cho số ngày để mình tính', $table['applied']);
        // Người dùng đã nêu số ngày thì vẫn tính lượng cần nhập như cũ.
        $this->ask('crm_analyze', ['mode' => 'new', 'period' => 'today', 'stall' => 'A1', 'group' => 'product', 'metrics' => ['days_left'], 'target_days' => 5, 'use_rules' => ['restock_days']])
            ->assertOk()->assertJsonPath('target_days', 5);
        // Mức nợ cao không có mốc chung nên vẫn hỏi lại con số.
        $this->ask('crm_analyze', ['mode' => 'new', 'period' => 'today', 'group' => 'customer', 'metrics' => ['revenue'], 'use_rules' => ['debt_limit']])
            ->assertUnprocessable()->assertJsonPath('errors.question.0', 'Mình chưa có quy tắc “Nợ cao khi vượt”. Bạn cho mình con số cụ thể nhé.');
    }

    public function test_the_prompt_names_the_areas_an_account_may_not_see(): void
    {
        $this->ask('sales_summary', self::TODAY)->assertOk();
        $this->assertStringNotContainsString('chưa được cấp quyền xem', Http::recorded()[0][0]->data()['messages'][0]['content']);

        $member = $this->makeWholesale('viewer', [$this->stall]);
        $member->forceFill(['permission_template' => 'custom', 'crm_permissions' => CrmAccess::normalize(['reports_stall' => 1, 'sales' => 1], false)])->save();
        $this->signIn($member);
        $this->ask('crm_reply', ['topic' => 'crm_help', 'message' => 'Tài khoản của bạn chưa có quyền xem kho.'], 'Su su còn bao nhiêu trong kho?')
            ->assertOk()->assertJsonPath('kind', 'chat');
        $request = Http::recorded()[1][0]->data();
        $this->assertStringContainsString('Tài khoản này chưa được cấp quyền xem: tồn kho, dư nợ của khách. Khi được hỏi về mục đó, dùng crm_reply với topic=crm_help', $request['messages'][0]['content']);
        $this->assertNotContains('current_stock', array_column(array_column($request['tools'], 'function'), 'name'));
    }

    public function test_the_catalog_lists_and_counts_every_kind_of_a_product(): void
    {
        foreach (['Su Su ( Su Báo)', 'Su Su (Dây - Xí Nghiệp)', 'Su Su (Đẹp)', 'Su Su (Tơ)', 'Su Su (VIP)', 'Su Su (Xấu)', 'Súp lơ'] as $name) {
            $this->makeProduct($name, 'kg', ['Ký' => ['kg', 1]]);
        }
        Product::query()->where('name', 'Su Su (Xấu)')->update(['is_active' => false]);

        // Bảy mặt hàng su su: sáu loại mới và "Su su" có sẵn. "Súp lơ" không bị kéo theo.
        foreach (['su su', 'susu', 'Su Su', 'su'] as $typed) {
            $found = $this->ask('crm_lookup', ['resource' => 'products', 'query' => $typed], 'Có bao nhiêu loại su su?')->assertOk()
                ->assertJsonPath('kind', 'lookup')->assertJsonPath('count', 7)->assertJsonCount(7, 'rows')
                ->assertJsonPath('message', 'Có 7 sản phẩm khớp tên “'.$typed.'”, trong đó 1 đã ngừng bán.')->json('rows');
            $this->assertEqualsCanonicalizing(['Su su', 'Su Su ( Su Báo)', 'Su Su (Dây - Xí Nghiệp)', 'Su Su (Tơ)', 'Su Su (VIP)', 'Su Su (Xấu)', 'Su Su (Đẹp)'],
                array_column($found, 0), $typed);
        }
        // Không nêu tên thì đếm cả danh mục.
        $total = Product::query()->count();
        $this->ask('crm_lookup', ['resource' => 'products'], 'Trong CRM có những sản phẩm nào?')->assertOk()
            ->assertJsonPath('count', $total)->assertJsonPath('message', 'Danh mục có '.$total.' sản phẩm, trong đó 1 đã ngừng bán.');
        // Tên không có trong danh mục thì báo không tìm thấy, không liệt kê bừa.
        $this->ask('crm_lookup', ['resource' => 'products', 'query' => 'xoài'])->assertOk()->assertJsonPath('count', 0)->assertJsonCount(0, 'rows');
        $this->assertStringContainsString('resource=products nếu được cấp', Http::recorded()[0][0]->data()['messages'][0]['content']);
    }

    public function test_customers_sharing_a_name_are_listed_with_stall_and_debt_instead_of_guessed(): void
    {
        $this->makeCustomer($this->stall, 'Chị Ba', null, 200000);
        $other = $this->makeCustomer($this->stallB, 'Bà Ba', null, 300000);
        $this->makeCustomer($this->stall, 'Bảo', null, 900000);

        $both = $this->ask('customer_debt', ['mode' => 'new', 'customer' => 'cô Ba'])->assertOk()
            ->assertJsonPath('summary.debt_balance', 500000)->assertJsonCount(2, 'sections.0.rows')
            ->assertJsonPath('sections.0.rows.0.label', 'Bà Ba · A2')->assertJsonPath('sections.0.rows.0.debt_balance', 300000)
            ->assertJsonPath('sections.0.rows.1.label', 'Chị Ba · A1');
        $this->assertStringContainsString('Có 2 khách khớp tên', implode(' ', $both->json('warnings')));
        $this->assertStringStartsWith('/customers?', $both->json('source'));

        // Nêu thêm mã vựa thì chỉ còn một khách.
        $this->ask('customer_debt', ['mode' => 'new', 'customer' => 'cô Ba', 'stall' => 'A2'])->assertOk()
            ->assertJsonPath('summary.debt_balance', 300000)->assertJsonPath('source', '/customers/'.$other->id);

        // Nhân viên chỉ được xem vựa A2 không dò ra khách của A1 bằng tên gần đúng.
        $this->signIn($this->makeWholesale('viewer', [$this->stallB]));
        $this->ask('customer_debt', ['mode' => 'new', 'customer' => 'cô Ba'])->assertOk()
            ->assertJsonCount(1, 'sections.0.rows')->assertJsonPath('sections.0.rows.0.label', 'Bà Ba · A2');
        $this->ask('customer_debt', ['mode' => 'new', 'customer' => 'Út Mười'])->assertUnprocessable();
    }

    public function test_product_names_match_by_whole_word_and_list_every_candidate(): void
    {
        $this->sell();
        $one = $this->ask('current_stock', ['mode' => 'new', 'product' => 'cà', 'stall' => 'A1'])->assertOk()
            ->assertJsonCount(1, 'sections.0.rows')->assertJsonPath('sections.0.rows.0.label', 'Cà tím');
        $this->assertStringContainsString('tên gần nhất là Cà tím', implode(' ', $one->json('warnings')));
        $this->assertStringContainsString('product_id='.$this->products['Cà tím']->id, $one->json('source'));

        $this->makeProduct('Cà chua', 'kg', ['Ký' => ['kg', 1]]);
        $this->makeLot($this->stall, 'Cà chua', 'Ký', 30, 15000, '2026-12-07 20:00', 12000);
        $two = $this->ask('current_stock', ['mode' => 'new', 'product' => 'cà', 'stall' => 'A1'])->assertOk()
            ->assertJsonCount(2, 'sections.0.rows');
        $this->assertSame(['Cà chua', 'Cà tím'], collect($two->json('sections.0.rows'))->pluck('label')->sort()->values()->all());
        $this->assertStringContainsString('Có 2 mặt hàng khớp tên', implode(' ', $two->json('warnings')));
        $this->assertStringNotContainsString('product_id', $two->json('source'));

        // Gõ thừa một ký tự vẫn ra đúng mặt hàng trong báo cáo bán và bảng phân tích.
        $this->ask('product_sales', self::TODAY + ['product' => 'su suu'])->assertOk()
            ->assertJsonCount(1, 'sections.0.rows')->assertJsonPath('sections.0.rows.0.label', 'Su su');
        $this->ask('current_stock', ['mode' => 'new', 'product' => 'mít'])->assertUnprocessable();
    }

    public function test_ledger_lookup_also_drops_the_title(): void
    {
        $this->makeCustomer($this->stall, 'Ba', null, 500000);
        $this->ask('crm_lookup', ['resource' => 'customer_ledger', 'query' => 'Cô Ba'])->assertOk()
            ->assertJsonPath('kind', 'lookup')->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.0', 'Ba · A1');
    }

    public function test_a_rejected_tool_call_is_retried_once_with_the_reason_and_no_crm_data(): void
    {
        $this->sell();
        $this->reply('sales_summary', self::TODAY + ['sql' => 'select 1']);
        $this->reply('sales_summary', self::TODAY);
        $this->postJson('/reports/ask', ['question' => 'Doanh thu hôm nay'])->assertOk()->assertJsonPath('summary.revenue', 1515000);

        Http::assertSentCount(2);
        [$first, $second] = Http::recorded()->map(fn ($pair) => $pair[0]->data())->all();
        $this->assertStringNotContainsString('bị CRM từ chối', $first['messages'][0]['content']);
        $this->assertStringContainsString('bị CRM từ chối. Lý do: Công cụ sales_summary có tham số ngoài danh sách cho phép.', $second['messages'][0]['content']);
        $this->assertStringNotContainsString('select 1', json_encode($second['messages'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $this->assertSame($first['tools'], $second['tools']);
        $this->assertSame('Doanh thu hôm nay', end($second['messages'])['content']);

        // Công cụ tra cứu cũng được báo sai ở tham số nào, chỉ bằng tên trong khuôn CRM cấp, không chép giá trị AI gửi.
        $this->reply('crm_lookup', ['resource' => 'khach_hang_bi_mat', 'query' => 'Út Mười']);
        $this->reply('crm_lookup', ['resource' => 'customers', 'query' => 'Út Mười', 'ghi_chu_rieng' => 'x']);
        $this->postJson('/reports/ask', ['question' => 'Tìm khách Út Mười'])->assertUnprocessable();
        $retry = Http::recorded()[3][0]->data()['messages'][0]['content'];
        $this->assertStringContainsString('Lý do: Phần crm_lookup.resource cần là chuỗi thuộc các giá trị: ', $retry);
        $this->assertStringNotContainsString('khach_hang_bi_mat', $retry);
        $this->reply('crm_lookup', ['resource' => 'customers', 'query' => 'Út Mười', 'ghi_chu_rieng' => 'x']);
        $this->reply('crm_lookup', ['resource' => 'customers', 'query' => 'Út Mười']);
        $this->postJson('/reports/ask', ['question' => 'Tìm khách Út Mười'])->assertOk()->assertJsonPath('kind', 'lookup');
        $retry = Http::recorded()[5][0]->data()['messages'][0]['content'];
        $this->assertStringContainsString('Lý do: Phần crm_lookup có trường ngoài danh sách. Chỉ dùng: resource, ', $retry);
        $this->assertStringNotContainsString('ghi_chu_rieng', $retry);
    }

    public function test_a_second_rejection_is_final_and_unknown_tools_never_run(): void
    {
        $this->reply('run_sql', ['query' => 'select 1']);
        $this->reply('sales_summary', ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today', 'limit' => '10']);
        $this->postJson('/reports/ask', ['question' => 'Doanh thu hôm nay'])->assertUnprocessable()->assertJsonValidationErrors('question');
        Http::assertSentCount(2);
    }

    public function test_questions_meant_for_the_user_and_the_switch_do_not_trigger_a_retry(): void
    {
        // Vựa không tồn tại là điều cần hỏi lại người dùng, không phải lỗi của AI.
        $this->ask('sales_summary', self::TODAY + ['stall' => 'A9'])->assertUnprocessable();
        Http::assertSentCount(1);

        config(['market.mam_retry' => false]);
        $this->ask('sales_summary', self::TODAY + ['sql' => 'select 1'])->assertUnprocessable();
        Http::assertSentCount(2);
    }

    public function test_history_keeps_six_turns_of_questions_and_never_the_table(): void
    {
        $this->sell();
        $context = null;
        foreach (range(1, 8) as $turn) {
            $context = $this->ask('product_sales', self::TODAY + ['metric' => 'base_qty'], 'Câu số '.$turn, $context)->assertOk()->json('context');
        }
        $last = Http::recorded()->last()[0]->data();
        $messages = array_slice($last['messages'], 1);
        // 6 lượt cũ, mỗi lượt gồm câu hỏi và ghi chú, cộng câu đang hỏi.
        $this->assertCount(13, $messages);
        $this->assertSame('Câu số 2', $messages[0]['content']);
        $this->assertSame('Câu số 8', $messages[12]['content']);
        $this->assertStringStartsWith('[Mầm đã hiển thị một bảng báo cáo trong CRM.', $messages[11]['content']);
        $this->assertStringContainsString('Lịch sử trò chuyện gồm các câu người dùng đã gõ', $last['messages'][0]['content']);
        foreach (['Su su', 'Cà tím', '1515000'] as $private) {
            $this->assertStringNotContainsString($private, json_encode($messages, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }
        $this->assertLessThanOrEqual(32768, strlen($context));
    }
}
