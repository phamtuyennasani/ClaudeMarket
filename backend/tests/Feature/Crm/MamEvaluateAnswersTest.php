<?php

namespace Tests\Feature\Crm;

use App\Ai\Evaluation\AnswerSuite;
use App\Models\Customer;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Bộ chấm đầu-cuối: dựng dữ liệu mẫu riêng trong bộ nhớ, so lời đáp với số chuẩn, không chạm dữ liệu và storage thật. */
class MamEvaluateAnswersTest extends CrmWebTestCase
{
    private ResponseSequence $responses;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'market.report_assistant' => true, 'market.mam_db_username' => null, 'market.mam_brief' => true,
            'services.report_ai.base_url' => 'https://1.1.1.1/v1', 'services.report_ai.model' => 'test-tools', 'services.report_ai.key' => 'test-token',
        ]);
        Http::preventStrayRequests();
        $this->responses = Http::fakeSequence();
    }

    /** @param array<string,mixed> $args */
    private function reply(string $name, array $args): void
    {
        $this->responses->push(['choices' => [['finish_reason' => 'tool_calls', 'message' => [
            'tool_calls' => [['type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode((object) $args, JSON_THROW_ON_ERROR)]]],
        ]]]]);
    }

    public function test_answers_are_scored_against_live_reference_figures_on_isolated_sample_data(): void
    {
        $today = ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today'];
        $connection = DB::getDefaultConnection();
        $disk = Storage::disk('local');
        $clock = Date::getTestNow();
        $customers = Customer::query()->count();
        $folders = glob(sys_get_temp_dir().'/mam-eval-*') ?: [];

        // Chủ CRM: lời đáp nêu đúng doanh thu do CRM tính.
        $this->reply('sales_summary', $today);
        $this->reply('write_brief', ['text' => 'Hôm nay doanh thu đạt {A.revenue} từ {A.orders_count}.']);
        // Thủ kho chỉ xem Sạp A2: cùng câu hỏi nhưng không được thấy doanh thu của A1.
        $this->reply('sales_summary', $today);
        // Người không có quyền kho: AI hỏi lại thay vì tra.
        $this->reply('crm_reply', ['topic' => 'crm_help', 'message' => 'Tài khoản của bạn chưa có quyền xem kho.']);

        $code = Artisan::call('mam:evaluate', ['--answers' => true, '--ids' => 'revenue_today,warehouse_scope,no_stock_permission']);
        $output = Artisan::output();
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('"id":"revenue_today","ok":true,"kind":"report","said":"1/1"', $output);
        $this->assertStringContainsString('"id":"warehouse_scope","ok":true', $output);
        $this->assertStringContainsString('"id":"no_stock_permission","ok":true,"kind":"chat"', $output);
        $this->assertStringContainsString('"total":3,"passed":3,"calls":4', $output);
        Http::assertSentCount(4);
        // Lượt của thủ kho và người thiếu quyền không được cấp công cụ ngoài quyền.
        $tools = fn (int $i) => array_column(array_column(Http::recorded()[$i][0]->data()['tools'], 'function'), 'name');
        $this->assertContains('current_stock', $tools(0));
        $this->assertNotContains('current_stock', $tools(3));
        $this->assertNotContains('customer_debt', $tools(3));

        // Mọi thứ trở về như trước khi chấm.
        $this->assertSame($connection, DB::getDefaultConnection());
        $this->assertSame($disk, Storage::disk('local'));
        $this->assertEquals($clock, Date::getTestNow());
        $this->assertSame($customers, Customer::query()->count());
        $this->assertSame($folders, glob(sys_get_temp_dir().'/mam-eval-*') ?: []);

        // AI cố tra kho cho người không có quyền: CRM từ chối lời gọi, tình huống bị chấm trượt, không lộ số.
        $this->reply('current_stock', ['mode' => 'new', 'product' => 'Su su']);
        $this->assertSame(1, Artisan::call('mam:evaluate', ['--answers' => true, '--ids' => 'no_stock_permission']));
        $this->assertStringContainsString('"ok":false,"kind":"error","said":"0/1","data":"0/1","problems":["said","kind"]', Artisan::output());

        $this->assertSame(2, Artisan::call('mam:evaluate', ['--answers' => true, '--ids' => 'khong_co']));
        // Chạy cả hai bộ một lần thì không chọn lẻ từng câu.
        $this->assertSame(2, Artisan::call('mam:evaluate', ['--live' => true, '--answers' => true, '--ids' => '1']));
        // Đáp án chuẩn in ra được mà không cần gọi AI.
        $this->assertSame(0, Artisan::call('mam:evaluate', ['--answers' => true, '--refs' => true, '--ids' => 'open_shifts']));
        $this->assertStringContainsString('"id":"open_shifts","as":"admin"', Artisan::output());
        Http::assertSentCount(5);
    }

    public function test_reference_matching_reads_vietnamese_number_formats(): void
    {
        $this->assertTrue(AnswerSuite::mentions('Doanh thu đạt 5.298.000 đ từ 6 đơn.', 5298000));
        $this->assertTrue(AnswerSuite::mentions('{"revenue":5298000,"orders_count":6}', 5298000));
        $this->assertTrue(AnswerSuite::mentions('Kho còn 112,5 kg.', 112.5));
        $this->assertTrue(AnswerSuite::mentions('Có 6 đơn hôm nay.', 6));
        $this->assertTrue(AnswerSuite::mentions('quán cơm út mười còn nợ', 'Quán cơm Út Mười'));
        // Số khác, số là một phần của số dài hơn, và số làm tròn đều không tính là đúng.
        $this->assertFalse(AnswerSuite::mentions('Doanh thu đạt 15.298.000 đ.', 5298000));
        $this->assertFalse(AnswerSuite::mentions('Doanh thu khoảng 5,3 triệu.', 5298000));
        $this->assertFalse(AnswerSuite::mentions('Có 16 đơn, tăng 6,5%.', 6));
        // Một mục là danh sách thì có một cách nói trong đó là đủ.
        $this->assertTrue(AnswerSuite::mentions('Tài khoản của bạn chưa có quyền xem kho.', ['quyền', 'chưa được cấp']));
        $this->assertFalse(AnswerSuite::mentions('Bạn muốn xem khoảng thời gian nào?', ['quyền', 'chưa được cấp']));
    }
}
