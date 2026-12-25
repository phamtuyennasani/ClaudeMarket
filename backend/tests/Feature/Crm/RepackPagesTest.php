<?php

namespace Tests\Feature\Crm;

use App\Models\Lot;
use App\Models\LotRepack;
use App\Models\ProductPackaging;
use App\Services\RepackService;
use App\Services\ShiftService;
use Inertia\Testing\AssertableInertia;

/** Phân lại hàng trên CRM: thương lái làm thay vựa, chi tiết lô, chi tiết ca và báo cáo hao hụt. */
class RepackPagesTest extends CrmWebTestCase
{
    private const BODY = ['spoiled_qty' => 10, 'note' => 'Lựa bỏ trái hư', 'packaging' => ['unit_name' => 'bịch', 'base_qty' => 5, 'sale_price' => 90000]];

    private function url(Lot $lot): string
    {
        return '/stock/lots/'.$lot->id.'/repack';
    }

    public function test_the_wholesaler_repacks_for_the_stall_and_the_stall_is_told(): void
    {
        $lot = $this->lots['Cà tím'];

        $this->signIn($this->admin)->act('post', $this->url($lot), self::BODY)
            ->assertRedirect('/')->assertSessionHas('success', 'Đã phân lại hàng và báo cho vựa.');

        $this->assertSame(70000, $lot->refresh()->remaining_qty);
        $this->assertSame(1, $this->notified($this->staff, 'lot.repacked'));
        $this->assertSame(0, $this->notified($this->staffB, 'lot.repacked'));

        $this->get('/stock?lot='.$lot->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('groups.0.lots.0.sale_packaging.label', 'Bịch 5 kg')
            ->where('groups.0.lots.0.sale_packaging.remaining_units', 14)
            ->where('lot.remaining_units', 3.5)
            ->where('lot.own_packagings.0.sale_price', 90000)
            ->where('lot.repacks.0.spoiled_qty', 10)
            ->where('lot.repacks.0.note', 'Lựa bỏ trái hư')
            ->where('lot.spoiled_qty', 10)
            // Chưa bán gì: lỗ đúng bằng giá cho lái của 10 kg hư, 295.000đ một thùng 20 kg.
            ->where('lot.stall_profit', -147500)
            ->where('lot.movements.0.type', 'shrinkage'));

        // Đổi riêng giá bịch.
        $bag = ProductPackaging::query()->where('lot_id', $lot->id)->sole();
        $this->act('put', '/stock/lots/'.$lot->id.'/default-price', ['default_sale_price' => 80000, 'packaging_id' => $bag->id])
            ->assertSessionHas('success', 'Đã đổi giá bán mặc định và báo cho vựa.');
        $this->assertSame([80000, 340000], [$bag->refresh()->sale_price, $lot->refresh()->default_sale_price]);
    }

    public function test_a_stall_repacking_its_own_lot_is_not_notified(): void
    {
        app(RepackService::class)->create($this->staff, $this->stall->id, $this->lots['Cà tím']->id, self::BODY);

        $this->assertSame(0, $this->notified($this->staff, 'lot.repacked'));
    }

    public function test_repacking_needs_the_adjustment_permission_and_scope(): void
    {
        $lot = $this->lots['Cà tím'];

        $this->signIn($this->makeWholesale('viewer'))->act('post', $this->url($lot), self::BODY)->assertForbidden();
        $this->signIn($this->makeWholesale('warehouse', [$this->stallB], ['adjustments' => 2]))->act('post', $this->url($lot), self::BODY)->assertNotFound();
        $this->signIn($this->admin)->act('post', $this->url($lot), ['spoiled_qty' => 5])->assertSessionHasErrors('note');

        $this->assertSame(0, LotRepack::query()->count());
        $this->assertSame(80000, $lot->refresh()->remaining_qty);
    }

    public function test_spoiled_goods_show_in_the_shift_and_the_shrinkage_report(): void
    {
        app(RepackService::class)->create($this->staff, $this->stall->id, $this->lots['Cà tím']->id, self::BODY);
        $shift = app(ShiftService::class)->current($this->stall);

        // Ca đang mở đã thấy hao hụt của lần phân lại.
        $this->signIn($this->admin)->get('/shifts/'.$shift->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('spoils', 1)
            ->where('spoils.0.shrink_qty', 10)
            ->where('spoils.0.repacked_to', 'Bịch 5 kg')
            ->where('spoils.0.repacked_by', 'Trần Thị Mai')
            ->where('lots.0.spoiled_qty', 10)
            ->where('lots.0.profit', -147500));

        $this->at('2026-12-09 06:30');
        $this->closeShift($this->stall);
        $this->assertSame(10000, $shift->refresh()->shrink_qty);

        $this->get('/shifts?from=2026-12-08&to=2026-12-08')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('shifts.data.0.shrink_units', [['unit' => 'kg', 'qty' => 10]]));
        $this->get('/reports/shrinkage?from=2026-12-08&to=2026-12-08')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('rows', 1)
            ->where('rows.0.book_qty', 80)
            ->where('rows.0.counted_qty', 70)
            ->where('rows.0.shrink_qty', 10)
            ->where('rows.0.closed_by', 'Trần Thị Mai')
            ->where('rows.0.repack_id', LotRepack::query()->sole()->id)
            ->where('by_stall.0.shrink_qty', 10));
        $this->get('/reports/shrinkage?from=2026-12-08&to=2026-12-08&product_id='.$this->products['Su su']->id)
            ->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 0));
    }

    public function test_editing_an_order_offers_the_packaging_of_its_own_lot_only(): void
    {
        $sale = $this->sell();
        $second = $this->makeLot($this->stall, 'Cà tím', 'Thùng 20 kg', 5, 340000, '2026-12-08 05:00', 295000);
        app(RepackService::class)->create($this->staff, $this->stall->id, $this->lots['Cà tím']->id, ['packaging' => self::BODY['packaging']]);

        $lots = collect($this->signIn($this->admin)->getJson('/sales/'.$sale->id.'/lots')->assertOk()->json('data'));

        $this->assertContains('Bịch 5 kg', array_column($lots->firstWhere('id', $this->lots['Cà tím']->id)['sale_options'], 'label'));
        $this->assertNotContains('Bịch 5 kg', array_column($lots->firstWhere('id', $second->id)['sale_options'], 'label'));

        // Trang Sản phẩm và ô chọn quy cách lúc lập phiếu nhập không có quy cách riêng của lô.
        $this->assertStringNotContainsString('Bịch 5 kg', (string) json_encode($this->get('/catalog/products')->assertOk()->inertiaProps()));
    }
}
