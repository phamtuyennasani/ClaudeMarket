<?php

namespace Tests\Feature\Crm;

use App\Services\DebtService;
use App\Services\SaleService;
use App\Support\MarketTime;
use Inertia\Testing\AssertableInertia;

/**
 * Đơn bán, lần thu nợ sạp ghi trên máy lúc mất mạng rồi gửi bù mang offline_at:
 * CRM nhận giờ đó ở danh sách đơn, chi tiết đơn và sổ nợ của khách để ghi "bán lúc mất mạng".
 */
class OfflineMarkTest extends CrmWebTestCase
{
    public function test_sales_and_ledger_carry_the_time_the_stall_saved_offline(): void
    {
        $sale = app(SaleService::class)->create($this->stall, $this->staff, $this->designOrder() + ['offline_at' => '2026-12-08T12:10:00+07:00']);
        $online = $this->sell();
        app(DebtService::class)->collect(
            $this->stall, $this->staff, (int) $sale->customer_id, 100000,
            // Như API: đổi giờ máy gửi lên về múi giờ của app trước khi ghi.
            offlineAt: MarketTime::fromClient('2026-12-08T12:20:00+07:00'),
        );

        $this->signIn($this->admin)->get('/sales?sale='.$sale->id)->assertOk()->assertInertia(function (AssertableInertia $page) use ($sale, $online) {
            $rows = collect($page->toArray()['props']['sales']['data'])->keyBy('id');
            $this->assertSame('2026-12-08T12:10:00+07:00', $rows[$sale->id]['offline_at']);
            $this->assertNull($rows[$online->id]['offline_at']);
            $page->where('sale.offline_at', '2026-12-08T12:10:00+07:00');
        });

        $this->get('/customers/'.$sale->customer_id)->assertOk()->assertInertia(function (AssertableInertia $page) use ($sale) {
            $ledger = collect($page->toArray()['props']['ledger']['data']);

            $debt = $ledger->first(fn (array $e): bool => $e['type'] === 'sale' && $e['sale']['id'] === $sale->id);
            $this->assertSame('2026-12-08T12:10:00+07:00', $debt['sale']['offline_at']);

            $collection = $ledger->first(fn (array $e): bool => $e['type'] === 'collection');
            $this->assertSame('2026-12-08T12:20:00+07:00', $collection['collection']['offline_at']);

            $this->assertTrue($ledger->contains(fn (array $e): bool => $e['type'] === 'sale' && $e['sale']['offline_at'] === null));
        });
    }
}
