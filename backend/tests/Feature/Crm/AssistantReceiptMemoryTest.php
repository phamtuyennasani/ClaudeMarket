<?php

namespace Tests\Feature\Crm;

use App\Enums\UserRole;
use App\Models\Receipt;
use App\Models\ReceiptMemory;
use App\Models\User;
use App\Services\Crm\AssistantReceiptMemory;
use App\Services\Crm\AssistantReceiptSource;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

final class AssistantReceiptMemoryTest extends CrmWebTestCase
{
    private const REVIEW = '/reports/assistant/review';

    private const CONFIRM = '/reports/assistant/confirm';

    private const LISTING = '/reports/assistant/memories';

    private const FORGET = '/reports/assistant/forget';

    private const WORDS = ['product' => 'CTĐ', 'supplier' => 'Vườn An', 'source' => '30 kế trung', 'quantity' => 30];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['market.report_assistant' => true, 'market.wholesale_staff' => true, 'services.report_ai.base_url' => 'https://1.1.1.1/v1', 'services.report_ai.model' => 'test', 'services.report_ai.key' => 'sample']);
        Http::preventStrayRequests();
        $this->signIn($this->admin);
        $this->makeProduct('Cà chua đỏ', 'kg', ['Kết trung' => ['kết', 12], 'Kết lớn' => ['kết', 20]]);
    }

    /** @param array<string,mixed> $line
     * @return array<string,mixed>
     */
    private function memory(array $line = self::WORDS): array
    {
        $fields = AssistantReceiptSource::check(['lines' => [$line]], null);

        return AssistantReceiptMemory::recall($this->admin, $fields)['lines'][0]['memory'];
    }

    /** @param list<string> $fields
     * @return array<string,mixed>
     */
    private function memoryLine(string $ticket, array $fields = ['product', 'supplier', 'packaging']): array
    {
        return [
            'product_id' => $this->products['Cà chua đỏ']->id, 'supplier_id' => $this->suppliers['Đà Lạt']->id,
            'packaging_id' => $this->packagings['Cà chua đỏ|Kết trung']->id, 'expected_qty' => 30, 'note' => 'Ghi chú không cần nhớ',
            'learn' => ['ticket' => $ticket, 'fields' => $fields],
        ];
    }

    /** @param list<array<string,mixed>> $lines
     * @return TestResponse<Response>
     */
    private function review(array $lines): TestResponse
    {
        return $this->postJson(self::REVIEW, ['nonce' => (string) Str::uuid(), 'tool' => 'receipt_create',
            'values' => ['lines' => $lines, 'stall_id' => $this->stall->id, 'receipt_date' => '2026-12-08', 'duplicate_handling' => 'separate']]);
    }

    /** @param list<array<string,mixed>> $lines */
    private function save(array $lines): void
    {
        $token = $this->review($lines)->assertOk()->json('token');
        $this->postJson(self::CONFIRM, ['token' => $token, 'confirmed' => true])->assertOk();
    }

    public function test_corrections_are_learned_once_on_confirm_and_reused_across_image_and_text_without_sending_the_memory_to_ai(): void
    {
        $responses = Http::sequence();
        foreach ([[self::WORDS], [['product' => 'Su', 'quantity' => 8], ['product' => 'ctđ', 'supplier' => 'VƯỜN  AN', 'source' => '17 kế trung', 'quantity' => 17]]] as $lines) {
            $responses->push(['choices' => [['message' => ['tool_calls' => [['type' => 'function', 'function' => [
                'name' => 'receipt_create', 'arguments' => json_encode(['lines' => $lines], JSON_THROW_ON_ERROR),
            ]]]]]]]);
        }
        Http::fake(['https://1.1.1.1/v1/chat/completions' => $responses]);
        $initial = $this->post('/reports/ask', ['image' => UploadedFile::fake()->image('example.png', 120, 100)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonMissingPath('fields.lines.0.memory.supplier')->assertJsonPath('fields.lines.0.memory.words.packaging', 'kế trung');
        $ticket = $initial->json('fields.lines.0.memory.ticket');
        $before = Receipt::count();
        $review = $this->review([$this->memoryLine($ticket)])->assertOk()->assertJsonCount(3, 'learning');
        $this->assertSame(0, ReceiptMemory::count());
        $this->assertSame($before, Receipt::count());
        $this->postJson(self::CONFIRM, ['token' => $review->json('token')])->assertUnprocessable();
        $this->assertSame(0, ReceiptMemory::count());
        $payload = ['token' => $review->json('token'), 'confirmed' => true];
        $this->postJson(self::CONFIRM, $payload)->assertOk();
        $this->postJson(self::CONFIRM, $payload)->assertUnprocessable();
        $this->assertSame(3, ReceiptMemory::count());
        $this->assertSame($before + 1, Receipt::count());
        $this->assertStringNotContainsString('Ghi chú không cần nhớ', ReceiptMemory::all()->toJson(JSON_UNESCAPED_UNICODE));
        $p = $this->products['Cà chua đỏ']->id;
        $this->postJson('/reports/ask', ['question' => 'Su 8b, ctđ VƯỜN AN = 17 kế trung', 'intent' => 'receipt_create'])
            ->assertOk()->assertJsonMissingPath('fields.lines.0.memory.product')
            ->assertJsonPath('fields.lines.1.memory.product.id', $p)->assertJsonPath('fields.lines.1.memory.supplier.id', $this->suppliers['Đà Lạt']->id)
            ->assertJsonPath('fields.lines.1.memory.packaging.'.$p.'.id', $this->packagings['Cà chua đỏ|Kết trung']->id)
            ->assertJsonPath('fields.lines.1.quantity', 17)->assertJsonMissingPath('fields.lines.1.default_sale_price');
        $this->getJson(self::LISTING)->assertOk()->assertJsonPath('total', 3);
        Http::assertSentCount(2);
        foreach (Http::recorded() as [$request]) {
            $sent = json_encode($request->data(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            foreach (['Vườn rau Đà Lạt', 'Cà chua đỏ', $ticket] as $private) {
                $this->assertStringNotContainsString($private, $sent);
            }
        }
    }

    public function test_only_the_original_owner_can_use_a_ticket_and_staff_cannot_see_or_erase_it(): void
    {
        $line = $this->memoryLine($this->memory()['ticket']);
        $this->review([['learn' => ['ticket' => 'fiction', 'fields' => ['supplier']]] + $line])->assertUnprocessable();
        $this->review([$this->memoryLine($this->memory()['ticket'], ['cost_price'])])->assertUnprocessable();
        $this->review([['learn' => ['fields' => ['product']]] + $line])->assertUnprocessable();
        $skip = $line;
        unset($skip['learn']);
        $this->save([$skip]);
        $this->assertSame(0, ReceiptMemory::count());
        $this->save([$line]);
        $row = ReceiptMemory::query()->firstOrFail();
        $forget = ['id' => $row->id, 'revision' => 1, 'confirmed' => true];
        $forget['token'] = $this->getJson(self::LISTING)->assertOk()->json('rows.0.forget_token');
        $other = User::factory()->create();
        $other->forceFill(['role' => UserRole::Admin])->save();
        $this->signIn($other->refresh());
        $this->review([$line])->assertUnprocessable();
        $this->getJson(self::LISTING)->assertOk()->assertJsonPath('total', 0);
        $this->postJson(self::FORGET, $forget)->assertUnprocessable();
        $staff = $this->makeWholesale('warehouse');
        $this->signIn($staff);
        $this->getJson(self::LISTING)->assertForbidden();
        $this->postJson(self::FORGET, $forget)->assertForbidden();
        $this->review([$line])->assertForbidden();
        $this->assertArrayNotHasKey('memory', AssistantReceiptMemory::recall($staff, ['lines' => [self::WORDS]])['lines'][0]);
        $this->assertSame(3, ReceiptMemory::count());
        Http::assertNothingSent();
    }

    public function test_newer_choice_replaces_old_one_and_a_stale_preview_or_forget_cannot_override_it(): void
    {
        $line = $this->memoryLine($this->memory()['ticket'], ['supplier']);
        $this->save([$line]);
        $stale = $this->review([$line])->assertOk()->json('token');
        $other = $this->suppliers['Lâm Đồng']->id;
        $this->save([['supplier_id' => $other] + $line]);
        $this->postJson(self::CONFIRM, ['token' => $stale, 'confirmed' => true])->assertUnprocessable();
        $this->assertSame($other, $this->memory()['supplier']['id']);
        $this->assertArrayNotHasKey('supplier', $this->memory(['supplier' => 'Vườn Ân'] + self::WORDS));
        $this->assertSame(1, ReceiptMemory::count());
        $stored = ReceiptMemory::query()->firstOrFail();
        $id = ['id' => $stored->id];
        $this->postJson(self::FORGET, $id + ['revision' => 2])->assertUnprocessable();
        $this->postJson(self::FORGET, $id + ['revision' => 1, 'confirmed' => true])->assertUnprocessable();
        $input = $id + ['revision' => 2, 'confirmed' => true];
        $this->postJson(self::FORGET, $input)->assertUnprocessable();
        $input['token'] = $this->getJson(self::LISTING)->assertOk()->json('rows.0.forget_token');
        $this->postJson(self::FORGET, $input)->assertOk();
        $this->postJson(self::FORGET, $input)->assertUnprocessable();
        $this->assertArrayNotHasKey('supplier', $this->memory());
        $this->assertSame(0, ReceiptMemory::count());
    }

    public function test_forgetting_requires_a_current_owner_preview_even_if_the_supplier_is_renamed(): void
    {
        $this->save([$this->memoryLine($this->memory()['ticket'], ['supplier'])]);
        $read = fn () => $this->getJson(self::LISTING)->assertOk()->json('rows.0');
        $row = $read();
        $input = ['id' => $row['id'], 'revision' => $row['revision'], 'token' => $row['forget_token']];
        $this->postJson(self::FORGET, $input + ['confirmed' => false])->assertUnprocessable();
        $input['confirmed'] = true;
        $this->postJson(self::FORGET, ['token' => 'tampered'] + $input)->assertUnprocessable();
        $this->travel(11)->minutes();
        $this->postJson(self::FORGET, $input)->assertUnprocessable();
        $input['token'] = $read()['forget_token'];
        ReceiptMemory::query()->firstOrFail()->supplier->forceFill(['name' => 'Đã đổi tên'])->save();
        $this->postJson(self::FORGET, $input)->assertUnprocessable();
        $this->assertSame(1, ReceiptMemory::count());
        $input['token'] = $read()['forget_token'];
        $this->postJson(self::FORGET, $input)->assertOk();
        $this->assertSame(0, ReceiptMemory::count());
        Http::assertNothingSent();
    }

    public function test_conflicting_meanings_require_another_choice_and_stale_catalog_entries_are_not_reused(): void
    {
        $line = $this->memoryLine($this->memory()['ticket']);
        $product = $this->products['Cà chua đỏ'];
        $other = $this->packagings['Cà chua đỏ|Kết lớn'];
        $this->save([$line, ['packaging_id' => $other->id] + $line]);
        $this->assertNull($this->memory()['packaging'][$product->id]['id']);
        $this->assertSame(3, ReceiptMemory::count());
        $this->save([$this->memoryLine($this->memory()['ticket'], ['packaging'])]);
        $this->assertSame($line['packaging_id'], $this->memory()['packaging'][$product->id]['id']);
        $this->packagings['Cà chua đỏ|Kết trung']->update(['base_qty' => 9000]);
        $this->assertNull($this->memory()['packaging'][$product->id]['id']);
        $product->update(['is_active' => false]);
        $this->assertNull($this->memory()['product']['id']);
        $this->suppliers['Đà Lạt']->update(['is_active' => false]);
        $this->assertNull($this->memory()['supplier']['id']);
    }

    public function test_unnamed_garden_needs_both_same_vehicle_and_same_variant_and_stores_no_free_text(): void
    {
        $raw = ['product' => 'Su', 'variant' => 'bói', 'note' => 'vườn mới, xe P', 'source' => '10 bịch su bói của vườn mới đi xe P'];
        $this->assertArrayNotHasKey('supplier', $this->memory(['note' => 'vườn mới'] + $raw)['words']);
        $this->assertArrayNotHasKey('supplier', $this->memory(['source' => '10 bịch', 'note' => 'xe P'] + $raw)['words']);
        $this->save([$this->memoryLine($this->memory($raw)['ticket'], ['supplier'])]);
        $this->assertSame($this->suppliers['Đà Lạt']->id, $this->memory($raw)['supplier']['id']);
        $this->assertArrayNotHasKey('supplier', $this->memory(['variant' => 'VIP'] + $raw));
        $this->assertArrayNotHasKey('supplier', $this->memory(['note' => 'vườn mới, xe H'] + $raw));
        $this->assertStringNotContainsString('10 bịch', ReceiptMemory::all()->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_omitted_pack_is_recalled_for_the_same_product_and_garden_only_and_never_for_unreadable_units(): void
    {
        $raw = ['product' => 'Cà chua đỏ', 'supplier' => 'An B', 'quantity' => 30];
        $line = $this->memoryLine($this->memory($raw)['ticket'], ['packaging']);
        $this->save([$line]);
        $this->assertSame($line['packaging_id'], $this->memory(['quantity' => 4] + $raw)['packaging'][$line['product_id']]['id']);
        $this->assertArrayNotHasKey('packaging', $this->memory(['supplier' => 'An C'] + $raw));
        $this->assertArrayNotHasKey('packaging', $this->memory(['unclear' => ['packaging']] + $raw));
        $this->assertArrayNotHasKey('packaging', $this->memory(['packaging' => 'sọt'] + $raw));
        $this->assertArrayNotHasKey('packaging', $this->memory(['supplier' => ''] + $raw)['words']);
    }

    public function test_a_nickname_can_mean_different_gardens_and_a_new_context_must_not_guess(): void
    {
        $one = $this->memoryLine($this->memory()['ticket'], ['supplier']);
        $this->save([$one]);
        $second = ['product' => 'Su', 'variant' => 'tơ'] + self::WORDS;
        $this->assertFalse($this->memory($second)['supplier']['exact']);
        $two = $this->memoryLine($this->memory($second)['ticket'], ['supplier']);
        $two['supplier_id'] = $this->suppliers['Lâm Đồng']->id;
        $this->save([$two]);
        $this->assertSame($one['supplier_id'], $this->memory()['supplier']['id']);
        $this->assertSame($two['supplier_id'], $this->memory($second)['supplier']['id']);
        $this->assertNull($this->memory(['variant' => 'bình'] + $second)['supplier']['id']);
    }
}
