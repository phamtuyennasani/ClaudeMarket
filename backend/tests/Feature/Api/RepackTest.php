<?php

namespace Tests\Feature\Api;

use App\Models\Lot;
use App\Models\ProductPackaging;
use App\Models\Shift;
use App\Models\Stall;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;

/** Phân lại hàng: lô thùng để vài ngày có trái hư, bỏ phần hư rồi đóng phần còn lại thành bịch cho riêng lô đó. */
class RepackTest extends MarketTestCase
{
    private Lot $lot;

    private Lot $other;

    protected function setUp(): void
    {
        parent::setUp();

        // Hai lô cùng sản phẩm "Cà tím thùng", chỉ có quy cách Thùng 20 kg như danh mục thật.
        $this->makeProduct('Cà tím thùng', 'kg', ['Thùng 20 kg' => ['thùng', 20]]);
        $this->lot = $this->makeLot($this->stall, 'Cà tím thùng', 'Thùng 20 kg', 8, 340000, '2026-12-06 05:00', 295000);
        $this->other = $this->makeLot($this->stall, 'Cà tím thùng', 'Thùng 20 kg', 20, 350000, '2026-12-08 05:00', 300000);
    }

    /** @param  array<string, mixed>  $body */
    private function repack(array $body, ?Lot $lot = null): TestResponse
    {
        return $this->postJson('/api/v1/lots/'.($lot ?? $this->lot)->id.'/repack', $body);
    }

    /** @return array<string, mixed> */
    private static function bags(float $kg = 5, int $price = 90000): array
    {
        return ['unit_name' => 'bịch', 'base_qty' => $kg, 'sale_price' => $price];
    }

    /** @param  array<string, mixed>  $line */
    private function sell(array $line): TestResponse
    {
        return $this->postJson('/api/v1/sales', ['customer_id' => null, 'cash_given' => 10000000, 'lines' => [$line]]);
    }

    /** @return array<int, array<string, mixed>> */
    private function saleOptions(Lot $lot): array
    {
        $lots = $this->getJson('/api/v1/sell/products/'.$lot->product_id)->assertOk()->json('lots');

        return collect($lots)->firstWhere('id', $lot->id)['sale_options'];
    }

    public function test_only_the_repacked_lot_gets_the_new_packaging(): void
    {
        $this->repack(['spoiled_qty' => 10, 'note' => 'Lựa bỏ trái hư', 'packaging' => self::bags()])->assertCreated()
            ->assertJsonPath('data.remaining_qty', 150)
            ->assertJsonPath('data.shrink_qty', 10)
            ->assertJsonPath('data.sale_packaging.label', 'Bịch 5 kg')
            ->assertJsonPath('data.sale_packaging.sale_price', 90000)
            ->assertJsonPath('data.sale_packaging.remaining_units', 30)
            ->assertJsonPath('data.repacks.0.spoiled_qty', 10)
            ->assertJsonPath('data.repacks.0.user', 'Trần Thị Mai')
            // Quy cách nhập, số nhận và giá cho lái của lô giữ nguyên.
            ->assertJsonPath('data.packaging.label', 'Thùng 20 kg')
            ->assertJsonPath('data.net_received_units', 8)
            ->assertJsonPath('data.bao_price', 295000);

        $options = $this->saleOptions($this->lot);
        $this->assertSame(['Bịch 5 kg', 'Thùng 20 kg', 'kg'], array_column($options, 'label'));
        $this->assertSame([true, false, false], array_column($options, 'is_default'));
        $this->assertSame([90000, 340000, 17000], array_column($options, 'suggested_price'));
        $this->assertSame(['Thùng 20 kg', 'kg'], array_column($this->saleOptions($this->other), 'label'));

        // Danh mục sản phẩm không có thêm quy cách; phiếu nhập sau này cũng không thấy.
        $this->assertSame(['Thùng 20 kg'], $this->products['Cà tím thùng']->packagings()->pluck('label')->all());
        $this->assertDatabaseHas('activity_logs', ['action' => 'lot.repacked', 'before_text' => '160 kg, bán theo thùng',
            'after_text' => '150 kg, bỏ hư 10 kg, phân hết sang Bịch 5 kg, giá 90.000đ một bịch. Lý do: Lựa bỏ trái hư']);
    }

    public function test_the_new_packaging_sells_from_its_own_lot_only(): void
    {
        $this->repack(['packaging' => self::bags()])->assertCreated();
        $bag = ProductPackaging::query()->where('lot_id', $this->lot->id)->sole();

        $this->sell(['lot_id' => $this->lot->id, 'packaging_id' => $bag->id, 'quantity' => 4, 'unit_price' => 90000])
            ->assertCreated()
            ->assertJsonPath('data.total_amount', 360000)
            ->assertJsonPath('data.lines.0.packaging_label', 'Bịch 5 kg')
            ->assertJsonPath('data.lines.0.base_qty', 20);
        $this->assertSame(140000, $this->lot->refresh()->remaining_qty);

        $this->sell(['lot_id' => $this->other->id, 'packaging_id' => $bag->id, 'quantity' => 1, 'unit_price' => 90000])
            ->assertStatus(422)->assertJsonPath('code', 'PACKAGING_INVALID');

        // Khách trả lại 1 bịch thì lô cộng lại 5 kg.
        $sale = $this->getJson('/api/v1/sales')->json('data.0.id');
        $line = $this->getJson('/api/v1/sales/'.$sale)->json('data.lines.0.id');
        $this->postJson('/api/v1/sales/'.$sale.'/returns', ['lines' => [['sale_line_id' => $line, 'quantity' => 1]]])->assertCreated();
        $this->assertSame(145000, $this->lot->refresh()->remaining_qty);
    }

    public function test_stock_and_sell_lists_show_the_packaging_on_sale(): void
    {
        $this->other->update(['remaining_qty' => 0]);
        $this->repack(['spoiled_qty' => 12, 'note' => 'Dập', 'packaging' => self::bags(5, 85000)])->assertCreated();

        foreach (['/api/v1/sell/products', '/api/v1/stock'] as $url) {
            $row = collect($this->getJson($url)->assertOk()->json('data'))->firstWhere('id', $this->lot->product_id);
            $this->assertSame([29.6, 'bịch', 85000, 'bịch'], [$row['remaining_units'], $row['unit_name'], $row['default_sale_price'], $row['price_unit_name']], $url);
        }

        // Bản chụp ngoại tuyến mang theo quy cách riêng để mất mạng vẫn bán được theo bịch.
        $lots = collect($this->getJson('/api/v1/offline/snapshot')->assertOk()->json('products'))->firstWhere('id', $this->lot->product_id)['lots'];
        $this->assertSame('Bịch 5 kg', $lots[0]['sale_options'][0]['label']);
    }

    public function test_repacking_a_part_keeps_the_original_packaging_on_sale(): void
    {
        $this->repack(['packaging' => self::bags(), 'whole' => false])->assertCreated()
            ->assertJsonPath('data.sale_packaging', null)
            ->assertJsonPath('data.own_packagings.0.label', 'Bịch 5 kg');

        $options = $this->saleOptions($this->lot);
        $this->assertSame(['Thùng 20 kg', 'Bịch 5 kg', 'kg'], array_column($options, 'label'));
        $this->assertSame([true, false, false], array_column($options, 'is_default'));
    }

    public function test_repacking_again_updates_the_price_or_goes_back_to_the_original(): void
    {
        $this->repack(['packaging' => self::bags(5, 90000)])->assertCreated();
        $this->repack(['packaging' => ['unit_name' => 'Bịch'] + self::bags(5, 70000)])->assertCreated()->assertJsonPath('data.sale_packaging.sale_price', 70000);
        $this->assertSame(1, ProductPackaging::query()->where('lot_id', $this->lot->id)->count());

        // Sang quy cách thứ hai: chỉ một quy cách đang bày bán.
        $this->repack(['packaging' => self::bags(2.5, 40000)])->assertCreated()->assertJsonPath('data.sale_packaging.label', 'Bịch 2,5 kg');
        $this->assertSame(1, ProductPackaging::query()->where('lot_id', $this->lot->id)->where('is_lot_default', true)->count());

        // Phân nhầm: chọn lại đúng quy cách nhập thì lô bán theo thùng như cũ với giá mới.
        $this->repack(['packaging' => ['unit_name' => 'thùng', 'base_qty' => 20, 'sale_price' => 300000]])->assertCreated()
            ->assertJsonPath('data.sale_packaging', null)
            ->assertJsonPath('data.default_sale_price', 300000);
        $this->assertSame('Thùng 20 kg', $this->saleOptions($this->lot)[0]['label']);
    }

    public function test_the_price_of_the_new_packaging_can_be_changed_alone(): void
    {
        $this->repack(['packaging' => self::bags()])->assertCreated();
        $bag = ProductPackaging::query()->where('lot_id', $this->lot->id)->sole();
        $url = '/api/v1/lots/'.$this->lot->id.'/default-price';

        // Giá cho lái 295.000đ một thùng 20 kg, tức 73.750đ một bịch 5 kg.
        $this->putJson($url, ['default_sale_price' => 80000, 'packaging_id' => $bag->id])->assertOk()
            ->assertJsonPath('data.sale_packaging.sale_price', 80000)
            ->assertJsonPath('data.default_sale_price', 340000)
            ->assertJsonPath('below_bao_price', false);
        $this->putJson($url, ['default_sale_price' => 70000, 'packaging_id' => $bag->id])->assertOk()->assertJsonPath('below_bao_price', true);
        $this->putJson('/api/v1/lots/'.$this->other->id.'/default-price', ['default_sale_price' => 1000, 'packaging_id' => $bag->id])
            ->assertStatus(422)->assertJsonPath('code', 'PACKAGING_INVALID');

        // App bản cũ không gửi quy cách: đổi giá mặc định của lô như trước.
        $this->putJson($url, ['default_sale_price' => 330000])->assertOk()->assertJsonPath('data.default_sale_price', 330000)
            ->assertJsonPath('data.sale_packaging.sale_price', 70000);
    }

    public function test_spoiled_goods_count_as_shrinkage_and_lower_the_profit_of_the_shift(): void
    {
        $this->repack(['spoiled_qty' => 10, 'note' => 'Lựa bỏ trái hư', 'packaging' => self::bags()])->assertCreated();
        $bag = ProductPackaging::query()->where('lot_id', $this->lot->id)->sole();
        $this->sell(['lot_id' => $this->lot->id, 'packaging_id' => $bag->id, 'quantity' => 4, 'unit_price' => 90000])->assertCreated();

        // 4 bịch bán 360.000đ, giá cho lái 14.750đ một ký: trừ 20 kg đã bán và 10 kg hư.
        $profit = 360000 - 30 * 14750;
        $report = $this->getJson('/api/v1/reports/summary')->assertOk()->assertJsonPath('summary.profit', $profit);
        $row = collect($report->json('profit_by_lot'))->firstWhere('lot_id', $this->lot->id);
        $this->assertSame([$profit, 10, 10], [$row['profit'], $row['spoiled_qty'], $row['shrink_qty']]);
        $this->getJson('/api/v1/lots/'.$this->lot->id)->assertJsonPath('data.profit', $profit);

        // Lọc theo sản phẩm vẫn tính; lọc theo khách thì không, vì hàng hư không của khách nào.
        $this->getJson('/api/v1/reports/summary?products[]='.$this->lot->product_id)->assertOk()->assertJsonPath('summary.profit', $profit);
        $this->getJson('/api/v1/reports/summary?customers[]=retail')->assertOk()->assertJsonPath('summary.profit', 360000 - 20 * 14750);

        // Chốt ca đếm thiếu thêm 3 kg: hao hụt của ca gồm cả hai, lợi nhuận chỉ trừ phần đã phân lại.
        $shift = Shift::query()->where('stall_id', $this->stall->id)->sole();
        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:10', 'Asia/Ho_Chi_Minh'));
        $lines = array_map(fn (array $l): array => [
            'lot_id' => $l['lot_id'], 'book_qty' => $l['book_qty'],
            'counted_qty' => $l['book_qty'] - ($l['lot_id'] === $this->lot->id ? 3 : 0), 'note' => 'Héo',
        ], $this->getJson('/api/v1/shifts/current/count-sheet')->json('lines'));
        $this->postJson('/api/v1/shifts/current/close', ['lines' => $lines])->assertOk()
            ->assertJsonPath('closed.shrink_qty', 13)
            ->assertJsonPath('closed.shrink_by_unit', [['unit' => 'kg', 'qty' => 13]]);
        $this->assertSame(127000, $this->lot->refresh()->remaining_qty);
        $this->assertSame(13000, $shift->refresh()->shrink_qty);
        $this->getJson('/api/v1/reports/summary?shift_id='.$shift->id)->assertOk()->assertJsonPath('summary.profit', $profit);
    }

    public function test_spoiled_goods_alone_are_recorded_at_once(): void
    {
        $this->repack(['spoiled_qty' => 7.5, 'note' => 'Thối'])->assertCreated()
            ->assertJsonPath('data.remaining_qty', 152.5)
            ->assertJsonPath('data.sale_packaging', null);
        $this->assertDatabaseHas('stock_movements', ['lot_id' => $this->lot->id, 'type' => 'shrinkage', 'note' => 'Thối', 'ref_type' => 'lot_repacks']);

        // Lô không bán cái nào trong ca vẫn có một dòng lợi nhuận âm.
        $this->getJson('/api/v1/reports/summary')->assertOk()->assertJsonPath('summary.profit', -(int) round(7.5 * 14750));
    }

    public function test_bad_input_is_refused_and_changes_nothing(): void
    {
        $cases = [
            [[], 422, 'REPACK_EMPTY'],
            [['spoiled_qty' => 161, 'note' => 'x'], 409, 'LOT_INSUFFICIENT'],
            [['packaging' => self::bags(200)], 422, 'PACKAGING_TOO_BIG'],
            [['spoiled_qty' => 158, 'note' => 'x', 'packaging' => self::bags()], 422, 'PACKAGING_TOO_BIG'],
        ];
        foreach ($cases as [$body, $status, $code]) {
            $this->repack($body)->assertStatus($status)->assertJsonPath('code', $code);
        }
        $this->repack(['spoiled_qty' => 5])->assertStatus(422)->assertJsonValidationErrors('note');
        $this->repack(['packaging' => ['unit_name' => 'bịch', 'base_qty' => 0, 'sale_price' => 0]])->assertStatus(422)
            ->assertJsonValidationErrors(['packaging.base_qty', 'packaging.sale_price']);
        $this->repack(['spoiled_qty' => -5, 'packaging' => self::bags()])->assertStatus(422)->assertJsonValidationErrors('spoiled_qty');

        $foreign = $this->makeLot(Stall::create(['code' => 'A2', 'name' => 'Vựa A2']), 'Cà tím thùng', 'Thùng 20 kg', 5, 340000, '2026-12-08 05:00');
        $this->repack(['packaging' => self::bags()], $foreign)->assertStatus(404)->assertJsonPath('code', 'LOT_NOT_FOUND');

        $this->assertSame(160000, $this->lot->refresh()->remaining_qty);
        $this->assertDatabaseCount('lot_repacks', 0);
        $this->assertSame(0, ProductPackaging::query()->whereNotNull('lot_id')->count());

        $this->lot->update(['remaining_qty' => 0]);
        $this->repack(['packaging' => self::bags()])->assertStatus(409)->assertJsonPath('code', 'LOT_EMPTY');
    }

    public function test_the_same_request_sent_twice_is_recorded_once(): void
    {
        $body = ['spoiled_qty' => 10, 'note' => 'Hư', 'packaging' => self::bags()];
        $this->withHeader('Idempotency-Key', 'phan-lai-1')->repack($body)->assertCreated();
        $this->withHeader('Idempotency-Key', 'phan-lai-1')->repack($body)->assertCreated();

        $this->assertSame(150000, $this->lot->refresh()->remaining_qty);
        $this->assertDatabaseCount('lot_repacks', 1);
    }

    public function test_a_lot_price_per_base_unit_replaces_the_shared_one(): void
    {
        $this->repack(['packaging' => ['unit_name' => 'ký', 'base_qty' => 1, 'sale_price' => 15000], 'whole' => false])->assertCreated();

        $options = $this->saleOptions($this->lot);
        $this->assertSame(['Thùng 20 kg', 'Ký'], array_column($options, 'label'));
        $this->assertSame(15000, $options[1]['suggested_price']);
        $this->sell(['lot_id' => $this->lot->id, 'by_base_unit' => true, 'quantity' => 3, 'unit_price' => 15000])
            ->assertCreated()->assertJsonPath('data.lines.0.packaging_label', 'Ký');
    }
}
