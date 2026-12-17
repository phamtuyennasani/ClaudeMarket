<?php

namespace Tests\Feature\Crm;

use App\Services\Crm\MamCards;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Thẻ hiểu biết do CRM tổng hợp và cách gọi Mầm đã học: tính từ lịch sử, lọc theo quyền, kèm đúng thẻ liên quan cho AI. */
class MamCardsTest extends CrmWebTestCase
{
    private const ASK = '/reports/ask';

    private const HEADERS = ['X-Mam-Brief' => '1'];

    private ResponseSequence $responses;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'market.report_assistant' => true, 'market.wholesale_staff' => true, 'market.mam_reason' => true, 'market.mam_cards' => true,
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
            'tool_calls' => [['type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode((object) $args, JSON_THROW_ON_ERROR)]]],
        ]]]]);
    }

    private function system(int $index): string
    {
        return Http::recorded()[$index][0]->data()['messages'][0]['content'];
    }

    /** @return array<string,mixed> */
    private function payload(int $index): array
    {
        $messages = Http::recorded()[$index][0]->data()['messages'];

        return json_decode(end($messages)['content'], true, 32, JSON_THROW_ON_ERROR);
    }

    /** @return list<string> */
    private function facts(string $kind, int $subject): array
    {
        $card = DB::table('mam_cards')->where('kind', $kind)->where('subject_id', $subject)->first();
        $this->assertNotNull($card, 'Thiếu thẻ '.$kind.' '.$subject);

        return array_column(json_decode($card->facts, true), 'text');
    }

    public function test_cards_are_computed_from_history_and_follow_the_catalog(): void
    {
        $this->sell();
        $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);
        $this->customer->update(['note' => 'Bán cơm ở cổng chợ, gọi 0908 555 214']);

        $this->assertSame(0, Artisan::call('mam:cards'));
        $this->assertStringContainsString('Đã tính lại thẻ: 3 mặt hàng, 1 khách, 2 nhà cung cấp.', Artisan::output());

        $card = DB::table('mam_cards')->where('kind', 'customer')->where('subject_id', $this->customer->id)->first();
        $this->assertSame('Quán cơm Út Mười · A1', $card->title);
        $this->assertSame($this->stall->id, (int) $card->stall_id);
        $this->assertStringStartsWith('quan com ut muoi|~ban com o cong cho', $card->keys);
        $this->assertSame('2026-12-08', substr((string) $card->as_of, 0, 10));
        $facts = $this->facts('customer', $this->customer->id);
        $this->assertContains('60 ngày qua mua 1 lần, gần nhất 08/12/2026.', $facts);
        $this->assertContains('1/1 đơn có ghi nợ.', $facts);
        $this->assertContains('Ghi chú của vựa: Bán cơm ở cổng chợ, gọi [số điện thoại].', $facts);
        $bought = array_values(array_filter($facts, static fn (string $fact): bool => str_starts_with($fact, 'Hay mua: ')))[0];
        foreach (['Cà tím', 'Su su', 'Bắp cải'] as $name) {
            $this->assertStringContainsString($name, $bought);
        }

        $facts = $this->facts('product', $this->products['Su su']->id);
        $this->assertContains('Đơn vị gốc kg. Quy cách: Bịch 10 kg, Ký.', $facts);
        $this->assertContains('Vựa A1: có bán 1 ngày trong 60 ngày qua, trung bình 50 kg mỗi ngày có bán.', $facts);
        $this->assertContains('Khách mua nhiều ở A1: Quán cơm Út Mười.', $facts);
        $this->assertContains('Vựa A1 thường nhập từ: Vườn rau Đà Lạt.', $facts);
        $this->assertContains('Giao cho vựa A1 1 phiếu trong 60 ngày qua, gần nhất 08/12/2026, gồm: Su su.', $this->facts('supplier', $this->suppliers['Đà Lạt']->id));
        $this->assertSame([], $this->facts('supplier', $this->suppliers['Lâm Đồng']->id));

        // Mỗi ý ghi rõ quyền cần có. Lợi nhuận và giá vốn không nằm trong thẻ.
        $needs = array_column(json_decode(DB::table('mam_cards')->where('kind', 'product')->where('subject_id', $this->products['Su su']->id)->value('facts'), true), 'need', 'text');
        $this->assertSame(['customers', 'reports_stall'], $needs['Khách mua nhiều ở A1: Quán cơm Út Mười.']);
        $this->assertSame(['receipts'], $needs['Vựa A1 thường nhập từ: Vườn rau Đà Lạt.']);
        $this->assertStringNotContainsString('0908', (string) json_encode(DB::table('mam_cards')->get(), JSON_UNESCAPED_UNICODE));

        // Hàng ngừng bán, khách ngừng dùng thì thẻ và cách gọi của nó được dọn ở lần tính sau.
        DB::table('mam_aliases')->insert(['kind' => 'customer', 'subject_id' => $this->customer->id, 'alias' => 'bà béo', 'alias_key' => 'ba beo',
            'hits' => 1, 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->products['Bắp cải']->update(['is_active' => false]);
        $this->customer->update(['is_active' => false]);
        $counts = MamCards::rebuild();
        $this->assertSame(['product' => 2, 'customer' => 0, 'supplier' => 2, 'aliases' => 0], $counts);
        $this->assertSame(4, DB::table('mam_cards')->count());
    }

    public function test_only_matching_cards_are_recalled_and_only_within_the_askers_rights(): void
    {
        $this->sell();
        $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);
        $other = $this->makeCustomer($this->stallB, 'Bếp cơm Bảy Thu');
        MamCards::rebuild();

        // Gọi khách theo kiểu không khớp tên: thẻ của đúng khách đó đứng đầu.
        $cards = MamCards::recall($this->admin, 'bà mười bán cơm còn nợ nhiêu');
        $this->assertSame('Quán cơm Út Mười · A1', $cards[0]['title']);
        $this->assertSame('Khách', $cards[0]['kind']);
        $this->assertSame('08/12/2026', $cards[0]['as_of']);
        $this->assertContains('1/1 đơn có ghi nợ.', $cards[0]['facts']);
        // Câu hỏi không nhắc ai, cái gì thì không kèm thẻ. Câu nối tiếp thì lấy theo câu ngay trước.
        $this->assertSame([], MamCards::recall($this->admin, 'Hôm nay bán được bao nhiêu tiền?'));
        $this->assertSame('Quán cơm Út Mười · A1', MamCards::recall($this->admin, 'thế còn nợ bao nhiêu', 'quán cơm út mười hay mua gì')[0]['title']);
        // Tên mặt hàng và nhà cung cấp.
        $product = MamCards::recall($this->admin, 'su su thường lấy của vườn nào')[0];
        $this->assertSame(['Mặt hàng', 'Su su'], [$product['kind'], $product['title']]);
        $this->assertContains('Vựa A1 thường nhập từ: Vườn rau Đà Lạt.', $product['facts']);
        $this->assertSame('NCC-001 · Vườn rau Đà Lạt', MamCards::recall($this->admin, 'vườn rau đà lạt giao những gì')[0]['title']);

        // Người chỉ xem Sạp A2: không có thẻ khách Sạp A1, thẻ mặt hàng không có ý nào của Sạp A1.
        $viewer = $this->makeWholesale('viewer', [$this->stallB]);
        $seen = MamCards::recall($viewer, 'bà mười bán cơm còn nợ nhiêu');
        $this->assertSame(['Bếp cơm Bảy Thu · A2'], array_column($seen, 'title'));
        $this->assertSame(['Đơn vị gốc kg. Quy cách: Bịch 10 kg, Ký.'], MamCards::recall($viewer, 'su su thường lấy của vườn nào')[0]['facts']);
        $this->assertNotNull($other);

        // Không có quyền xem khách: không có thẻ khách, thẻ mặt hàng không nêu tên khách. Không có quyền phiếu nhập: không nêu nhà cung cấp.
        $limited = $this->makeWholesale('viewer', null, ['customers' => 0, 'receipts' => 0, 'cat_suppliers' => 0]);
        $this->assertSame([], MamCards::recall($limited, 'bà mười bán cơm còn nợ nhiêu'));
        $this->assertSame([], MamCards::recall($limited, 'vườn rau đà lạt giao những gì'));
        $facts = MamCards::recall($limited, 'su su thường lấy của vườn nào')[0]['facts'];
        $this->assertContains('Vựa A1: có bán 1 ngày trong 60 ngày qua, trung bình 50 kg mỗi ngày có bán.', $facts);
        $this->assertStringNotContainsString('Út Mười', implode(' ', $facts));
        $this->assertStringNotContainsString('Đà Lạt', implode(' ', $facts));

        config(['market.mam_cards' => false]);
        $this->assertSame([], MamCards::recall($this->admin, 'bà mười bán cơm còn nợ nhiêu'));
    }

    public function test_matching_cards_reach_the_ai_and_a_resolved_nickname_is_learned(): void
    {
        $this->sell();
        $second = $this->makeCustomer($this->stall, 'Quán phở Hồng', null, 700000);
        MamCards::rebuild();

        // Thẻ của khách khớp câu hỏi đi kèm lượt chọn công cụ và lượt đọc kết quả. AI gửi đúng tên ngay lượt đầu.
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'Quán cơm Út Mười', 'stall' => 'A1']);
        $this->reply('crm_answer', ['text' => 'Quán cơm Út Mười còn nợ 18.915.000 đ.']);
        $this->postJson(self::ASK, ['question' => 'bà mười bán cơm còn nợ nhiêu'], self::HEADERS)->assertOk()
            ->assertJsonPath('kind', 'report')->assertJsonPath('summary.debt_balance', 18915000);
        Http::assertSentCount(2);
        $this->assertStringContainsString('Thẻ hiểu biết về vựa, CRM tự tổng hợp từ lịch sử đến ngày 08/12/2026.', $this->system(0));
        $this->assertStringContainsString('- [Khách] Quán cơm Út Mười · A1. 60 ngày qua mua 1 lần', $this->system(0));
        $this->assertStringNotContainsString('Quán phở Hồng', $this->system(0));
        $knowledge = $this->payload(1)['knowledge'];
        $this->assertSame('08/12/2026', $knowledge['as_of']);
        $this->assertSame('Quán cơm Út Mười · A1', $knowledge['cards'][0]['title']);
        $this->assertStringContainsString('knowledge, nếu có, là các thẻ CRM tự tổng hợp', $this->system(1));
        $this->assertSame(0, DB::table('mam_aliases')->count());

        // Biệt danh không giống tên nào: AI dò từ các tên gần giống rồi tra lại. Trả lời được thì Mầm nhớ cách gọi này.
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'bà béo']);
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'Quán cơm Út Mười · A1']);
        $this->reply('crm_answer', ['text' => 'Quán cơm Út Mười còn nợ 18.915.000 đ.']);
        $this->postJson(self::ASK, ['question' => 'Bà Béo còn nợ bao nhiêu'], self::HEADERS)->assertOk()->assertJsonPath('summary.debt_balance', 18915000);
        $alias = DB::table('mam_aliases')->sole();
        $this->assertSame(['customer', $this->customer->id, 'bà béo', 'ba beo', 1], [$alias->kind, (int) $alias->subject_id, $alias->alias, $alias->alias_key, (int) $alias->hits]);

        // Lần sau: thẻ đi kèm ghi rõ cách gọi đó, và kể cả khi AI vẫn gửi nguyên biệt danh thì CRM tự hiểu, không cần lượt dò.
        $sent = count(Http::recorded());
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'bà béo']);
        $this->reply('crm_answer', ['text' => 'Quán cơm Út Mười còn nợ 18.915.000 đ.']);
        $this->postJson(self::ASK, ['question' => 'bà béo nợ nhiêu rồi'], self::HEADERS)->assertOk()
            ->assertJsonPath('summary.debt_balance', 18915000)->assertJsonPath('sections.0.rows.0.label', 'Quán cơm Út Mười · A1')
            ->assertJsonPath('warnings.0', 'Không có khách tên đúng “ba beo”. Mình lấy tên gần nhất là Quán cơm Út Mười · A1.');
        $this->assertCount($sent + 2, Http::recorded());
        $this->assertStringContainsString('- [Khách] Quán cơm Út Mười · A1. Người dùng còn gọi là: bà béo.', $this->system($sent));
        $this->assertSame(['bà béo'], $this->payload($sent + 1)['knowledge']['cards'][0]['also_called']);

        // Người chỉ xem Sạp A2 dùng cùng biệt danh: không được dẫn tới khách của Sạp A1, tên khách đó không gửi cho AI.
        $this->signIn($this->makeWholesale('viewer', [$this->stallB]));
        $sent = count(Http::recorded());
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'bà béo']);
        $this->reply('crm_answer', ['text' => 'Mình chưa thấy khách nào được gọi như vậy trong phạm vi bạn xem được.']);
        $this->postJson(self::ASK, ['question' => 'bà béo nợ nhiêu rồi'], self::HEADERS)->assertOk()->assertJsonPath('kind', 'chat');
        $this->assertStringNotContainsString('Út Mười', $this->system($sent).json_encode($this->payload($sent + 1), JSON_UNESCAPED_UNICODE));
        $this->signIn($this->admin);

        // Cùng cách gọi mà lần dò sau ra khách khác thì lần mới thay lần cũ. Cách gọi không có trong câu hỏi thì không học.
        MamCards::learn('bà béo đâu rồi', 'customer', 'bà béo', $second->id);
        MamCards::learn('câu hỏi khác', 'customer', 'tên AI tự đặt', $second->id);
        MamCards::learn('quán phở hồng nợ bao nhiêu', 'customer', 'Quán phở Hồng', $second->id);
        $this->assertSame([$second->id], DB::table('mam_aliases')->pluck('subject_id')->map(static fn ($id): int => (int) $id)->all());

        // Chủ CRM xem và bỏ một cách gọi học sai.
        Artisan::call('mam:cards', ['--aliases' => true]);
        $this->assertStringContainsString('“bà béo” → Quán phở Hồng · A1', Artisan::output());
        $this->assertSame(0, Artisan::call('mam:cards', ['--forget' => DB::table('mam_aliases')->value('id')]));
        $this->assertSame(0, DB::table('mam_aliases')->count());
    }

    public function test_the_switch_turns_cards_and_learning_off(): void
    {
        MamCards::rebuild();
        config(['market.mam_cards' => false]);

        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'bà béo']);
        $this->reply('customer_debt', ['mode' => 'new', 'customer' => 'Quán cơm Út Mười']);
        $this->reply('crm_answer', ['text' => 'Quán cơm Út Mười còn nợ 18.400.000 đ.']);
        $this->postJson(self::ASK, ['question' => 'bà béo còn nợ bao nhiêu'], self::HEADERS)->assertOk()->assertJsonPath('summary.debt_balance', 18400000);

        $this->assertStringNotContainsString('Thẻ hiểu biết', $this->system(0));
        $this->assertArrayNotHasKey('knowledge', $this->payload(1));
        $this->assertSame(0, DB::table('mam_aliases')->count());
        Artisan::call('mam:cards');
        $this->assertStringContainsString('Thẻ hiểu biết đang tắt', Artisan::output());
    }
}
