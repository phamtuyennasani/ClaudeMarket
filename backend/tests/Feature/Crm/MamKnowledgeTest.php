<?php

namespace Tests\Feature\Crm;

use App\Models\BusinessMemory;
use App\Models\MamDocument;
use App\Services\Crm\AssistantKnowledge;
use App\Services\Crm\MamCards;
use App\Services\Crm\MamExamples;
use App\Services\Crm\MamVectors;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Sổ tay của vựa đi kèm câu hỏi liên quan, câu hỏi mẫu từ đánh giá "Hữu ích", và tìm theo ngữ nghĩa khi có mô hình embedding. */
class MamKnowledgeTest extends CrmWebTestCase
{
    private const ASK = '/reports/ask';

    private const RATE = '/reports/assistant/rate';

    private const HEADERS = ['X-Mam-Brief' => '1'];

    private const TODAY = ['mode' => 'new', 'metric' => 'revenue', 'period' => 'today'];

    /** Trục của bộ tạo vector giả: hai đoạn cùng chủ đề thì cùng trục, dù không trùng từ nào. */
    private const AXES = ['/cơm|ăn trưa/u', '/su su|rau củ/u', '/nợ|hạn mức|thiếu tiền/u', '/doanh thu|thu được/u', '/đà lạt/u', '/xe hàng/u', '/vườn/u'];

    /** @var list<array<string,mixed>> */
    private array $replies = [];

    private bool $embeddingDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'market.report_assistant' => true, 'market.wholesale_staff' => true, 'market.mam_reason' => true, 'market.mam_cards' => true,
            'market.mam_brief' => true, 'market.mam_db_username' => null,
            'services.report_ai.base_url' => 'https://1.1.1.1/v1', 'services.report_ai.model' => 'test-tools', 'services.report_ai.key' => 'test-token',
        ]);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/models')) {
                return Http::response(['data' => [['id' => 'test-tools'], ['id' => 'embed-test']]]);
            }
            if (str_ends_with($request->url(), '/embeddings')) {
                if ($this->embeddingDown || $request['model'] !== 'embed-test') {
                    return Http::response(['error' => 'no such model'], 404);
                }

                return Http::response(['data' => array_map(static fn (string $text, int $index): array => ['index' => $index, 'embedding' => self::toy($text)],
                    $request['input'], array_keys($request['input']))]);
            }

            $next = array_shift($this->replies);

            return $next === null ? Http::response([], 500) : Http::response($next);
        });
        $this->signIn($this->admin);
    }

    /** @return list<float> */
    private static function toy(string $text): array
    {
        $vector = array_map(static fn (string $pattern): float => preg_match($pattern, mb_strtolower($text)) ? 1.0 : 0.0, self::AXES);

        return [...$vector, array_sum($vector) > 0 ? 0.0 : 1.0];
    }

    /** @param array<string,mixed> $args */
    private function reply(string $name, array $args): void
    {
        $this->replies[] = ['choices' => [['finish_reason' => 'tool_calls', 'message' => [
            'tool_calls' => [['type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode((object) $args, JSON_THROW_ON_ERROR)]]],
        ]]]];
    }

    /**
     * Tin nhắn của một lượt gọi AI tính từ cuối, không tính lượt tạo vector.
     *
     * @return list<array{role:string,content:string}>
     */
    private function chat(int $fromEnd): array
    {
        $calls = Http::recorded(static fn (Request $request): bool => str_contains($request->url(), 'chat/completions'))->values();

        return $calls[count($calls) - $fromEnd][0]->data()['messages'];
    }

    private function note(string $name, string $value): void
    {
        BusinessMemory::query()->create(['user_id' => $this->admin->id, 'kind' => 'note', 'fingerprint' => hash('sha256', $name),
            'payload' => ['name' => $name, 'value' => $value, 'description' => $name.': '.$value], 'revision' => 1]);
    }

    private function document(string $audience, string $title, string $body): void
    {
        MamDocument::query()->forceCreate(['audience' => $audience, 'version' => 1, 'payload' => ['title' => $title, 'body' => $body]]);
    }

    public function test_the_handbook_rides_along_with_data_questions_within_the_askers_rights(): void
    {
        $this->document('customers', 'Quy định bán nợ', "## Hạn mức\nKhách nợ quá 20 triệu thì ngừng bán nợ cho tới khi trả bớt.\n## Thu nợ\nCuối tuần gọi nhắc từng khách còn nợ.");
        $this->note('Giờ nhập hàng', 'Xe hàng Đà Lạt về lúc 21 giờ, nhận hàng xong mới chốt ca tối.');

        $found = AssistantKnowledge::handbook($this->admin, 'khách nào nợ quá hạn mức bán nợ');
        $this->assertSame('Quy định bán nợ · Hạn mức', $found[0]['title']);
        $this->assertSame('Khách nợ quá 20 triệu thì ngừng bán nợ cho tới khi trả bớt.', $found[0]['excerpt']);
        $this->assertSame('Ghi nhớ · Giờ nhập hàng', AssistantKnowledge::handbook($this->admin, 'xe hàng đà lạt mấy giờ về')[0]['title']);
        $this->assertSame([], AssistantKnowledge::handbook($this->admin, 'Hôm nay bán được bao nhiêu tiền?'));

        // Người không được xem khách không nhận tài liệu của mục khách. Ghi nhớ của chủ CRM chỉ dành cho chủ.
        $staff = $this->makeWholesale('viewer', null, ['customers' => 0]);
        $this->assertSame([], AssistantKnowledge::handbook($staff, 'khách nào nợ quá hạn mức bán nợ'));
        $this->assertSame([], AssistantKnowledge::handbook($staff, 'xe hàng đà lạt mấy giờ về'));

        // Câu hỏi số liệu cũng được kèm đoạn sổ tay liên quan, ở cả lượt chọn công cụ lẫn lượt đọc kết quả.
        $this->reply('customer_debt', ['mode' => 'new']);
        $this->reply('crm_answer', ['text' => 'Chưa khách nào vượt hạn mức 20 triệu theo sổ tay của vựa. Quán cơm Út Mười đang nợ 18.400.000 đ.']);
        $notes = $this->postJson(self::ASK, ['question' => 'khách nào nợ quá hạn mức bán nợ'], self::HEADERS)->assertOk()
            ->assertJsonPath('kind', 'report')->assertJsonPath('brief.reasoned', true)->json('brief.notes');
        $this->assertStringContainsString('Sổ tay của vựa: quy định và ghi chú do chủ CRM lưu.', $this->chat(2)[0]['content']);
        $this->assertStringContainsString('- [Quy định bán nợ · Hạn mức] Khách nợ quá 20 triệu thì ngừng bán nợ', $this->chat(2)[0]['content']);
        $read = $this->chat(1);
        $payload = json_decode(end($read)['content'], true, 32, JSON_THROW_ON_ERROR);
        $this->assertSame('Quy định bán nợ · Hạn mức', $payload['handbook'][0]['title']);
        $this->assertStringContainsString('handbook, nếu có, là đoạn trong sổ tay của vựa', $this->chat(1)[0]['content']);
        // Số 20 triệu có trong sổ tay nên không bị coi là số AI tự tính.
        $this->assertStringNotContainsString('tự tính', implode(' ', $notes));

        config(['market.mam_handbook' => false]);
        $this->assertSame([], AssistantKnowledge::handbook($this->admin, 'khách nào nợ quá hạn mức bán nợ'));
    }

    public function test_a_question_rated_helpful_becomes_an_example_for_that_user_only(): void
    {
        // Không đánh giá thì không lưu gì.
        $this->reply('sales_summary', self::TODAY);
        $this->reply('crm_answer', ['text' => 'Hôm nay chưa có doanh thu.']);
        $this->postJson(self::ASK, ['question' => 'bữa nay sao rồi'], self::HEADERS)->assertOk();
        $this->assertSame(0, DB::table('mam_examples')->count());

        $this->reply('sales_summary', self::TODAY + ['stall' => 'A1']);
        $this->reply('crm_answer', ['text' => 'Hôm nay Sạp A1 chưa có doanh thu.']);
        $ticket = $this->postJson(self::ASK, ['question' => 'hnay a1 bán sao'], self::HEADERS)->assertOk()->json('rating_ticket');
        $this->postJson(self::RATE, ['token' => $ticket, 'rating' => 'helpful'])->assertOk();
        $row = DB::table('mam_examples')->sole();
        $this->assertSame([$this->admin->id, 'hnay a1 ban sao', 1], [(int) $row->user_id, $row->keys, (int) $row->hits]);
        // Câu hỏi và tham số được mã hóa.
        $this->assertStringNotContainsString('sales_summary', $row->payload);
        $this->assertStringNotContainsString('hnay', $row->payload);

        // Câu tương tự của chính người đó: AI được xem câu cũ và cách tra đã được khen.
        $this->reply('sales_summary', self::TODAY + ['stall' => 'A2']);
        $this->reply('crm_answer', ['text' => 'Hôm nay Sạp A2 chưa có doanh thu.']);
        $this->postJson(self::ASK, ['question' => 'hnay a2 bán sao rồi'], self::HEADERS)->assertOk();
        $prompt = $this->chat(2)[0]['content'];
        $this->assertStringContainsString('Câu chính người dùng này từng hỏi và cách tra họ đã đánh giá là hữu ích.', $prompt);
        $this->assertStringContainsString('- “hnay a1 bán sao” → sales_summary {"mode":"new","metric":"revenue","period":"today","stall":"A1"}', $prompt);
        // Câu khác hẳn thì không kèm mẫu.
        $this->reply('customer_debt', ['mode' => 'new']);
        $this->reply('crm_answer', ['text' => 'Quán cơm Út Mười còn nợ 18.400.000 đ.']);
        $this->postJson(self::ASK, ['question' => 'khách nào còn nợ'], self::HEADERS)->assertOk();
        $this->assertStringNotContainsString('từng hỏi', $this->chat(2)[0]['content']);

        // Người khác hỏi y hệt không được dùng mẫu của chủ CRM.
        $this->signIn($this->makeWholesale('viewer', [$this->stall]));
        $this->reply('sales_summary', self::TODAY);
        $this->reply('crm_answer', ['text' => 'Hôm nay Sạp A1 chưa có doanh thu.']);
        $this->postJson(self::ASK, ['question' => 'hnay a1 bán sao'], self::HEADERS)->assertOk();
        $this->assertStringNotContainsString('từng hỏi', $this->chat(2)[0]['content']);
        $this->signIn($this->admin);

        // Lượt đầu tra hỏng vì tên chưa khớp: không làm mẫu dù được khen, nhưng cách gọi vừa học được giữ.
        MamCards::rebuild();
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'bà béo']);
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'Quán cơm Út Mười']);
        $this->reply('crm_answer', ['text' => 'Quán cơm Út Mười còn nợ 18.400.000 đ.']);
        $ticket = $this->postJson(self::ASK, ['question' => 'bà béo nợ bao nhiêu'], self::HEADERS)->assertOk()->json('rating_ticket');
        $this->postJson(self::RATE, ['token' => $ticket, 'rating' => 'helpful'])->assertOk();
        $this->assertSame(1, DB::table('mam_examples')->count());
        $this->assertSame(1, DB::table('mam_aliases')->count());

        // Lần học sau bị chê "Hiểu sai yêu cầu": bỏ cách gọi vừa học ở lượt đó.
        DB::table('mam_aliases')->delete();
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'ông tám']);
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'Quán cơm Út Mười']);
        $this->reply('crm_answer', ['text' => 'Quán cơm Út Mười còn nợ 18.400.000 đ.']);
        $ticket = $this->postJson(self::ASK, ['question' => 'ông tám nợ bao nhiêu'], self::HEADERS)->assertOk()->json('rating_ticket');
        $this->assertSame(1, DB::table('mam_aliases')->count());
        $this->postJson(self::RATE, ['token' => $ticket, 'rating' => 'wrong_tool'])->assertOk();
        $this->assertSame(0, DB::table('mam_aliases')->count());

        // Tắt công tắc thì câu được khen cũng không lưu.
        config(['market.mam_examples' => false]);
        $this->reply('sales_summary', self::TODAY);
        $this->reply('crm_answer', ['text' => 'Hôm nay chưa có doanh thu.']);
        $ticket = $this->postJson(self::ASK, ['question' => 'tổng kết hôm nay'], self::HEADERS)->assertOk()->json('rating_ticket');
        $this->postJson(self::RATE, ['token' => $ticket, 'rating' => 'helpful'])->assertOk();
        $this->assertSame(1, DB::table('mam_examples')->count());
    }

    public function test_semantic_search_finds_what_shares_no_words_once_an_embedding_model_is_set(): void
    {
        $this->sell();
        $this->document('customers', 'Quy định bán chịu', 'Khách thiếu tiền quá 20 triệu thì ngừng bán chịu.');
        MamExamples::keep($this->admin, ['question' => 'doanh thu bữa nay', 'steps' => [['sales_summary', self::TODAY]]]);

        // Chưa đặt mô hình: không gọi dịch vụ, mọi thứ so tên và từ khóa như trước.
        Artisan::call('mam:cards');
        $this->assertSame(0, DB::table('mam_vectors')->count());
        $this->assertNull(MamVectors::query('chỗ bán đồ ăn trưa nợ bao nhiêu'));
        Http::assertNothingSent();

        Artisan::call('mam:cards', ['--probe' => true]);
        $this->assertStringContainsString('embed-test · 8 chiều', Artisan::output());

        config(['market.mam_embed_model' => 'embed-test']);
        Artisan::call('mam:cards');
        // 3 mặt hàng, 1 khách, 2 nhà cung cấp, 1 đoạn sổ tay, 1 câu hỏi mẫu.
        $this->assertStringContainsString('tạo mới 8 vector', Artisan::output());
        $this->assertSame(['card' => 6, 'example' => 1, 'note' => 1], DB::table('mam_vectors')->selectRaw('kind, COUNT(*) AS amount')->groupBy('kind')->orderBy('kind')->pluck('amount', 'kind')->map(static fn ($n): int => (int) $n)->all());
        // Lần tính sau không đổi nội dung thì không tạo lại.
        Artisan::call('mam:cards');
        $this->assertStringContainsString('tạo mới 0 vector', Artisan::output());

        // Câu hỏi mô tả khách mà không trùng từ nào với tên: chỉ tìm được nhờ ngữ nghĩa.
        $question = 'chỗ bán đồ ăn trưa nợ bao nhiêu';
        $this->assertSame([], MamCards::recall($this->admin, $question));
        $vector = MamVectors::query($question);
        $this->assertCount(8, $vector);
        $this->assertSame('Quán cơm Út Mười · A1', MamCards::recall($this->admin, $question, null, $vector)[0]['title']);
        $this->assertSame('Quy định bán chịu', AssistantKnowledge::handbook($this->admin, 'hạn mức nợ là bao nhiêu', MamVectors::query('hạn mức nợ là bao nhiêu'))[0]['title']);
        $this->assertSame([], AssistantKnowledge::handbook($this->admin, 'hạn mức nợ là bao nhiêu'));
        $this->assertSame('doanh thu bữa nay', MamExamples::recall($this->admin, 'nay thu được nhiêu', MamVectors::query('nay thu được nhiêu'))[0]['question']);
        // Vẫn chỉ trong phạm vi người hỏi được xem.
        $viewer = $this->makeWholesale('viewer', [$this->stallB]);
        $this->assertStringNotContainsString('Út Mười', (string) json_encode(MamCards::recall($viewer, $question, null, $vector), JSON_UNESCAPED_UNICODE));
        $this->assertSame([], MamExamples::recall($viewer, 'nay thu được nhiêu', MamVectors::query('nay thu được nhiêu')));

        // Trong chat: thẻ tìm theo ngữ nghĩa đi kèm lượt chọn công cụ.
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'Quán cơm Út Mười']);
        $this->reply('crm_answer', ['text' => 'Quán cơm Út Mười còn nợ 18.915.000 đ.']);
        $this->postJson(self::ASK, ['question' => $question], self::HEADERS)->assertOk()->assertJsonPath('summary.debt_balance', 18915000);
        $this->assertStringContainsString('- [Khách] Quán cơm Út Mười · A1.', $this->chat(2)[0]['content']);

        // Dịch vụ tạo vector hỏng: Mầm vẫn trả lời, chỉ là không có phần tìm theo ngữ nghĩa.
        $this->embeddingDown = true;
        $this->reply('customer_debt', ['mode' => 'new']);
        $this->reply('crm_answer', ['text' => 'Quán cơm Út Mười còn nợ 18.915.000 đ.']);
        $this->postJson(self::ASK, ['question' => 'chỗ đồ ăn trưa còn thiếu mấy'], self::HEADERS)->assertOk()->assertJsonPath('kind', 'report');
        $this->assertStringNotContainsString('Thẻ hiểu biết', $this->chat(2)[0]['content']);
    }
}
