<?php

namespace Tests\Feature\Api;

use App\Models\Stall;

class DebtTest extends MarketTestCase
{
    public function test_customer_list_filters_owing_customers_and_searches_by_name_or_phone(): void
    {
        $this->makeCustomer($this->stall, 'Chị Hạnh', '0939555472');
        $this->makeCustomer($this->stall, 'Quán phở Hồng', '0902555761', 9750000);
        $this->makeCustomer(Stall::create(['code' => 'A2', 'name' => 'Sạp A2']), 'Khách sạp khác', '0900555000', 500000);

        $this->getJson('/api/v1/customers?filter=owing')
            ->assertOk()
            ->assertJsonPath('summary.owing_count', 2)
            ->assertJsonPath('summary.all_count', 3)
            ->assertJsonPath('summary.total_debt', 28150000)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Quán cơm Út Mười')
            ->assertJsonPath('data.0.initials', 'ÚM');

        $this->getJson('/api/v1/customers?q=pho hong')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/customers?q=0939 555')->assertOk()->assertJsonPath('data.0.name', 'Chị Hạnh');
    }

    public function test_adding_a_customer_starts_at_zero_debt_and_rejects_a_duplicate_phone(): void
    {
        $this->postJson('/api/v1/customers', ['name' => 'Quán bún Cô Ba', 'phone' => '0907 555 318', 'note' => 'Giao cổng sau'])
            ->assertCreated()
            ->assertJsonPath('data.debt_balance', 0)
            ->assertJsonPath('data.phone', '0907555318');

        $this->postJson('/api/v1/customers', ['name' => 'Trùng số', 'phone' => '0907555318'])
            ->assertStatus(422)->assertJsonPath('code', 'CUSTOMER_PHONE_TAKEN');
    }

    public function test_a_customer_with_debt_cannot_be_stopped(): void
    {
        $this->patchJson('/api/v1/customers/'.$this->customer->id, ['is_active' => false])
            ->assertStatus(409)->assertJsonPath('code', 'CUSTOMER_HAS_DEBT');

        $clean = $this->makeCustomer($this->stall, 'Chị Hạnh');
        $this->patchJson('/api/v1/customers/'.$clean->id, ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);

        $this->postJson('/api/v1/sales', $this->designOrder(1515000, $clean->id))
            ->assertStatus(422)->assertJsonPath('code', 'CUSTOMER_INACTIVE');
    }

    public function test_collecting_debt_reduces_the_balance_and_cannot_exceed_it(): void
    {
        $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 18400001])
            ->assertStatus(422)->assertJsonPath('code', 'COLLECTION_EXCEEDS_DEBT');

        $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 3000000])
            ->assertCreated()
            ->assertJsonPath('data.amount', 3000000)
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonPath('customer.debt_balance', 15400000);

        $this->getJson('/api/v1/customers/'.$this->customer->id)
            ->assertOk()
            ->assertJsonPath('data.debt_balance', 15400000)
            ->assertJsonPath('shift.collected', 3000000)
            ->assertJsonPath('shift.collections_count', 1)
            ->assertJsonPath('ledger.0.type', 'collection')
            ->assertJsonPath('ledger.0.amount', -3000000)
            ->assertJsonPath('ledger.0.balance_after', 15400000)
            ->assertJsonPath('ledger.0.user', 'Trần Thị Mai');

        $this->getJson('/api/v1/shifts/current')->assertOk()->assertJsonPath('stats.collected', 3000000);
    }

    public function test_a_collection_is_editable_in_its_shift_and_later_can_only_be_reversed(): void
    {
        $id = $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 3000000])
            ->assertCreated()->json('data.id');

        $this->putJson('/api/v1/collections/'.$id, ['amount' => 2500000])
            ->assertOk()
            ->assertJsonPath('data.amount', 2500000)
            ->assertJsonPath('customer.debt_balance', 15900000);

        $this->assertDatabaseHas('debt_entries', ['collection_id' => $id, 'amount' => -2500000, 'balance_after' => 15900000]);

        $this->closeShiftCleanly();

        $this->putJson('/api/v1/collections/'.$id, ['amount' => 1000000])
            ->assertStatus(409)->assertJsonPath('code', 'COLLECTION_SHIFT_CLOSED');

        $this->postJson('/api/v1/collections/'.$id.'/reverse', [])->assertStatus(422);

        $this->postJson('/api/v1/collections/'.$id.'/reverse', ['reason' => 'Ghi nhầm khách'])
            ->assertOk()
            ->assertJsonPath('data.is_reversed', true)
            ->assertJsonPath('customer.debt_balance', 18400000);

        $this->postJson('/api/v1/collections/'.$id.'/reverse', ['reason' => 'Bấm lại'])
            ->assertStatus(409)->assertJsonPath('code', 'COLLECTION_REVERSED');

        // Bút toán đảo ghi vào ca đang mở: tiền đã thu của ca mới giảm đúng số đã đảo.
        $this->getJson('/api/v1/customers/'.$this->customer->id)
            ->assertOk()
            ->assertJsonPath('ledger.0.type', 'collection_reversal')
            ->assertJsonPath('ledger.0.amount', 2500000)
            ->assertJsonPath('ledger.0.in_open_shift', true)
            ->assertJsonPath('ledger.1.collection.is_reversed', true);

        $this->getJson('/api/v1/shifts/current')->assertOk()->assertJsonPath('stats.debt_collected', -2500000);
    }

    public function test_an_edit_that_would_push_the_balance_below_zero_is_refused(): void
    {
        $sale = $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated()->json('data');

        // Thu hết nợ, kể cả 515.000đ vừa ghi từ đơn.
        $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 18915000])->assertCreated();

        // Giảm đơn lúc này sẽ làm nợ âm nên bị từ chối, đơn giữ nguyên.
        $this->putJson('/api/v1/sales/'.$sale['id'], [
            'lines' => [['id' => $sale['lines'][0]['id'], 'quantity' => 2], ['id' => $sale['lines'][1]['id'], 'quantity' => 5]],
        ])->assertStatus(422)->assertJsonPath('code', 'DEBT_WOULD_BE_NEGATIVE');

        $this->assertSame(0, $this->customer->refresh()->debt_balance);
        $this->assertSame(112000, $this->remaining('Bắp cải'));
    }

    public function test_another_stalls_customer_is_invisible(): void
    {
        $foreign = $this->makeCustomer(Stall::create(['code' => 'A2', 'name' => 'Sạp A2']), 'Khách sạp khác', null, 500000);

        $this->getJson('/api/v1/customers/'.$foreign->id)->assertNotFound();
        $this->postJson('/api/v1/customers/'.$foreign->id.'/collections', ['amount' => 100000])
            ->assertStatus(422)->assertJsonPath('code', 'CUSTOMER_NOT_FOUND');
        $this->postJson('/api/v1/sales', $this->designOrder(0, $foreign->id))
            ->assertStatus(422)->assertJsonPath('code', 'CUSTOMER_NOT_FOUND');
    }
}
