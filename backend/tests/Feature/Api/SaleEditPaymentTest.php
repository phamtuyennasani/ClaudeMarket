<?php

namespace Tests\Feature\Api;

use App\Models\ActivityLog;
use App\Models\BankTransfer;
use App\Models\Customer;
use App\Models\DebtCollection;
use App\Models\Sale;

/**
 * Sửa đơn: ghi lại số khách sỉ đã trả và hình thức trả khi lúc bán bấm nhầm (`paid_amount`, `payment_method`).
 * Đơn mẫu 1.515.000đ, khách có nợ cũ 18.400.000đ.
 */
class SaleEditPaymentTest extends MarketTestCase
{
    /** @return array<string, mixed> */
    private function sell(int $given, string $method = 'cash', ?Customer $customer = null): array
    {
        return $this->postJson('/api/v1/sales', $this->designOrder($given, $customer?->id) + ['payment_method' => $method])
            ->assertCreated()->json('data');
    }

    /**
     * Nội dung sửa đơn, giữ nguyên các dòng hàng.
     *
     * @param  array<string, mixed>  $sale
     * @param  array<string, mixed>  $payment
     * @return array<string, mixed>
     */
    private function body(array $sale, array $payment): array
    {
        return ['lines' => array_map(fn (array $l): array => ['id' => $l['id'], 'quantity' => $l['quantity']], $sale['lines'])] + $payment;
    }

    public function test_a_paid_order_can_be_turned_into_debt(): void
    {
        $sale = $this->sell(1515000, 'transfer');

        $this->putJson('/api/v1/sales/'.$sale['id'], $this->body($sale, ['paid_amount' => 0, 'payment_method' => 'cash']))->assertOk()
            ->assertJsonPath('data.total_amount', 1515000)
            ->assertJsonPath('data.paid_amount', 0)
            ->assertJsonPath('data.debt_amount', 1515000)
            ->assertJsonPath('data.cash_given', 0)
            ->assertJsonPath('data.payment_status', 'debt')
            ->assertJsonPath('data.payment_method', 'cash')
            ->assertJsonPath('data.transfer', null)
            // Bấm nhầm thì không có tiền nào trả lại khách.
            ->assertJsonPath('cash_refund_amount', 0)
            ->assertJsonPath('debt_offset_amount', 0)
            ->assertJsonPath('debt_change', 1515000)
            ->assertJsonPath('debt_after', 19915000);

        $this->assertDatabaseHas('debt_entries', ['sale_id' => $sale['id'], 'type' => 'sale', 'amount' => 1515000, 'balance_after' => 19915000]);
        $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()
            ->assertJsonPath('stats.revenue', 1515000)
            ->assertJsonPath('stats.collected', 0);

        $log = ActivityLog::query()->where('action', 'sale.updated')->sole();
        $this->assertSame('Tổng 1.515.000đ, đã trả 1.515.000đ chuyển khoản, nợ 0đ', $log->before_text);
        $this->assertSame('Tổng 1.515.000đ, đã trả 0đ, nợ 1.515.000đ', $log->after_text);
        $this->assertTrue($log->properties['payment_corrected']);
    }

    public function test_a_debt_order_can_be_turned_into_a_paid_one(): void
    {
        $sale = $this->sell(0);

        $this->putJson('/api/v1/sales/'.$sale['id'], $this->body($sale, ['paid_amount' => 1515000, 'payment_method' => 'transfer']))->assertOk()
            ->assertJsonPath('data.paid_amount', 1515000)
            ->assertJsonPath('data.debt_amount', 0)
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.payment_method', 'transfer')
            // Đơn thành chuyển khoản thì app hiện được mã QR, chờ tiền về.
            ->assertJsonPath('data.transfer.status', 'waiting')
            ->assertJsonPath('data.transfer.expected_amount', 1515000)
            ->assertJsonPath('debt_change', -1515000)
            ->assertJsonPath('debt_after', 18400000);

        $this->assertDatabaseMissing('debt_entries', ['sale_id' => $sale['id']]);
        $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()
            ->assertJsonPath('stats.cash_collected', 0)
            ->assertJsonPath('stats.transfer_collected', 1515000);
    }

    public function test_a_wrong_part_payment_is_fixed_without_touching_the_old_debt(): void
    {
        $sale = $this->sell(1000000);
        $body = $this->body($sale, ['paid_amount' => 400000]);

        // Tính thử ra đúng số sẽ lưu và không ghi gì. Không gửi hình thức thì giữ hình thức cũ.
        $this->postJson('/api/v1/sales/'.$sale['id'].'/quote', $body)->assertOk()
            ->assertJsonPath('paid_amount', 400000)
            ->assertJsonPath('debt_amount', 1115000)
            ->assertJsonPath('payment_status', 'partial')
            ->assertJsonPath('debt_after', 19515000);
        $this->assertSame(1000000, Sale::query()->findOrFail($sale['id'])->paid_amount);
        $this->assertSame(18915000, $this->customer->refresh()->debt_balance);

        // Nợ cũ 18.400.000đ cộng phần còn thiếu 1.115.000đ, không lần thu nợ nào sinh ra.
        $this->putJson('/api/v1/sales/'.$sale['id'], $body)->assertOk()
            ->assertJsonPath('data.cash_given', 400000)
            ->assertJsonPath('data.payment_method', 'cash')
            ->assertJsonPath('debt_after', 19515000);
        $this->assertSame(0, DebtCollection::query()->count());
    }

    public function test_the_paid_amount_can_be_fixed_together_with_the_goods(): void
    {
        $sale = $this->sell(1515000);
        $caTim = collect($sale['lines'])->firstWhere('product_name', 'Cà tím');

        // Còn một thùng Cà tím 340.000đ, khách mới trả 300.000đ.
        $this->putJson('/api/v1/sales/'.$sale['id'], [
            'lines' => [['id' => $caTim['id'], 'quantity' => 1]],
            'paid_amount' => 300000,
            'payment_method' => 'cash',
        ])->assertOk()
            ->assertJsonPath('data.total_amount', 340000)
            ->assertJsonPath('data.paid_amount', 300000)
            ->assertJsonPath('data.debt_amount', 40000)
            ->assertJsonPath('cash_refund_amount', 0)
            ->assertJsonPath('debt_after', 18440000);

        $this->getJson('/api/v1/shifts/current')->assertOk()->assertJsonPath('stats.collected', 300000);
    }

    public function test_the_paid_amount_is_checked(): void
    {
        $sale = $this->sell(1000000);
        $url = '/api/v1/sales/'.$sale['id'];

        $this->putJson($url, $this->body($sale, ['paid_amount' => 1515001]))
            ->assertStatus(422)->assertJsonPath('code', 'PAID_EXCEEDS_TOTAL')->assertJsonPath('meta.max_amount', 1515000);
        $this->putJson($url, $this->body($sale, ['paid_amount' => 0, 'extra_cash' => 1000]))
            ->assertStatus(422)->assertJsonValidationErrors('extra_cash');
        $this->putJson($url, $this->body($sale, ['payment_method' => 'transfer']))
            ->assertStatus(422)->assertJsonValidationErrors('paid_amount');

        // Khách lẻ luôn trả đủ, không ghi nợ được.
        $order = $this->designOrder(1515000);
        unset($order['customer_id']);
        $retail = $this->postJson('/api/v1/sales', $order)->assertCreated()->json('data');
        $this->putJson('/api/v1/sales/'.$retail['id'], $this->body($retail, ['paid_amount' => 0]))
            ->assertStatus(422)->assertJsonPath('code', 'RETAIL_MUST_PAY_FULL');

        $this->assertSame(18915000, $this->customer->refresh()->debt_balance);
        $this->assertSame(0, ActivityLog::query()->where('action', 'sale.updated')->count());
    }

    public function test_money_that_also_paid_old_debt_follows_the_method_and_must_be_reversed_before_paying_less(): void
    {
        // Khách đưa 2.000.000đ: đủ đơn, dư 485.000đ trừ nợ cũ.
        $sale = $this->sell(2000000);
        $url = '/api/v1/sales/'.$sale['id'];

        // Chỉ đổi hình thức: cả 2.000.000đ thành chuyển khoản.
        $this->putJson($url, $this->body($sale, ['paid_amount' => 1515000, 'payment_method' => 'transfer']))->assertOk()
            ->assertJsonPath('data.cash_given', 2000000)
            ->assertJsonPath('data.debt_payment_amount', 485000)
            ->assertJsonPath('debt_change', 0);
        $collection = DebtCollection::query()->sole();
        $this->assertSame('transfer', $collection->payment_method->value);
        $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()
            ->assertJsonPath('stats.cash_collected', 0)
            ->assertJsonPath('stats.transfer_collected', 2000000);

        $this->putJson($url, $this->body($sale, ['paid_amount' => 0]))
            ->assertStatus(409)->assertJsonPath('code', 'SALE_HAS_DEBT_PAYMENT')->assertJsonPath('meta.debt_payment_amount', 485000);

        $this->postJson('/api/v1/collections/'.$collection->id.'/reverse', ['reason' => 'Bấm nhầm'])->assertOk();
        $this->putJson($url, $this->body($sale, ['paid_amount' => 0]))->assertOk()
            ->assertJsonPath('data.cash_given', 0)
            ->assertJsonPath('data.payment_method', 'cash')
            ->assertJsonPath('debt_after', 18400000 + 1515000);
        $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()
            ->assertJsonPath('stats.collected', 0)
            ->assertJsonPath('stats.cash_collected', 0)
            ->assertJsonPath('stats.transfer_collected', 0);
    }

    public function test_a_debt_already_collected_cannot_be_turned_into_paid_again(): void
    {
        $buyer = $this->makeCustomer($this->stall, 'Khách mới');
        $sale = $this->sell(0, 'cash', $buyer);
        $this->postJson('/api/v1/customers/'.$buyer->id.'/collections', ['amount' => 1515000])->assertCreated();

        // Đã thu ở Thu nợ rồi: ghi thêm lần trả nữa thì một khoản tiền tính hai lần.
        $this->putJson('/api/v1/sales/'.$sale['id'], $this->body($sale, ['paid_amount' => 1515000]))
            ->assertStatus(422)->assertJsonPath('code', 'DEBT_WOULD_BE_NEGATIVE');
        $this->assertSame(1515000, Sale::query()->findOrFail($sale['id'])->debt_amount);
        $this->assertSame(0, $buyer->refresh()->debt_balance);
    }

    public function test_money_the_bank_reported_stays_on_the_order(): void
    {
        $sale = $this->sell(1515000, 'transfer');
        $url = '/api/v1/sales/'.$sale['id'];
        BankTransfer::query()->create([
            'provider' => 'sepay', 'provider_id' => 1, 'transfer_type' => 'in', 'amount' => 1000000,
            'stall_id' => $this->stall->id, 'sale_id' => $sale['id'], 'matched_code' => $sale['code'],
            'status' => BankTransfer::MATCHED, 'transacted_at' => now(), 'payload' => [],
        ]);

        foreach ([['paid_amount' => 0], ['paid_amount' => 1515000, 'payment_method' => 'cash'], ['paid_amount' => 900000]] as $payment) {
            $this->putJson($url, $this->body($sale, $payment))
                ->assertStatus(409)->assertJsonPath('code', 'SALE_TRANSFER_RECEIVED')->assertJsonPath('meta.received_amount', 1000000);
        }

        // Mới về 1.000.000đ thì ghi lại đúng số đó được, phần thiếu vào nợ.
        $this->putJson($url, $this->body($sale, ['paid_amount' => 1000000]))->assertOk()
            ->assertJsonPath('data.debt_amount', 515000)
            ->assertJsonPath('data.transfer.status', 'received');
    }
}
