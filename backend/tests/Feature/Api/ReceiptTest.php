<?php

namespace Tests\Feature\Api;

use App\Enums\ReceiptStatus;
use App\Enums\UserRole;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\Stall;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ReceiptTest extends MarketTestCase
{
    private Receipt $receipt;

    protected function setUp(): void
    {
        parent::setUp();

        $this->receipt = $this->makeReceipt($this->stall, 'PN-081226-03', [
            ['Su su', 'Bịch 10 kg', 50],
            ['Cà tím', 'Thùng 20 kg', 30],
            ['Bắp cải', 'Ký', 400],
        ]);
    }

    /**
     * @param  array<string, array{0: int|float, 1: int}>  $rows  Tên sản phẩm => [thực nhận, giá bán mặc định]
     * @return array<int, array<string, mixed>>
     */
    private function lines(array $rows): array
    {
        $lines = [];

        foreach ($this->receipt->lines()->with('product')->get() as $line) {
            if (isset($rows[$line->product->name])) {
                [$qty, $price] = $rows[$line->product->name];
                $lines[] = ['line_id' => $line->id, 'received_qty' => $qty, 'default_sale_price' => $price];
            }
        }

        return $lines;
    }

    public function test_waiting_receipt_shows_under_todo_and_counts_on_the_badge(): void
    {
        $this->getJson('/api/v1/receipts?tab=todo')
            ->assertOk()
            ->assertJsonPath('counts.todo', 1)
            ->assertJsonPath('data.0.code', 'PN-081226-03')
            ->assertJsonPath('data.0.app_state', 'needs_receive')
            ->assertJsonPath('data.0.lines_count', 3);

        $this->getJson('/api/v1/me/badges')->assertOk()->assertJsonPath('receipts_todo', 1);

        // Gợi ý giá bán mặc định lấy từ lô gần nhất cùng sản phẩm, cùng quy cách.
        $this->getJson('/api/v1/receipts/'.$this->receipt->id)
            ->assertOk()
            ->assertJsonPath('data.lines.0.suggested_default_sale_price', 95000);
    }

    public function test_receiving_short_creates_lots_caps_over_delivery_and_waits_for_the_wholesaler(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => UserRole::Admin])->save();

        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', [
            'lines' => $this->lines(['Su su' => [55, 95000], 'Cà tím' => [30, 340000], 'Bắp cải' => [380, 12000]]),
        ])->assertOk()
            ->assertJsonPath('data.status', 'short')
            ->assertJsonPath('data.status_label', 'Cần nhập giá báo')
            ->assertJsonPath('data.app_state', 'needs_bao_price')
            ->assertJsonPath('data.short_lines_count', 1)
            ->assertJsonPath('data.bao_missing_count', 3)
            ->assertJsonPath('data.lines.0.received_qty', 50)
            ->assertJsonPath('data.lines.2.short_qty', 20)
            // Nhận 13:42 ngày 08/12 thì hạn giá báo là hết ngày 10/12.
            ->assertJsonPath('data.bao_price_due_at', '2026-12-10T23:59:59+07:00');

        $lots = Lot::query()->where('receipt_id', $this->receipt->id)->get()->keyBy('product_id');
        $this->assertSame(500000, $lots[$this->products['Su su']->id]->remaining_qty);
        $this->assertSame(600000, $lots[$this->products['Cà tím']->id]->remaining_qty);
        $this->assertSame(380000, $lots[$this->products['Bắp cải']->id]->remaining_qty);

        // Tồn bán được tăng ngay, đầu mối nhận thông báo thiếu hàng.
        $this->getJson('/api/v1/sell/products')->assertOk()->assertJsonPath('data.0.lots_count', 2);
        $this->assertSame('receipt.short', $admin->notifications()->firstOrFail()->data['kind']);

        // Sạp không nhận lại lần hai.
        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', [
            'lines' => $this->lines(['Su su' => [50, 95000], 'Cà tím' => [30, 340000], 'Bắp cải' => [400, 12000]]),
        ])->assertStatus(409)->assertJsonPath('code', 'RECEIPT_NOT_WAITING');
    }

    public function test_every_line_must_be_checked_and_goods_that_did_not_arrive_make_no_lot(): void
    {
        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', [
            'lines' => $this->lines(['Su su' => [50, 95000], 'Cà tím' => [30, 340000]]),
        ])->assertStatus(422)->assertJsonPath('code', 'RECEIPT_LINES_INCOMPLETE');

        $this->assertSame(0, Lot::query()->where('receipt_id', $this->receipt->id)->count());

        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', [
            'lines' => $this->lines(['Su su' => [50, 95000], 'Cà tím' => [0, 340000], 'Bắp cải' => [400, 12000]]),
        ])->assertOk()->assertJsonPath('data.status', 'short');

        $this->assertSame(2, Lot::query()->where('receipt_id', $this->receipt->id)->count());
    }

    public function test_bao_prices_can_be_saved_until_the_wholesaler_locks_them(): void
    {
        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', [
            'lines' => $this->lines(['Su su' => [50, 95000], 'Cà tím' => [30, 340000], 'Bắp cải' => [400, 12000]]),
        ])->assertOk()->assertJsonPath('data.status', 'received');

        $lines = $this->getJson('/api/v1/receipts/'.$this->receipt->id.'/bao-prices')->assertOk()->json('data.lines');
        $byName = collect($lines)->keyBy('product_name');

        $this->putJson('/api/v1/receipts/'.$this->receipt->id.'/bao-prices', [
            'lines' => [
                ['line_id' => $byName['Su su']['id'], 'bao_price' => 80000],
                ['line_id' => $byName['Cà tím']['id'], 'bao_price' => 300000],
            ],
        ])->assertOk()
            ->assertJsonPath('data.bao_missing_count', 1)
            ->assertJsonPath('data.app_state', 'needs_bao_price');

        // Đầu mối chốt dòng Su su: sạp không sửa được nữa, các dòng khác vẫn nhập được.
        Lot::query()->whereKey($byName['Su su']['lot_id'])->update(['cost_price' => 60000]);

        $this->putJson('/api/v1/receipts/'.$this->receipt->id.'/bao-prices', [
            'lines' => [['line_id' => $byName['Su su']['id'], 'bao_price' => 78000]],
        ])->assertStatus(409)->assertJsonPath('code', 'BAO_PRICE_LOCKED');

        $this->putJson('/api/v1/receipts/'.$this->receipt->id.'/bao-prices', [
            'lines' => [['line_id' => $byName['Bắp cải']['id'], 'bao_price' => 9500]],
        ])->assertOk()
            ->assertJsonPath('data.bao_missing_count', 0)
            ->assertJsonPath('data.app_state', 'done');

        $this->getJson('/api/v1/receipts?tab=todo')->assertOk()->assertJsonPath('counts.todo', 0)->assertJsonPath('counts.done', 1);
    }

    public function test_bao_price_screen_shows_sold_quantity_and_average_price(): void
    {
        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', [
            'lines' => $this->lines(['Su su' => [50, 95000], 'Cà tím' => [30, 340000], 'Bắp cải' => [400, 12000]]),
        ])->assertOk();

        $lot = Lot::query()->where('receipt_id', $this->receipt->id)->where('product_id', $this->products['Su su']->id)->firstOrFail();

        $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => 8 * 92000,
            'lines' => [['lot_id' => $lot->id, 'quantity' => 8, 'unit_price' => 92000]],
        ])->assertCreated();

        $line = collect($this->getJson('/api/v1/receipts/'.$this->receipt->id.'/bao-prices')->assertOk()->json('data.lines'))
            ->firstWhere('product_name', 'Su su');

        $this->assertSame(8, $line['stats']['sold_units']);
        $this->assertSame(92000, $line['stats']['avg_sale_price']);
        $this->assertNull($line['stats']['profit']);
    }

    public function test_a_stall_cannot_see_or_receive_another_stalls_receipt(): void
    {
        $other = Stall::create(['code' => 'A2', 'name' => 'Sạp A2']);
        $foreign = $this->makeReceipt($other, 'PN-081226-09', [['Su su', 'Bịch 10 kg', 10]]);

        $this->getJson('/api/v1/receipts/'.$foreign->id)->assertNotFound();
        $this->postJson('/api/v1/receipts/'.$foreign->id.'/receive', [
            'lines' => [['line_id' => $foreign->lines()->firstOrFail()->id, 'received_qty' => 10, 'default_sale_price' => 95000]],
        ])->assertNotFound();
    }

    public function test_photos_can_be_attached_to_a_line_and_removed(): void
    {
        Storage::fake('local');
        $line = $this->receipt->lines()->firstOrFail();

        $media = $this->post('/api/v1/receipts/'.$this->receipt->id.'/lines/'.$line->id.'/media', [
            'file' => UploadedFile::fake()->image('su-su.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.type', 'image')->json('data');

        $this->getJson('/api/v1/receipts/'.$this->receipt->id)->assertOk()->assertJsonCount(1, 'data.lines.0.media');
        $this->get($media['url'])->assertOk();

        $this->post('/api/v1/receipts/'.$this->receipt->id.'/lines/'.$line->id.'/media', [
            'file' => UploadedFile::fake()->create('ghi-chu.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->deleteJson('/api/v1/receipt-media/'.$media['id'])->assertOk();
        $this->getJson('/api/v1/receipts/'.$this->receipt->id)->assertOk()->assertJsonCount(0, 'data.lines.0.media');
    }

    public function test_draft_and_cancelled_receipts_are_hidden_from_the_stall(): void
    {
        $draft = $this->makeReceipt($this->stall, 'PN-081226-04', [['Su su', 'Bịch 10 kg', 10]]);
        $draft->forceFill(['status' => ReceiptStatus::Draft, 'sent_at' => null])->save();
        $cancelled = $this->makeReceipt($this->stall, 'PN-081226-05', [['Su su', 'Bịch 10 kg', 10]]);
        $cancelled->forceFill(['status' => ReceiptStatus::Cancelled])->save();

        foreach (['todo', 'done'] as $tab) {
            $list = $this->getJson('/api/v1/receipts?tab='.$tab)->assertOk()
                ->assertJsonPath('counts.todo', 1)
                ->assertJsonPath('counts.done', 0)
                ->json('data');

            $this->assertNotContains($draft->id, array_column($list, 'id'));
            $this->assertNotContains($cancelled->id, array_column($list, 'id'));
        }

        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('badges.receipts_todo', 1);

        // Phiếu nháp coi như chưa tồn tại với sạp.
        $this->getJson('/api/v1/receipts/'.$draft->id)
            ->assertNotFound()->assertJsonPath('code', 'RECEIPT_NOT_FOUND');
        $this->postJson('/api/v1/receipts/'.$draft->id.'/receive', [
            'lines' => [['line_id' => $draft->lines()->firstOrFail()->id, 'received_qty' => 10, 'default_sale_price' => 95000]],
        ])->assertNotFound()->assertJsonPath('code', 'RECEIPT_NOT_FOUND');
        $this->putJson('/api/v1/receipts/'.$draft->id.'/bao-prices', [
            'lines' => [['line_id' => $draft->lines()->firstOrFail()->id, 'bao_price' => 80000]],
        ])->assertNotFound()->assertJsonPath('code', 'RECEIPT_NOT_FOUND');

        // Phiếu đã hủy: sạp mở lại từ thông báo cũ thì được báo rõ là đã hủy.
        $this->getJson('/api/v1/receipts/'.$cancelled->id)
            ->assertStatus(410)->assertJsonPath('code', 'RECEIPT_CANCELLED');
        $this->getJson('/api/v1/receipts/'.$cancelled->id.'/bao-prices')
            ->assertStatus(410)->assertJsonPath('code', 'RECEIPT_CANCELLED');
        $this->postJson('/api/v1/receipts/'.$cancelled->id.'/receive', [
            'lines' => [['line_id' => $cancelled->lines()->firstOrFail()->id, 'received_qty' => 10, 'default_sale_price' => 95000]],
        ])->assertJsonPath('code', 'RECEIPT_CANCELLED');

        $this->assertSame(0, Lot::query()->whereIn('receipt_id', [$draft->id, $cancelled->id])->count());
    }

    public function test_receiving_is_refused_when_the_wholesaler_changed_the_receipt_meanwhile(): void
    {
        $revision = $this->getJson('/api/v1/receipts/'.$this->receipt->id)->assertOk()->json('data.revision');
        $this->assertSame(0, $revision);

        // Đầu mối sửa phiếu trong lúc sạp đang kiểm hàng.
        $this->receipt->forceFill(['revision' => 1])->save();

        $payload = ['lines' => $this->lines(['Su su' => [50, 95000], 'Cà tím' => [30, 340000], 'Bắp cải' => [400, 12000]])];

        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', $payload + ['revision' => $revision])
            ->assertStatus(409)
            ->assertJsonPath('code', 'RECEIPT_CHANGED')
            ->assertJsonPath('meta.revision', 1);

        $this->assertSame(0, Lot::query()->where('receipt_id', $this->receipt->id)->count());
        $this->assertSame('waiting', $this->receipt->refresh()->status->value);

        // Sạp tải lại phiếu, gửi đúng phiên bản mới thì nhận được.
        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', $payload + ['revision' => 1])
            ->assertOk()
            ->assertJsonPath('data.status', 'received');

        $this->assertSame(3, Lot::query()->where('receipt_id', $this->receipt->id)->count());
    }
}
