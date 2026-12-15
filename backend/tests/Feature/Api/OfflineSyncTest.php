<?php

namespace Tests\Feature\Api;

use App\Enums\ReceiptStatus;
use App\Models\Customer;
use App\Models\DebtCollection;
use App\Models\Lot;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Stall;

/**
 * App bán hàng, thu nợ, nhận hàng và trả hàng khi mất mạng: bản chụp để dùng lúc mất mạng, và
 * các giao dịch gửi bù khi có mạng lại (giờ máy, gửi lại không trùng, số đã đổi thì không lưu).
 */
class OfflineSyncTest extends MarketTestCase
{
    public function test_the_snapshot_has_products_with_their_lots_and_active_customers_with_debt(): void
    {
        $other = Stall::create(['code' => 'B2', 'name' => 'Sạp B2']);
        $this->makeLot($other, 'Cà tím', 'Thùng 20 kg', 9, 330000, '2026-12-07 20:00', 290000);
        $this->makeCustomer($this->stall, 'Khách đã ngừng', null, 500000)->forceFill(['is_active' => false])->save();
        $this->makeCustomer($other, 'Khách vựa khác', null, 700000);

        $res = $this->getJson('/api/v1/offline/snapshot')->assertOk();

        $res->assertJsonPath('stall_id', $this->stall->id)
            ->assertJsonCount(3, 'products')
            ->assertJsonPath('products.0.name', 'Cà tím')
            ->assertJsonPath('products.0.remaining_units', 4)
            ->assertJsonPath('products.0.unit_name', 'thùng')
            ->assertJsonCount(1, 'products.0.lots')
            ->assertJsonPath('products.0.lots.0.id', $this->lots['Cà tím']->id)
            ->assertJsonPath('products.0.lots.0.remaining_qty', 80)
            ->assertJsonPath('products.0.lots.0.sale_options.0.label', 'Thùng 20 kg')
            ->assertJsonPath('products.0.lots.0.sale_options.0.max_quantity', 4)
            ->assertJsonPath('products.0.lots.0.sale_options.0.suggested_price', 340000)
            ->assertJsonCount(1, 'customers')
            ->assertJsonPath('customers.0.name', 'Quán cơm Út Mười')
            ->assertJsonPath('customers.0.debt_balance', 18400000);

        // Lô trong bản chụp giống hệt hộp Chọn lô khi có mạng.
        $online = $this->getJson('/api/v1/sell/products/'.$this->products['Cà tím']->id)->json('lots');
        $this->assertSame($online, $res->json('products.0.lots'));

        $res->assertJsonPath('receipts', []);
    }

    public function test_the_snapshot_has_waiting_receipts_with_the_lots_they_will_make(): void
    {
        $receipt = $this->makeReceipt($this->stall, 'PN-081226-03', [
            ['Su su', 'Bịch 10 kg', 8],
            ['Bắp cải', 'Ký', 50],
        ])->refresh();
        // Thương lái nhập sẵn giá bán cho su su, bắp cải để trống.
        $receipt->lines()->where('product_id', $this->products['Su su']->id)->update(['default_sale_price' => 95000]);
        $this->makeReceipt($this->stall, 'PN-071226-01', [['Cà tím', 'Thùng 20 kg', 3]])
            ->forceFill(['status' => ReceiptStatus::Cancelled])->save();
        $other = Stall::create(['code' => 'B2', 'name' => 'Sạp B2']);
        $this->makeReceipt($other, 'PN-081226-09', [['Su su', 'Bịch 10 kg', 4]]);
        $lines = $receipt->lines()->orderBy('sort_order')->pluck('id')->all();

        $res = $this->getJson('/api/v1/offline/snapshot')->assertOk()
            ->assertJsonCount(1, 'receipts')
            ->assertJsonPath('receipts.0.id', $receipt->id)
            ->assertJsonPath('receipts.0.code', 'PN-081226-03')
            ->assertJsonPath('receipts.0.app_state', 'needs_receive')
            ->assertJsonPath('receipts.0.revision', $receipt->revision)
            ->assertJsonCount(2, 'receipts.0.lines')
            ->assertJsonPath('receipts.0.lines.0.id', $lines[0])
            ->assertJsonPath('receipts.0.lines.0.expected_qty', 8)
            ->assertJsonPath('receipts.0.lines.0.default_sale_price', 95000)
            ->assertJsonMissingPath('receipts.0.lines.0.suggested_default_sale_price')
            ->assertJsonPath('receipts.0.lines.0.product.name', 'Su su')
            ->assertJsonCount(2, 'receipts.0.lines.0.product.packagings')
            ->assertJsonPath('receipts.0.lines.0.lot_preview.id', -$lines[0])
            ->assertJsonPath('receipts.0.lines.0.lot_preview.receipt_code', 'PN-081226-03')
            ->assertJsonPath('receipts.0.lines.0.lot_preview.remaining_qty', 80)
            ->assertJsonPath('receipts.0.lines.0.lot_preview.default_sale_price', 95000)
            ->assertJsonPath('receipts.0.lines.0.lot_preview.sale_options.0.max_quantity', 8)
            ->assertJsonPath('receipts.0.lines.0.lot_preview.sale_options.0.suggested_price', 95000)
            ->assertJsonPath('receipts.0.lines.1.lot_preview.id', -$lines[1])
            // Bắp cải không có giá thương lái: lô xem trước chưa có giá, không lấy giá lô cũ.
            ->assertJsonPath('receipts.0.lines.1.lot_preview.default_sale_price', null)
            ->assertJsonPath('receipts.0.lines.1.lot_preview.sale_options.0.suggested_price', null);

        // Nhận đủ số trên phiếu, không gõ giá: lô thật giống lô xem trước, chỉ khác mã lô.
        $this->postJson('/api/v1/receipts/'.$receipt->id.'/receive', [
            'lines' => [
                ['line_id' => $lines[0], 'received_qty' => 8],
                ['line_id' => $lines[1], 'received_qty' => 50],
            ],
            'revision' => $receipt->revision,
        ])->assertOk();

        $lot = Lot::query()->where('receipt_line_id', $lines[0])->sole();
        $real = collect($this->getJson('/api/v1/sell/products/'.$this->products['Su su']->id)->json('lots'))
            ->firstWhere('id', $lot->id);
        $preview = $res->json('receipts.0.lines.0.lot_preview');
        $this->assertSame([...$preview, 'id' => $lot->id], $real);

        // Phiếu đã nhận thì không còn trong bản chụp.
        $this->getJson('/api/v1/offline/snapshot')->assertOk()->assertJsonPath('receipts', []);
    }

    public function test_a_return_recorded_offline_is_refused_when_the_refund_differs(): void
    {
        $sale = $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => 285000,
            'lines' => [['lot_id' => $this->lots['Su su']->id, 'quantity' => 3, 'unit_price' => 95000]],
        ])->assertCreated()->json('data');
        $url = '/api/v1/sales/'.$sale['id'].'/returns';
        $line = $sale['lines'][0]['id'];

        // Lúc mất mạng vựa trả lại khách 95.000 cho 1 bịch, máy chủ tính đúng số đó.
        $this->postJson($url, [
            'lines' => [['sale_line_id' => $line, 'quantity' => 1]],
            'expected_refund' => 95000,
        ])->assertCreated()->assertJsonPath('data.cash_refund_amount', 95000);

        // Số tiền khác (máy khác đã sửa đơn): không lưu, hàng không nhập lại.
        $this->postJson($url, [
            'lines' => [['sale_line_id' => $line, 'quantity' => 1]],
            'expected_refund' => 90000,
        ])->assertStatus(409)
            ->assertJsonPath('code', 'REFUND_AMOUNT_DIFFERS')
            ->assertJsonPath('meta.cash_refund_amount', 95000)
            ->assertJsonPath('meta.expected_refund', 90000);

        $this->assertSame(1, SaleReturn::query()->count());
        $this->assertSame(100000, $this->remaining('Su su'));
    }

    public function test_an_order_sent_after_the_network_came_back_keeps_the_device_time(): void
    {
        $id = $this->postJson('/api/v1/sales', $this->designOrder(2000000) + [
            // 12:10 giờ Việt Nam, trước giờ máy chủ nhận (13:42).
            'offline_at' => '2026-12-08T05:10:00Z',
            'expected_change' => 0,
        ])
            ->assertCreated()
            ->assertJsonPath('data.offline_at', '2026-12-08T12:10:00+07:00')
            ->assertJsonPath('data.created_at', '2026-12-08T13:42:00+07:00')
            ->assertJsonPath('data.change_amount', 0)
            ->json('data.id');

        // Phần tiền dư trừ vào nợ cũ cũng mang giờ lúc mất mạng.
        $collection = DebtCollection::query()->where('sale_id', $id)->sole();
        $this->assertSame(485000, $collection->amount);
        $this->assertSame('2026-12-08 12:10', $collection->offline_at?->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i'));

        $small = [
            'customer_id' => null,
            'cash_given' => 95000,
            'lines' => [['lot_id' => $this->lots['Su su']->id, 'quantity' => 1, 'unit_price' => 95000]],
        ];

        // Đơn gửi ngay lúc bán thì không có giờ mất mạng.
        $this->postJson('/api/v1/sales', $small)
            ->assertCreated()
            ->assertJsonPath('data.offline_at', null);

        // Giờ có múi +07:00 giữ đúng giờ đồng hồ ở chợ.
        $this->postJson('/api/v1/sales', $small + ['offline_at' => '2026-12-08T12:20:00+07:00'])
            ->assertCreated()
            ->assertJsonPath('data.offline_at', '2026-12-08T12:20:00+07:00');

        // Đồng hồ máy chạy nhanh: lấy giờ máy chủ.
        $this->postJson('/api/v1/sales', $small + ['offline_at' => '2026-12-08T20:00:00+07:00'])
            ->assertCreated()
            ->assertJsonPath('data.offline_at', '2026-12-08T13:42:00+07:00');
    }

    public function test_an_order_sent_again_with_the_same_key_is_saved_only_once(): void
    {
        $body = $this->designOrder(2000000) + ['offline_at' => '2026-12-08T12:10:00+07:00', 'expected_change' => 0];
        $headers = ['Idempotency-Key' => 'b3f1c2a4-0000-4000-8000-000000000001'];

        $first = $this->postJson('/api/v1/sales', $body, $headers)->assertCreated();
        // Lần gửi trước mất phản hồi, app gửi lại đúng mã đó.
        $again = $this->postJson('/api/v1/sales', $body, $headers)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.id'), $again->json('data.id'));
        $this->assertSame(1, Sale::query()->count());
        $this->assertSame(40000, $this->remaining('Cà tím'));
    }

    public function test_an_offline_order_is_refused_when_the_customer_debt_changed_the_change_given(): void
    {
        // Lúc mất mạng app thấy khách nợ 18.400.000: tiền dư 485.000 trừ hết vào nợ, không trả lại.
        // Trong lúc đó máy khác thu nợ, khách chỉ còn nợ 100.000.
        $this->customer->forceFill(['debt_balance' => 100000])->save();

        $this->postJson('/api/v1/sales', $this->designOrder(2000000) + ['offline_at' => '2026-12-08T12:10:00+07:00', 'expected_change' => 0])
            ->assertStatus(409)
            ->assertJsonPath('code', 'CHANGE_AMOUNT_DIFFERS')
            ->assertJsonPath('meta.change_amount', 385000)
            ->assertJsonPath('meta.expected_change', 0)
            ->assertJsonPath('meta.debt_payment_amount', 100000)
            ->assertJsonPath('meta.debt_before', 100000);

        $this->assertSame(0, Sale::query()->count());
        $this->assertSame(80000, $this->remaining('Cà tím'));

        // Vựa mở lại đơn, lưu bằng số đúng.
        $this->postJson('/api/v1/sales', $this->designOrder(2000000) + ['expected_change' => 385000])
            ->assertCreated()
            ->assertJsonPath('data.change_amount', 385000);
    }

    public function test_an_offline_order_is_refused_when_another_device_sold_the_lot(): void
    {
        // Máy khác bán gần hết lô cà tím (còn 1 thùng) trong lúc máy này mất mạng.
        $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => 1020000,
            'lines' => [['lot_id' => $this->lots['Cà tím']->id, 'quantity' => 3, 'unit_price' => 340000]],
        ])->assertCreated();

        $this->postJson('/api/v1/sales', $this->designOrder(2000000) + ['offline_at' => '2026-12-08T12:10:00+07:00', 'expected_change' => 0])
            ->assertStatus(409)
            ->assertJsonPath('code', 'LOT_INSUFFICIENT')
            ->assertJsonPath('meta.lot_id', $this->lots['Cà tím']->id)
            ->assertJsonPath('meta.remaining_qty', 20);

        $this->assertSame(1, Sale::query()->count());
    }

    public function test_a_collection_sent_after_the_network_came_back_keeps_the_device_time(): void
    {
        $url = '/api/v1/customers/'.$this->customer->id.'/collections';

        $this->postJson($url, ['amount' => 3000000, 'offline_at' => '2026-12-08T12:30:00+07:00'])
            ->assertCreated()
            ->assertJsonPath('data.offline_at', '2026-12-08T12:30:00+07:00')
            ->assertJsonPath('customer.debt_balance', 15400000);

        // Nợ đã giảm ở máy khác: thu quá nợ thì vẫn không cho, như khi có mạng.
        $this->postJson($url, ['amount' => 16000000, 'offline_at' => '2026-12-08T12:35:00+07:00'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'COLLECTION_EXCEEDS_DEBT')
            ->assertJsonPath('meta.debt_balance', 15400000);

        $this->assertSame(15400000, Customer::query()->findOrFail($this->customer->id)->debt_balance);
    }
}
