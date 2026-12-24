<?php

namespace Tests\Feature\Api;

use App\Enums\AdjustmentMode;
use App\Enums\UserRole;
use App\Models\Lot;
use App\Models\Stall;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\MarketNotification;
use App\Services\Crm\AdjustmentService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

class ReportStockNotificationTest extends MarketTestCase
{
    public function test_stock_screen_groups_lots_by_product_and_flags_aging_and_unpriced_lots(): void
    {
        $this->makeLot($this->stall, 'Cà tím', 'Thùng 20 kg', 9, null, '2026-12-07 21:40');
        $this->makeLot(Stall::create(['code' => 'A2', 'name' => 'Sạp A2']), 'Cà tím', 'Thùng 20 kg', 50, 340000, '2026-12-07 21:00');

        $this->getJson('/api/v1/stock')
            ->assertOk()
            ->assertJsonPath('summary.lots_count', 4)
            ->assertJsonPath('summary.products_count', 3)
            ->assertJsonPath('summary.aging_lots_count', 1)
            ->assertJsonPath('summary.aging_lots.0.product_name', 'Cà tím')
            ->assertJsonPath('summary.no_price_lots_count', 1)
            ->assertJsonPath('data.0.name', 'Cà tím')
            ->assertJsonPath('data.0.remaining_units', 13)
            ->assertJsonPath('data.0.remaining_qty', 260)
            ->assertJsonCount(2, 'data.0.lots');
    }

    /** Danh sách Tồn kho hiện nhà cung cấp hàng của từng lô; lô không có nhà cung cấp thì null. */
    public function test_stock_screen_shows_the_supplier_of_each_lot(): void
    {
        $supplier = Supplier::create(['code' => 'NCC-001', 'name' => 'Vườn rau Đà Lạt']);
        $this->lots['Cà tím']->forceFill(['supplier_id' => $supplier->id])->save();
        $this->makeLot($this->stall, 'Cà tím', 'Thùng 20 kg', 9, 340000, '2026-12-07 21:40');

        $this->getJson('/api/v1/stock')
            ->assertOk()
            ->assertJsonPath('data.0.lots.0.supplier_name', 'Vườn rau Đà Lạt')
            ->assertJsonPath('data.0.lots.1.supplier_name', null);
    }

    public function test_product_with_lots_of_different_packaging_reports_remaining_in_base_unit(): void
    {
        // Su su đã có lô 12 bịch 10 kg; thêm lô 35 kg bán theo ký.
        $this->makeLot($this->stall, 'Su su', 'Ký', 35, 10000, '2026-12-08 05:00');

        $suSu = fn (array $rows): array => collect($rows)->firstWhere('name', 'Su su');

        $stock = $suSu($this->getJson('/api/v1/stock')->assertOk()->json('data'));
        $this->assertSame('kg', $stock['unit_name']);
        $this->assertSame(155, $stock['remaining_qty']);
        $this->assertSame(155, $stock['remaining_units']);
        $this->assertCount(2, $stock['lots']);

        $sell = $suSu($this->getJson('/api/v1/sell/products')->assertOk()->json('data'));
        $this->assertSame(155, $sell['remaining_units']);
    }

    public function test_lot_detail_shows_sales_figures_and_default_price_can_change_while_in_stock(): void
    {
        $lot = $this->lots['Cà tím'];

        $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => 3 * 330000,
            'lines' => [['lot_id' => $lot->id, 'quantity' => 3, 'unit_price' => 330000]],
        ])->assertCreated();

        $this->getJson('/api/v1/lots/'.$lot->id)
            ->assertOk()
            ->assertJsonPath('data.received_units', 4)
            ->assertJsonPath('data.sold_units', 3)
            ->assertJsonPath('data.remaining_units', 1)
            ->assertJsonPath('data.bao_price', 295000)
            ->assertJsonPath('data.avg_sale_price', 330000)
            ->assertJsonPath('data.profit', 3 * (330000 - 295000));

        $this->putJson('/api/v1/lots/'.$lot->id.'/default-price', ['default_sale_price' => 290000])
            ->assertOk()
            ->assertJsonPath('data.default_sale_price', 290000)
            ->assertJsonPath('below_bao_price', true);

        $lot->forceFill(['remaining_qty' => 0])->save();
        $this->putJson('/api/v1/lots/'.$lot->id.'/default-price', ['default_sale_price' => 300000])
            ->assertStatus(409)->assertJsonPath('code', 'LOT_EMPTY');
    }

    public function test_report_sums_shifts_in_range_and_ranks_profit_by_lot(): void
    {
        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();

        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:12:00', 'Asia/Ho_Chi_Minh'));
        $this->closeShiftCleanly();

        Date::setTestNow(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Ho_Chi_Minh'));
        $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => 20 * 12000,
            'lines' => [['lot_id' => $this->lots['Bắp cải']->id, 'quantity' => 20, 'unit_price' => 12000]],
        ])->assertCreated();

        $this->getJson('/api/v1/reports/summary?range=shift')
            ->assertOk()
            ->assertJsonPath('shifts_count', 1)
            ->assertJsonPath('summary.orders_count', 1)
            ->assertJsonPath('summary.revenue', 240000)
            ->assertJsonPath('summary.profit', 20 * (12000 - 9500));

        $profitDay1 = 1515000 - (2 * 295000 + 5 * 80000 + 30 * 9500);

        $response = $this->getJson('/api/v1/reports/summary?range=7d')->assertOk();

        // Đầu và cuối khoảng 7 ngày tính tới hôm nay, không phải ngày của ca sớm nhất có số liệu.
        $response->assertJsonPath('from', '2026-12-03')
            ->assertJsonPath('to', '2026-12-09')
            ->assertJsonPath('shifts_count', 2)
            ->assertJsonPath('summary.orders_count', 2)
            ->assertJsonPath('summary.revenue', 1755000)
            ->assertJsonPath('summary.collected', 1240000)
            ->assertJsonPath('summary.profit', $profitDay1 + 50000)
            ->assertJsonPath('revenue_by_shift.0.revenue', 1515000)
            ->assertJsonPath('revenue_by_shift.1.revenue', 240000)
            ->assertJsonPath('profit_by_lot.0.product_name', 'Bắp cải')
            ->assertJsonPath('profit_by_lot.0.profit', 50 * (12000 - 9500))
            ->assertJsonPath('profit_by_lot.0.sold_units', 50);

        $this->getJson('/api/v1/reports/summary?range=nam')->assertStatus(422);
    }

    public function test_profit_skips_lots_that_have_no_bao_price_yet(): void
    {
        $unpriced = $this->makeLot($this->stall, 'Cà tím', 'Thùng 20 kg', 5, 340000, '2026-12-07 21:40');

        $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => 340000,
            'lines' => [['lot_id' => $unpriced->id, 'quantity' => 1, 'unit_price' => 340000]],
        ])->assertCreated();

        $this->getJson('/api/v1/reports/summary')
            ->assertOk()
            ->assertJsonPath('summary.revenue', 340000)
            ->assertJsonPath('summary.profit', 0)
            ->assertJsonPath('summary.lots_missing_bao_price', 1);
    }

    public function test_a_lot_without_bao_price_sold_in_two_shifts_is_counted_once(): void
    {
        $unpriced = $this->makeLot($this->stall, 'Cà tím', 'Thùng 20 kg', 5, 340000, '2026-12-07 21:40');
        $sale = fn () => $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => 340000,
            'lines' => [['lot_id' => $unpriced->id, 'quantity' => 1, 'unit_price' => 340000]],
        ])->assertCreated();

        $sale();
        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:12:00', 'Asia/Ho_Chi_Minh'));
        $this->closeShiftCleanly();
        $sale();

        $this->getJson('/api/v1/reports/summary?range=7d')
            ->assertOk()
            ->assertJsonPath('shifts_count', 2)
            ->assertJsonPath('summary.lots_missing_bao_price', 1);
    }

    public function test_report_lists_every_lot_sold_with_remaining_shrink_and_missing_price(): void
    {
        // 12 lô có bán trong ca: 11 lô có giá cho lái, lô cuối chưa có.
        $lines = [];
        for ($i = 1; $i <= 12; $i++) {
            $this->makeProduct('Rau '.$i, 'kg', ['Ký' => ['kg', 1]]);
            $lot = $this->makeLot($this->stall, 'Rau '.$i, 'Ký', 100, 10000, '2026-12-07 20:00', $i === 12 ? null : 8000);
            $lines[] = ['lot_id' => $lot->id, 'quantity' => $i, 'unit_price' => 10000];
        }
        $unpriced = $lines[11]['lot_id'];
        $best = $lines[10]['lot_id'];

        $this->postJson('/api/v1/sales', ['cash_given' => 780000, 'lines' => $lines])->assertCreated();

        // Lô lãi nhất: thương lái điều chỉnh giảm 5 kg, và đã hao hụt 4 kg ở một lần chốt ca trước.
        Lot::query()->whereKey($best)->update(['adjusted_qty' => -5, 'remaining_qty' => 100 - 11 - 5 - 4]);

        $response = $this->getJson('/api/v1/reports/summary')->assertOk();

        $response->assertJsonCount(12, 'profit_by_lot')
            ->assertJsonPath('profit_by_lot_truncated_at', null)
            ->assertJsonPath('summary.lots_missing_bao_price', 1)
            ->assertJsonPath('profit_by_lot.0.lot_id', $best)
            ->assertJsonPath('profit_by_lot.0.profit', 22000)
            ->assertJsonPath('profit_by_lot.0.missing_bao_price', false)
            ->assertJsonPath('profit_by_lot.0.sold_base_qty', 11)
            ->assertJsonPath('profit_by_lot.0.remaining_qty', 80)
            ->assertJsonPath('profit_by_lot.0.shrink_qty', 4)
            // Lô thiếu giá cho lái vẫn hiện, xếp cuối, lợi nhuận để trống chứ không coi bằng 0.
            ->assertJsonPath('profit_by_lot.11.lot_id', $unpriced)
            ->assertJsonPath('profit_by_lot.11.profit', null)
            ->assertJsonPath('profit_by_lot.11.missing_bao_price', true)
            ->assertJsonPath('profit_by_lot.11.sold_amount', 120000)
            ->assertJsonPath('profit_by_lot.11.remaining_qty', 88);

        // Vượt giới hạn tải thì báo rõ là danh sách chưa đủ.
        config(['market.report_row_limit' => 5]);
        $this->getJson('/api/v1/reports/summary')->assertOk()
            ->assertJsonCount(5, 'profit_by_lot')
            ->assertJsonPath('profit_by_lot_truncated_at', 5);
    }

    public function test_lot_detail_shows_adjustments_and_does_not_count_them_as_shrinkage(): void
    {
        $admin = User::factory()->create(['name' => 'Thương lái', 'email' => null, 'phone' => '0901555001']);
        $admin->forceFill(['role' => UserRole::Admin])->save();
        $lot = $this->lots['Cà tím'];

        // Vựa tích nhầm lúc nhận: thương lái điều chỉnh giảm 1 thùng (20 kg), sau đó tăng lại nửa thùng.
        $service = app(AdjustmentService::class);
        $service->create($admin, $lot->id, -1, 'Vựa tích nhầm 1 thùng');
        $service->create($admin, $lot->id, 0.5, 'Đếm lại còn dư nửa thùng');

        $this->getJson('/api/v1/lots/'.$lot->id)
            ->assertOk()
            ->assertJsonPath('data.received_qty', 80)
            ->assertJsonPath('data.adjusted_qty', -10)
            ->assertJsonPath('data.adjusted_units', -0.5)
            ->assertJsonPath('data.net_received_qty', 70)
            ->assertJsonPath('data.net_received_units', 3.5)
            ->assertJsonPath('data.remaining_qty', 70)
            ->assertJsonPath('data.shrink_qty', 0)
            ->assertJsonCount(2, 'data.adjustments')
            // Mới nhất trước.
            ->assertJsonPath('data.adjustments.0.before_qty', 60)
            ->assertJsonPath('data.adjustments.0.delta_qty', 10)
            ->assertJsonPath('data.adjustments.0.after_qty', 70)
            ->assertJsonPath('data.adjustments.0.delta_units', 0.5)
            ->assertJsonPath('data.adjustments.0.note', 'Đếm lại còn dư nửa thùng')
            ->assertJsonPath('data.adjustments.1.delta_qty', -20)
            ->assertJsonPath('data.adjustments.1.delta_units', -1)
            ->assertJsonPath('data.adjustments.1.note', 'Vựa tích nhầm 1 thùng')
            ->assertJsonPath('data.adjustments.1.user', 'Thương lái');

        // Hao hụt thật lúc chốt ca vẫn tính đúng: bán 1 thùng, đếm thiếu 6 kg.
        $this->postJson('/api/v1/sales', [
            'cash_given' => 340000,
            'lines' => [['lot_id' => $lot->id, 'quantity' => 1, 'unit_price' => 340000]],
        ])->assertCreated();
        $lot->refresh()->forceFill(['remaining_qty' => $lot->remaining_qty - 6000])->save();

        $this->getJson('/api/v1/lots/'.$lot->id)->assertOk()
            ->assertJsonPath('data.sold_base_qty', 20)
            ->assertJsonPath('data.shrink_qty', 6);

        $this->getJson('/api/v1/stock')->assertOk();

        // Lần chỉ đổi tồn: thực nhận giữ nguyên, có số riêng, không tính là hao hụt.
        $before = $this->getJson("/api/v1/lots/{$lot->id}")->json('data');
        app(AdjustmentService::class)->create($admin, $lot->id, -1, 'Hư một thùng', AdjustmentMode::StockOnly);
        $this->getJson("/api/v1/lots/{$lot->id}")->assertOk()
            ->assertJsonPath('data.net_received_units', $before['net_received_units'])
            ->assertJsonPath('data.adjusted_units', -0.5)
            ->assertJsonPath('data.stock_only_units', -1)
            ->assertJsonPath('data.shrink_qty', $before['shrink_qty'])
            ->assertJsonPath('data.adjustments.0.mode', 'stock')
            ->assertJsonPath('data.adjustments.1.mode', 'supplier');
    }

    public function test_notifications_inbox_tracks_unread_and_only_shows_the_users_own(): void
    {
        $other = $this->makeStaff($this->stall, '0935555448', 'Nguyễn Văn Hùng');
        $other->notify(new MarketNotification('announcement', 'Của người khác', 'Không được thấy'));

        $this->staff->notify(new MarketNotification('receipt.sent', 'Phiếu nhập hàng mới', 'PN-081226-03, 6 dòng hàng.', ['receipt_id' => 7]));
        $this->staff->notify(new MarketNotification('announcement', 'Đổi giờ giao hàng', 'Hàng về sớm hơn một tiếng.'));

        $list = $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 2)
            ->assertJsonCount(2, 'data')
            ->json('data');

        $this->getJson('/api/v1/me/badges')->assertOk()->assertJsonPath('notifications_unread', 2);

        $first = collect($list)->firstWhere('kind', 'receipt.sent');
        $this->assertSame(7, $first['data']['receipt_id']);

        $this->postJson('/api/v1/notifications/'.$first['id'].'/read')->assertOk()->assertJsonPath('unread_count', 1);

        // Hai thẻ của màn Thông báo: chưa xem và đã xem, mỗi thẻ chỉ có thông báo của thẻ đó.
        $this->getJson('/api/v1/notifications?unread=1')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('read_count', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kind', 'announcement');
        $this->getJson('/api/v1/notifications?read=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first['id']);

        $this->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('unread_count', 0);
        $this->getJson('/api/v1/notifications?unread=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/notifications?read=1')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('read_count', 2);

        $foreign = $other->notifications()->firstOrFail();
        $this->postJson('/api/v1/notifications/'.$foreign->id.'/read')->assertNotFound();
        $this->assertNull($foreign->refresh()->read_at);
    }

    public function test_push_installation_is_registered_per_device_and_can_be_removed(): void
    {
        $id = '0b7c2a4e-5d1f-4c3a-9e8b-1f2a3b4c5d6e';

        $this->putJson('/api/v1/me/push-installations/'.$id, [
            'platform' => 'android',
            'fid' => 'fcm-token-thu-nghiem',
            'permission_status' => 'authorized',
        ])->assertOk()->assertJsonPath('permission_status', 'authorized')->assertJsonMissingPath('fid');

        $this->putJson('/api/v1/me/push-installations/'.$id, ['platform' => 'android', 'permission_status' => 'denied'])
            ->assertOk()->assertJsonPath('permission_status', 'denied');

        $this->assertDatabaseCount('push_installations', 1);
        $this->putJson('/api/v1/me/push-installations/khong-phai-uuid', ['platform' => 'android', 'permission_status' => 'denied'])->assertStatus(422);

        $this->deleteJson('/api/v1/me/push-installations/'.$id)->assertOk();
        $this->assertDatabaseCount('push_installations', 0);
    }
}
