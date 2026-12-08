<?php

namespace Tests\Feature\Api;

use App\Models\Stall;
use App\Notifications\MarketNotification;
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

        $response->assertJsonPath('from', '2026-12-08')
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
        $this->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('unread_count', 0);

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
