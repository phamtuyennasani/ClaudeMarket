<?php

namespace Tests\Feature\Api;

use App\Models\DebtCollection;
use App\Models\Sale;

/**
 * Hình thức trả (tiền mặt, chuyển khoản) khi bán và khi thu nợ, và cách chốt ca tách hai khoản.
 */
class PaymentMethodTest extends MarketTestCase
{
    public function test_an_order_paid_by_transfer_keeps_its_method_and_cash_stays_the_default(): void
    {
        $this->postJson('/api/v1/sales/quote', $this->designOrder(1000000) + ['payment_method' => 'transfer'])
            ->assertOk()
            ->assertJsonPath('payment_method', 'transfer')
            ->assertJsonPath('paid_amount', 1000000);

        $this->postJson('/api/v1/sales', $this->designOrder(1000000) + ['payment_method' => 'transfer'])
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'transfer')
            ->assertJsonPath('data.payment_method_label', 'Chuyển khoản');

        // App cũ không gửi hình thức: vẫn là tiền mặt.
        $this->postJson('/api/v1/sales', $this->designOrder(500000))
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'cash');

        $this->postJson('/api/v1/sales', $this->designOrder(500000) + ['payment_method' => 'card'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('payment_method');
    }

    public function test_a_transfer_cannot_be_bigger_than_the_order_plus_the_old_debt(): void
    {
        $retail = $this->designOrder(2000000);
        unset($retail['customer_id']);

        // Khách lẻ chuyển dư thì sạp phải thối tiền mặt: không cho.
        $this->postJson('/api/v1/sales/quote', $retail + ['payment_method' => 'transfer'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'TRANSFER_OVERPAID')
            ->assertJsonPath('meta.max_amount', 1515000);
        $this->postJson('/api/v1/sales', $retail + ['payment_method' => 'transfer'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'TRANSFER_OVERPAID');
        $this->assertSame(0, Sale::query()->count());

        // Tiền mặt thì vẫn thối như trước.
        $this->postJson('/api/v1/sales/quote', $retail)
            ->assertOk()
            ->assertJsonPath('change_amount', 485000);

        // Khách sỉ chuyển dư thì phần dư trừ vào nợ cũ, cũng tính là chuyển khoản.
        $this->postJson('/api/v1/sales', $this->designOrder(2000000) + ['payment_method' => 'transfer'])
            ->assertCreated()
            ->assertJsonPath('data.change_amount', 0);
        $collection = DebtCollection::query()->sole();
        $this->assertSame(485000, $collection->amount);
        $this->assertSame('transfer', $collection->payment_method->value);
    }

    public function test_a_debt_collection_records_its_method_and_an_edit_can_change_it(): void
    {
        $url = '/api/v1/customers/'.$this->customer->id.'/collections';

        $id = $this->postJson($url, ['amount' => 3000000, 'payment_method' => 'transfer'])
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'transfer')
            ->assertJsonPath('data.payment_method_label', 'Chuyển khoản')
            ->json('data.id');

        // Sửa số tiền mà không gửi hình thức thì giữ hình thức cũ.
        $this->putJson('/api/v1/collections/'.$id, ['amount' => 2500000])
            ->assertOk()
            ->assertJsonPath('data.payment_method', 'transfer');

        $this->putJson('/api/v1/collections/'.$id, ['amount' => 2500000, 'payment_method' => 'cash'])
            ->assertOk()
            ->assertJsonPath('data.payment_method', 'cash');

        $this->postJson($url, ['amount' => 1000000])
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'cash');
    }

    public function test_the_count_sheet_splits_the_money_into_cash_and_transfer(): void
    {
        $collections = '/api/v1/customers/'.$this->customer->id.'/collections';

        // Đơn trả tiền mặt 1.000.000đ, đơn chuyển khoản 1.515.000đ.
        $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated();
        $this->postJson('/api/v1/sales', $this->designOrder(1515000) + ['payment_method' => 'transfer'])->assertCreated();
        // Thu nợ chuyển khoản 2.000.000đ, tiền mặt 300.000đ.
        $this->postJson($collections, ['amount' => 2000000, 'payment_method' => 'transfer'])->assertCreated();
        $this->postJson($collections, ['amount' => 300000])->assertCreated();

        $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()
            ->assertJsonPath('stats.collected', 4815000)
            ->assertJsonPath('stats.sales_paid', 2515000)
            ->assertJsonPath('stats.debt_collected', 2300000)
            ->assertJsonPath('stats.cash_collected', 1300000)
            ->assertJsonPath('stats.transfer_collected', 3515000);
    }

    public function test_reversing_a_transfer_collection_takes_it_off_the_transfer_of_the_reversing_shift(): void
    {
        $id = $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', [
            'amount' => 2000000,
            'payment_method' => 'transfer',
        ])->assertCreated()->json('data.id');

        $this->closeShiftCleanly();

        $this->postJson('/api/v1/collections/'.$id.'/reverse', ['reason' => 'Ghi nhầm khách'])->assertOk();

        $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()
            ->assertJsonPath('stats.debt_collected', -2000000)
            ->assertJsonPath('stats.cash_collected', 0)
            ->assertJsonPath('stats.transfer_collected', -2000000);
    }
}
