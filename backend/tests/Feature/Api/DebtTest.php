<?php

namespace Tests\Feature\Api;

use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Models\Stall;
use App\Models\User;
use App\Services\DebtService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

class DebtTest extends MarketTestCase
{
    public function test_customer_list_filters_owing_customers_and_searches_by_name_or_phone(): void
    {
        $this->makeCustomer($this->stall, 'Chị Hạnh', '0939555472');
        $this->makeCustomer($this->stall, 'Quán phở Hồng', '0902555761', 9750000);
        $this->makeCustomer(Stall::create(['code' => 'A2', 'name' => 'Sạp A2']), 'Khách vựa khác', '0900555000', 500000);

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

    public function test_adding_a_customer_with_an_opening_debt_starts_the_ledger_at_that_amount(): void
    {
        $id = $this->postJson('/api/v1/customers', ['name' => 'Chị Hạnh', 'opening_debt' => 2750000])
            ->assertCreated()
            ->assertJsonPath('data.debt_balance', 2750000)
            ->assertJsonPath('data.opening_debt', 2750000)
            ->json('data.id');

        $this->getJson('/api/v1/customers/'.$id)
            ->assertOk()
            ->assertJsonPath('ledger.0.type', 'opening')
            ->assertJsonPath('ledger.0.label', 'Nợ ban đầu')
            ->assertJsonPath('ledger.0.amount', 2750000)
            ->assertJsonPath('ledger.0.in_open_shift', false)
            // Nợ ban đầu không phải nợ phát sinh trong ca.
            ->assertJsonPath('shift.new_debt', 0);

        $this->postJson('/api/v1/customers/'.$id.'/collections', ['amount' => 750000])
            ->assertCreated()->assertJsonPath('customer.debt_balance', 2000000);

        $this->postJson('/api/v1/customers', ['name' => 'Không nhập', 'opening_debt' => null])
            ->assertCreated()->assertJsonPath('data.debt_balance', 0)->assertJsonPath('data.opening_debt', 0);
        $this->postJson('/api/v1/customers', ['name' => 'Số âm', 'opening_debt' => -5])
            ->assertStatus(422)->assertJsonValidationErrors('opening_debt');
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

    public function test_a_collection_note_is_kept_changed_and_cleared(): void
    {
        $id = $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 3000000, 'note' => 'Anh Tư trả giùm'])
            ->assertCreated()
            ->assertJsonPath('data.note', 'Anh Tư trả giùm')
            ->json('data.id');
        $ledger = fn () => $this->getJson('/api/v1/customers/'.$this->customer->id)->assertOk();
        $ledger()->assertJsonPath('ledger.0.note', 'Anh Tư trả giùm')->assertJsonPath('ledger.0.collection.note', 'Anh Tư trả giùm');

        // App cũ chỉ gửi số tiền: giữ ghi chú.
        $this->putJson('/api/v1/collections/'.$id, ['amount' => 2500000])->assertOk()->assertJsonPath('data.note', 'Anh Tư trả giùm');

        // Đổi ghi chú thì dòng sổ nợ đổi theo.
        $this->putJson('/api/v1/collections/'.$id, ['amount' => 2500000, 'note' => 'Chị Năm trả'])->assertOk()->assertJsonPath('data.note', 'Chị Năm trả');
        $ledger()->assertJsonPath('ledger.0.note', 'Chị Năm trả')->assertJsonPath('ledger.0.amount', -2500000);

        // Xóa trống ô ghi chú thì bỏ ghi chú.
        $this->putJson('/api/v1/collections/'.$id, ['amount' => 2500000, 'note' => ''])->assertOk()->assertJsonPath('data.note', null);
        $ledger()->assertJsonPath('ledger.0.note', null)->assertJsonPath('ledger.0.collection.note', null);
    }

    public function test_reversing_the_latest_collection_moves_last_collected_back_to_the_one_still_valid(): void
    {
        $first = $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 1000000])
            ->assertCreated()->json('data.created_at');

        Date::setTestNow(CarbonImmutable::parse('2026-12-08 15:00:00', 'Asia/Ho_Chi_Minh'));
        $second = $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 500000])
            ->assertCreated()->json('data.id');

        $this->getJson('/api/v1/customers/'.$this->customer->id)
            ->assertJsonPath('data.last_collected_at', '2026-12-08T15:00:00+07:00');

        $this->postJson('/api/v1/collections/'.$second.'/reverse', ['reason' => 'Ghi nhầm số'])->assertOk();

        $this->getJson('/api/v1/customers/'.$this->customer->id)
            ->assertJsonPath('data.last_collected_at', $first);
        $this->getJson('/api/v1/customers?filter=owing')
            ->assertJsonPath('data.0.last_collected_at', $first);
    }

    public function test_customer_list_shows_the_latest_debt_order_and_the_latest_valid_collection(): void
    {
        $other = $this->makeCustomer($this->stall, 'Chị Hạnh', '0939555472');

        $this->getJson('/api/v1/customers?filter=all')
            ->assertOk()
            ->assertJsonPath('data.0.last_debt_sale', null)
            ->assertJsonPath('data.0.last_collection', null)
            ->assertJsonPath('data.1.id', $other->id)
            ->assertJsonPath('data.1.last_debt_sale', null);

        // Đơn ghi nợ 515.000đ lúc 13:42, rồi đơn trả đủ lúc 14:00 (không phải đơn ghi nợ).
        $debtSale = $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated()->json('data');
        Date::setTestNow(CarbonImmutable::parse('2026-12-08 14:00:00', 'Asia/Ho_Chi_Minh'));
        $this->postJson('/api/v1/sales', [
            'customer_id' => $this->customer->id,
            'cash_given' => 24000,
            'lines' => [['lot_id' => $this->lots['Bắp cải']->id, 'quantity' => 2, 'unit_price' => 12000]],
        ])->assertCreated();

        // Thu 2.500.000đ lúc 15:00, rồi thu 1.000.000đ lúc 16:00 và đảo lần sau.
        Date::setTestNow(CarbonImmutable::parse('2026-12-08 15:00:00', 'Asia/Ho_Chi_Minh'));
        $kept = $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 2500000])
            ->assertCreated()->json('data.id');
        Date::setTestNow(CarbonImmutable::parse('2026-12-08 16:00:00', 'Asia/Ho_Chi_Minh'));
        $reversed = $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 1000000])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/v1/collections/'.$reversed.'/reverse', ['reason' => 'Ghi nhầm số'])->assertOk();

        $this->getJson('/api/v1/customers?filter=owing')
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->customer->id)
            ->assertJsonPath('data.0.last_debt_sale.id', $debtSale['id'])
            ->assertJsonPath('data.0.last_debt_sale.code', $debtSale['code'])
            ->assertJsonPath('data.0.last_debt_sale.created_at', '2026-12-08T13:42:00+07:00')
            ->assertJsonPath('data.0.last_debt_sale.debt_amount', 515000)
            ->assertJsonPath('data.0.last_collection.id', $kept)
            ->assertJsonPath('data.0.last_collection.created_at', '2026-12-08T15:00:00+07:00')
            ->assertJsonPath('data.0.last_collection.amount', 2500000);
    }

    public function test_decreasing_an_order_after_the_debt_was_collected_refunds_cash(): void
    {
        $sale = $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated()->json('data');

        // Thu hết nợ, kể cả 515.000đ vừa ghi từ đơn.
        $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 18915000])->assertCreated();

        // Khách không còn nợ để cấn nên phần giảm 360.000đ trả lại bằng tiền, như lúc trả hàng.
        $this->putJson('/api/v1/sales/'.$sale['id'], [
            'lines' => [['id' => $sale['lines'][0]['id'], 'quantity' => 2], ['id' => $sale['lines'][1]['id'], 'quantity' => 5]],
        ])->assertOk()
            ->assertJsonPath('data.total_amount', 1155000)
            ->assertJsonPath('data.paid_amount', 640000)
            ->assertJsonPath('data.debt_amount', 515000)
            ->assertJsonPath('cash_refund_amount', 360000)
            ->assertJsonPath('debt_offset_amount', 0)
            ->assertJsonPath('debt_change', 0)
            ->assertJsonPath('debt_after', 0);

        $this->assertSame(0, $this->customer->refresh()->debt_balance);
        $this->assertSame(142000, $this->remaining('Bắp cải'));

        // Tiền đã thu của ca: 640.000đ của đơn và 18.915.000đ thu nợ.
        $this->getJson('/api/v1/shifts/current')->assertOk()->assertJsonPath('stats.collected', 640000 + 18915000);
    }

    public function test_a_decrease_bigger_than_what_the_order_was_paid_is_refused(): void
    {
        // Đơn 1.515.000đ chỉ trả 100.000đ, phần nợ 1.415.000đ sau đó thu bằng một lần thu nợ riêng.
        $sale = $this->postJson('/api/v1/sales', $this->designOrder(100000))->assertCreated()->json('data');
        $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 19815000])->assertCreated();

        // Giảm 360.000đ thì phải trả lại nhiều hơn 100.000đ đã trả cho đơn: tiền đó nằm ở lần thu nợ.
        $this->putJson('/api/v1/sales/'.$sale['id'], [
            'lines' => [['id' => $sale['lines'][0]['id'], 'quantity' => 2], ['id' => $sale['lines'][1]['id'], 'quantity' => 5]],
        ])->assertStatus(422)->assertJsonPath('code', 'DEBT_WOULD_BE_NEGATIVE');

        $this->assertSame(0, $this->customer->refresh()->debt_balance);
        $this->assertSame(112000, $this->remaining('Bắp cải'));
    }

    public function test_a_decrease_that_would_make_the_ledger_negative_midway_is_refused_and_rolled_back(): void
    {
        // Khách mới: đơn 1 ghi nợ 515.000đ, trả hết bằng một lần thu nợ, rồi mua đơn 2 ghi nợ 240.000đ.
        $buyer = $this->makeCustomer($this->stall, 'Khách mới');
        $first = $this->postJson('/api/v1/sales', $this->designOrder(1000000, $buyer->id))->assertCreated()->json('data');
        $this->postJson('/api/v1/customers/'.$buyer->id.'/collections', ['amount' => 515000])->assertCreated();
        $this->postJson('/api/v1/sales', [
            'customer_id' => $buyer->id,
            'cash_given' => 0,
            'lines' => [['lot_id' => $this->lots['Bắp cải']->id, 'quantity' => 20, 'unit_price' => 12000]],
        ])->assertCreated();

        // Giảm đơn 1 đi 120.000đ sẽ cấn vào nợ của đơn 2, nhưng dòng nợ của đơn 1 nằm trước lần thu nợ
        // nên sổ nợ bị âm ở giữa. Vựa ghi khách trả hàng cho phần này.
        $this->putJson('/api/v1/sales/'.$first['id'], [
            'lines' => array_map(fn (array $l): array => [
                'id' => $l['id'],
                'quantity' => $l['product_name'] === 'Bắp cải' ? 20 : $l['quantity'],
            ], $first['lines']),
        ])->assertStatus(422)->assertJsonPath('code', 'DEBT_WOULD_BE_NEGATIVE');

        // Không để lại thay đổi nào.
        $this->assertSame(240000, $buyer->refresh()->debt_balance);
        $this->assertSame(92000, $this->remaining('Bắp cải'));
        $this->assertDatabaseHas('sales', ['id' => $first['id'], 'total_amount' => 1515000, 'debt_amount' => 515000]);
        $this->assertDatabaseHas('debt_entries', ['sale_id' => $first['id'], 'type' => 'sale', 'amount' => 515000, 'balance_after' => 515000]);

        // Trả hàng thì được: cấn 120.000đ vào nợ hiện tại.
        $line = collect($first['lines'])->firstWhere('product_name', 'Bắp cải');
        $this->postJson('/api/v1/sales/'.$first['id'].'/returns', ['lines' => [['sale_line_id' => $line['id'], 'quantity' => 10]]])
            ->assertCreated()
            ->assertJsonPath('data.debt_offset_amount', 120000)
            ->assertJsonPath('data.cash_refund_amount', 0);
    }

    public function test_another_stalls_customer_is_invisible(): void
    {
        $foreign = $this->makeCustomer(Stall::create(['code' => 'A2', 'name' => 'Sạp A2']), 'Khách vựa khác', null, 500000);

        $this->getJson('/api/v1/customers/'.$foreign->id)->assertNotFound();
        $this->postJson('/api/v1/customers/'.$foreign->id.'/collections', ['amount' => 100000])
            ->assertStatus(422)->assertJsonPath('code', 'CUSTOMER_NOT_FOUND');
        $this->postJson('/api/v1/sales', $this->designOrder(0, $foreign->id))
            ->assertStatus(422)->assertJsonPath('code', 'CUSTOMER_NOT_FOUND');
    }

    /** Thương lái thu nợ, điều chỉnh nợ trên CRM: vựa thấy trong sổ, không sửa và không đảo được. */
    public function test_entries_made_by_the_wholesaler_are_read_only_on_the_app(): void
    {
        $owner = User::factory()->create(['name' => 'Cô Sáu']);
        $owner->forceFill(['role' => UserRole::Admin])->save();
        $debts = app(DebtService::class);
        $collection = $debts->collectByWholesaler($owner, $this->customer, 1000000, PaymentMethod::Cash, 'Trả tại nhà');
        $debts->adjust($owner, $this->customer, -400000, 'Bớt tiền hàng dập');

        $this->getJson('/api/v1/customers/'.$this->customer->id)
            ->assertOk()
            ->assertJsonPath('data.debt_balance', 17000000)
            ->assertJsonPath('ledger.0.type', 'adjustment')
            ->assertJsonPath('ledger.0.label', 'Điều chỉnh nợ')
            ->assertJsonPath('ledger.0.note', 'Bớt tiền hàng dập')
            ->assertJsonPath('ledger.0.in_open_shift', false)
            ->assertJsonPath('ledger.1.collection.shift_id', null)
            ->assertJsonPath('ledger.1.collection.by_wholesaler', true)
            ->assertJsonPath('ledger.1.collection.collected_by', 'Cô Sáu')
            ->assertJsonPath('ledger.1.collection.can_edit', false)
            ->assertJsonPath('ledger.1.collection.can_reverse', false)
            // Tiền thương lái giữ không tính vào ca.
            ->assertJsonPath('shift.collected', 0);

        $this->putJson('/api/v1/collections/'.$collection->id, ['amount' => 5000])
            ->assertStatus(409)->assertJsonPath('code', 'COLLECTION_BY_WHOLESALER');
        $this->postJson('/api/v1/collections/'.$collection->id.'/reverse', ['reason' => 'Ghi nhầm'])
            ->assertStatus(409)->assertJsonPath('code', 'COLLECTION_BY_WHOLESALER');
        $this->assertSame(17000000, $this->customer->refresh()->debt_balance);
    }
}
