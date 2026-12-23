<?php

namespace Tests\Feature\Api;

use App\Enums\ReceiptStatus;
use App\Enums\UserRole;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\Stall;
use App\Models\Supplier;
use App\Models\User;
use App\Support\MarketSettings;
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

        // Thương lái không nhập giá bán thì phiếu không có giá, kể cả khi vựa đã có lô su su giá 95.000.
        $this->getJson('/api/v1/receipts/'.$this->receipt->id)
            ->assertOk()
            ->assertJsonPath('data.lines.0.default_sale_price', null)
            ->assertJsonMissingPath('data.lines.0.suggested_default_sale_price');
    }

    public function test_default_sale_price_is_optional_when_receiving(): void
    {
        // Thương lái nhập sẵn giá cho bắp cải, hai dòng còn lại để trống.
        $this->receipt->lines()->where('product_id', $this->products['Bắp cải']->id)->update(['default_sale_price' => 12000]);

        $lines = $this->lines(['Su su' => [50, 98000], 'Cà tím' => [30, 0], 'Bắp cải' => [400, 0]]);
        unset($lines[1]['default_sale_price']);
        $lines[2]['default_sale_price'] = null;

        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', ['lines' => $lines])
            ->assertOk()
            ->assertJsonPath('data.status', 'received');

        $lots = Lot::query()->where('receipt_id', $this->receipt->id)->get()->keyBy('product_id');
        // Vựa gõ giá thì lấy giá vựa; không gõ thì giữ giá thương lái, không có thì lô chưa có giá.
        $this->assertSame(98000, $lots[$this->products['Su su']->id]->default_sale_price);
        $this->assertNull($lots[$this->products['Cà tím']->id]->default_sale_price);
        $this->assertSame(12000, $lots[$this->products['Bắp cải']->id]->default_sale_price);

        // Lô chưa có giá vẫn bán được, giá gợi ý trống để vựa nhập tay.
        $lot = collect($this->getJson('/api/v1/sell/products/'.$this->products['Cà tím']->id)->json('lots'))
            ->firstWhere('id', $lots[$this->products['Cà tím']->id]->id);
        $this->assertNull($lot['default_sale_price']);
        $this->assertNull($lot['sale_options'][0]['suggested_price']);
    }

    public function test_receiving_short_creates_lots_caps_over_delivery_and_waits_for_the_wholesaler(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => UserRole::Admin])->save();

        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', [
            'lines' => $this->lines(['Su su' => [55, 95000], 'Cà tím' => [30, 340000], 'Bắp cải' => [380, 12000]]),
        ])->assertOk()
            ->assertJsonPath('data.status', 'short')
            ->assertJsonPath('data.status_label', 'Cần về giá cho lái')
            ->assertJsonPath('data.app_state', 'needs_bao_price')
            ->assertJsonPath('data.short_lines_count', 1)
            ->assertJsonPath('data.bao_missing_count', 3)
            ->assertJsonPath('data.lines.0.received_qty', 50)
            // Su su về 55 trên phiếu 50: kho tính 50, 5 bịch dư chờ thương lái lập phiếu.
            ->assertJsonPath('data.lines.0.over_qty', 5)
            ->assertJsonPath('data.lines.0.over_state', 'pending')
            ->assertJsonPath('data.over_lines_count', 1)
            ->assertJsonPath('data.lines.1.over_qty', 0)
            ->assertJsonPath('data.lines.1.over_state', null)
            ->assertJsonPath('data.lines.2.short_qty', 20)
            // Nhận 13:42 ngày 08/12 thì hạn giá cho lái là hết ngày 10/12.
            ->assertJsonPath('data.bao_price_due_at', '2026-12-10T23:59:59+07:00');

        $lots = Lot::query()->where('receipt_id', $this->receipt->id)->get()->keyBy('product_id');
        $this->assertSame(500000, $lots[$this->products['Su su']->id]->remaining_qty);
        $this->assertSame(600000, $lots[$this->products['Cà tím']->id]->remaining_qty);
        $this->assertSame(380000, $lots[$this->products['Bắp cải']->id]->remaining_qty);

        // Tồn bán được tăng ngay, thương lái nhận thông báo thiếu hàng.
        $this->getJson('/api/v1/sell/products')->assertOk()->assertJsonPath('data.0.lots_count', 2);
        $this->assertSame('receipt.short', $admin->notifications()->firstOrFail()->data['kind']);

        // Vựa không nhận lại lần hai.
        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', [
            'lines' => $this->lines(['Su su' => [50, 95000], 'Cà tím' => [30, 340000], 'Bắp cải' => [400, 12000]]),
        ])->assertStatus(409)->assertJsonPath('code', 'RECEIPT_NOT_WAITING');
    }

    public function test_short_line_keeps_the_stall_note_and_the_wholesaler_sees_it(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => UserRole::Admin])->save();

        $lines = $this->lines(['Su su' => [50, 95000], 'Cà tím' => [28, 340000], 'Bắp cải' => [400, 12000]]);
        $lines[1]['note'] = 'Xe giao thiếu 2 thùng, tài xế đã ký';

        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', ['lines' => $lines])
            ->assertOk()
            ->assertJsonPath('data.status', 'short')
            ->assertJsonPath('data.lines.0.stall_note', null)
            ->assertJsonPath('data.lines.1.stall_note', 'Xe giao thiếu 2 thùng, tài xế đã ký');

        $this->getJson('/api/v1/receipts/'.$this->receipt->id)
            ->assertOk()
            ->assertJsonPath('data.lines.1.stall_note', 'Xe giao thiếu 2 thùng, tài xế đã ký');

        $this->assertSame(
            'PN-081226-03, Sạp A1: thiếu 1 trên 3 dòng, chờ xác nhận. Ghi chú của vựa: Cà tím: Xe giao thiếu 2 thùng, tài xế đã ký.',
            $admin->notifications()->firstOrFail()->data['body'],
        );
    }

    public function test_full_lines_can_carry_a_note_too(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => UserRole::Admin])->save();

        $lines = $this->lines(['Su su' => [50, 95000], 'Cà tím' => [28, 340000], 'Bắp cải' => [400, 12000]]);
        $lines[0]['note'] = 'Hàng hơi non';
        $lines[1]['note'] = 'Thiếu 2 thùng';

        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', ['lines' => $lines])
            ->assertOk()
            ->assertJsonPath('data.lines.0.received_qty', 50)
            ->assertJsonPath('data.lines.0.stall_note', 'Hàng hơi non')
            ->assertJsonPath('data.lines.2.stall_note', null);

        // Dòng thiếu đứng trước dòng đủ.
        $this->assertStringEndsWith(
            'Ghi chú của vựa: Cà tím: Thiếu 2 thùng; Su su: Hàng hơi non.',
            $admin->notifications()->firstOrFail()->data['body'],
        );
    }

    public function test_note_on_a_receipt_received_in_full_reaches_the_wholesaler(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => UserRole::Admin])->save();
        $supplier = Supplier::create(['code' => 'NCC-001', 'name' => 'Vườn rau Đà Lạt']);
        $this->receipt->lines()->where('product_id', $this->products['Su su']->id)->update(['supplier_id' => $supplier->id]);

        $lines = $this->lines(['Su su' => [50, 95000], 'Cà tím' => [30, 340000], 'Bắp cải' => [400, 12000]]);
        $lines[0]['note'] = 'Hàng hơi non';

        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', ['lines' => $lines])
            ->assertOk()
            ->assertJsonPath('data.status', 'received');

        $this->assertSame(
            'PN-081226-03, Sạp A1: nhận đủ 3 dòng. Ghi chú của vựa: Su su (Vườn rau Đà Lạt): Hàng hơi non.',
            $admin->notifications()->firstOrFail()->data['body'],
        );
    }

    public function test_stall_writes_a_note_for_the_whole_receipt_when_receiving(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => UserRole::Admin])->save();
        $this->receipt->forceFill(['note' => 'Hàng về khoảng 21 giờ'])->save();
        $url = '/api/v1/receipts/'.$this->receipt->id;
        $lines = $this->lines(['Su su' => [50, 95000], 'Cà tím' => [28, 340000], 'Bắp cải' => [400, 12000]]);
        $lines[1]['note'] = 'Thiếu 2 thùng';

        $this->getJson($url)->assertOk()->assertJsonPath('data.receive_note', null);
        $this->postJson($url.'/receive', ['lines' => $lines, 'note' => str_repeat('a', 501)])
            ->assertStatus(422);

        // Ghi chú của vựa nằm ở trường riêng, ghi chú của thương lái còn nguyên.
        $this->postJson($url.'/receive', ['lines' => $lines, 'note' => '  Xe tới trễ 1 tiếng '])
            ->assertOk()
            ->assertJsonPath('data.note', 'Hàng về khoảng 21 giờ')
            ->assertJsonPath('data.receive_note', 'Xe tới trễ 1 tiếng');
        $this->getJson($url)->assertOk()->assertJsonPath('data.receive_note', 'Xe tới trễ 1 tiếng');

        $this->assertSame('Xe tới trễ 1 tiếng', $this->receipt->refresh()->receive_note);
        $this->assertSame(
            'PN-081226-03, Sạp A1: thiếu 1 trên 3 dòng, chờ xác nhận. Ghi chú của vựa: Xe tới trễ 1 tiếng; Cà tím: Thiếu 2 thùng.',
            $admin->notifications()->firstOrFail()->data['body'],
        );
    }

    public function test_blank_receive_note_is_stored_as_nothing(): void
    {
        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', [
            'lines' => $this->lines(['Su su' => [50, 95000], 'Cà tím' => [30, 340000], 'Bắp cải' => [400, 12000]]),
            'note' => '   ',
        ])->assertOk()->assertJsonPath('data.receive_note', null);
    }

    public function test_wholesaler_line_note_reaches_the_stall_and_stays_apart_from_the_stall_note(): void
    {
        $this->receipt->forceFill(['note' => 'Hàng về khoảng 21 giờ'])->save();
        $this->receipt->lines()->where('product_id', $this->products['Cà tím']->id)->update(['note' => 'Hàng loại 1, để riêng cho khách quen']);

        // Vựa thấy ghi chú của phiếu và ghi chú từng dòng ngay khi phiếu còn chờ nhận.
        $this->getJson('/api/v1/receipts/'.$this->receipt->id)
            ->assertOk()
            ->assertJsonPath('data.note', 'Hàng về khoảng 21 giờ')
            ->assertJsonPath('data.lines.0.note', null)
            ->assertJsonPath('data.lines.1.note', 'Hàng loại 1, để riêng cho khách quen')
            ->assertJsonPath('data.lines.1.stall_note', null);

        $lines = $this->lines(['Su su' => [50, 95000], 'Cà tím' => [28, 340000], 'Bắp cải' => [400, 12000]]);
        $lines[1]['note'] = 'Xe giao thiếu 2 thùng';

        // Ghi chú nhận thiếu của vựa nằm ở trường riêng, ghi chú của thương lái còn nguyên.
        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', ['lines' => $lines])
            ->assertOk()
            ->assertJsonPath('data.note', 'Hàng về khoảng 21 giờ')
            ->assertJsonPath('data.lines.1.note', 'Hàng loại 1, để riêng cho khách quen')
            ->assertJsonPath('data.lines.1.stall_note', 'Xe giao thiếu 2 thùng');

        $line = $this->receipt->lines()->where('product_id', $this->products['Cà tím']->id)->firstOrFail();
        $this->assertSame('Hàng loại 1, để riêng cho khách quen', $line->note);
        $this->assertSame('Xe giao thiếu 2 thùng', $line->stall_note);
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

        // Thương lái chốt dòng Su su: vựa không sửa được nữa, các dòng khác vẫn nhập được.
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

    public function test_video_size_limit_follows_the_crm_setting(): void
    {
        Storage::fake('local');
        $url = '/api/v1/receipts/'.$this->receipt->id.'/lines/'.$this->receipt->lines()->firstOrFail()->id.'/media';
        $video = fn (int $mb) => ['file' => UploadedFile::fake()->create('kiem-hang.mp4', $mb * 1024, 'video/mp4')];

        // Chưa sửa Cài đặt thì giới hạn là 200 MB.
        $this->post($url, $video(201), ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'MEDIA_TOO_LARGE')
            ->assertJsonPath('message', 'Video tối đa 200 MB.')
            ->assertJsonPath('meta.max_mb', 200);

        // Thương lái hạ xuống 50 MB ở trang Cài đặt: video 60 MB bị từ chối, 40 MB thì nhận.
        MarketSettings::put(['video_max_mb' => 50]);

        $this->post($url, $video(60), ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Video tối đa 50 MB.')
            ->assertJsonPath('meta.max_mb', 50);
        $this->post($url, $video(40), ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.type', 'video');

        // Ảnh không theo ô cài đặt này, vẫn tối đa 15 MB.
        $this->post($url, ['file' => UploadedFile::fake()->create('su-su.jpg', 16 * 1024, 'image/jpeg')], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Ảnh tối đa 15 MB.');
    }

    public function test_a_line_takes_many_photos_but_only_one_video(): void
    {
        Storage::fake('local');
        [$first, $second] = $this->receipt->lines()->orderBy('id')->get()->all();
        $url = fn ($line) => '/api/v1/receipts/'.$this->receipt->id.'/lines/'.$line->id.'/media';
        $video = fn () => ['file' => UploadedFile::fake()->create('kiem-hang.mp4', 1024, 'video/mp4')];
        $photo = fn () => ['file' => UploadedFile::fake()->image('su-su.jpg')];

        $kept = $this->post($url($first), $video(), ['Accept' => 'application/json'])->assertCreated()->json('data');

        $this->post($url($first), $video(), ['Accept' => 'application/json'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'MEDIA_VIDEO_LIMIT');

        // Ảnh thì được nhiều tấm, và dòng khác vẫn tải video của nó được.
        $this->post($url($first), $photo(), ['Accept' => 'application/json'])->assertCreated();
        $this->post($url($first), $photo(), ['Accept' => 'application/json'])->assertCreated();
        $this->post($url($second), $video(), ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame(1, $first->media()->where('type', 'video')->count());
        $this->assertSame(2, $first->media()->where('type', 'image')->count());

        // Xóa video cũ thì tải video khác được.
        $this->deleteJson('/api/v1/receipt-media/'.$kept['id'])->assertOk();
        $this->post($url($first), $video(), ['Accept' => 'application/json'])->assertCreated();
    }

    public function test_a_line_stops_taking_photos_at_the_configured_limit(): void
    {
        Storage::fake('local');
        config(['market.media.max_images_per_line' => 2]);
        $line = $this->receipt->lines()->orderBy('id')->firstOrFail();
        $url = '/api/v1/receipts/'.$this->receipt->id.'/lines/'.$line->id.'/media';
        $photo = fn () => ['file' => UploadedFile::fake()->image('su-su.jpg')];

        $kept = $this->post($url, $photo(), ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->post($url, $photo(), ['Accept' => 'application/json'])->assertCreated();

        $this->post($url, $photo(), ['Accept' => 'application/json'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'MEDIA_IMAGE_LIMIT')
            ->assertJsonPath('meta.max_images', 2);
        $this->assertSame(2, $line->media()->count());

        // Video không tính vào số ảnh; xóa bớt ảnh thì thêm được ảnh mới.
        $this->post($url, ['file' => UploadedFile::fake()->create('kiem-hang.mp4', 1024, 'video/mp4')], ['Accept' => 'application/json'])->assertCreated();
        $this->deleteJson('/api/v1/receipt-media/'.$kept['id'])->assertOk();
        $this->post($url, $photo(), ['Accept' => 'application/json'])->assertCreated();
    }

    public function test_uploads_are_rate_limited_per_account(): void
    {
        Storage::fake('local');
        config(['market.media.max_images_per_line' => 100]);
        $url = '/api/v1/receipts/'.$this->receipt->id.'/lines/'.$this->receipt->lines()->firstOrFail()->id.'/media';
        $photo = fn () => ['file' => UploadedFile::fake()->image('su-su.jpg', 10, 10)];

        for ($i = 0; $i < 30; $i++) {
            $this->post($url, $photo(), ['Accept' => 'application/json'])->assertCreated();
        }

        $this->post($url, $photo(), ['Accept' => 'application/json'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS');

        // Các lệnh khác của app không bị chặn theo giới hạn tải tệp; giới hạn chung tính theo tài khoản.
        $this->getJson('/api/v1/receipts/'.$this->receipt->id)->assertOk()->assertHeader('X-RateLimit-Limit', '600');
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

        // Phiếu nháp coi như chưa tồn tại với vựa.
        $this->getJson('/api/v1/receipts/'.$draft->id)
            ->assertNotFound()->assertJsonPath('code', 'RECEIPT_NOT_FOUND');
        $this->postJson('/api/v1/receipts/'.$draft->id.'/receive', [
            'lines' => [['line_id' => $draft->lines()->firstOrFail()->id, 'received_qty' => 10, 'default_sale_price' => 95000]],
        ])->assertNotFound()->assertJsonPath('code', 'RECEIPT_NOT_FOUND');
        $this->putJson('/api/v1/receipts/'.$draft->id.'/bao-prices', [
            'lines' => [['line_id' => $draft->lines()->firstOrFail()->id, 'bao_price' => 80000]],
        ])->assertNotFound()->assertJsonPath('code', 'RECEIPT_NOT_FOUND');

        // Phiếu đã hủy: vựa mở lại từ thông báo cũ thì được báo rõ là đã hủy.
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

        // Thương lái sửa phiếu trong lúc vựa đang kiểm hàng.
        $this->receipt->forceFill(['revision' => 1])->save();

        $payload = ['lines' => $this->lines(['Su su' => [50, 95000], 'Cà tím' => [30, 340000], 'Bắp cải' => [400, 12000]])];

        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', $payload + ['revision' => $revision])
            ->assertStatus(409)
            ->assertJsonPath('code', 'RECEIPT_CHANGED')
            ->assertJsonPath('meta.revision', 1);

        $this->assertSame(0, Lot::query()->where('receipt_id', $this->receipt->id)->count());
        $this->assertSame('waiting', $this->receipt->refresh()->status->value);

        // Vựa tải lại phiếu, gửi đúng phiên bản mới thì nhận được.
        $this->postJson('/api/v1/receipts/'.$this->receipt->id.'/receive', $payload + ['revision' => 1])
            ->assertOk()
            ->assertJsonPath('data.status', 'received');

        $this->assertSame(3, Lot::query()->where('receipt_id', $this->receipt->id)->count());
    }
}
