<?php

namespace Tests\Feature\Crm;

use App\Models\ActivityLog;
use App\Models\ReceiptExpense;
use Inertia\Testing\AssertableInertia;

/**
 * Chi phí phát sinh của phiếu nhập: thương lái ghi trên chi tiết phiếu (loại chi, số tiền, ghi chú), Tổng quan thương
 * lái cộng theo ngày phiếu. Chỉ người có quyền giá vốn được xem và ghi.
 */
class ReceiptExpenseTest extends CrmWebTestCase
{
    public function test_admin_adds_edits_and_deletes_expenses_on_a_receipt(): void
    {
        $receipt = $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);
        $this->signIn($this->admin);

        $this->post("/receipts/{$receipt->id}/expenses", ['kind' => '  Tiền xe ', 'amount' => 500000, 'note' => 'Xe tải Đà Lạt'])
            ->assertRedirect()->assertSessionHas('success');
        $this->post("/receipts/{$receipt->id}/expenses", ['kind' => 'Bốc xếp', 'amount' => 120000, 'note' => ''])
            ->assertSessionHasNoErrors();

        $xe = ReceiptExpense::query()->where('kind', 'Tiền xe')->firstOrFail();
        $this->assertSame(500000, $xe->amount);
        $this->assertSame($this->admin->id, $xe->created_by);
        $this->assertNull(ReceiptExpense::query()->where('kind', 'Bốc xếp')->value('note'));

        $this->put("/receipts/{$receipt->id}/expenses/{$xe->id}", ['kind' => 'Tiền xe', 'amount' => 450000, 'note' => null])
            ->assertSessionHasNoErrors();
        $this->assertSame(450000, $xe->fresh()?->amount);

        $this->get("/receipts/{$receipt->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/receipts/Show')
            ->has('expenses.rows', 2)
            ->where('expenses.rows.0.kind', 'Tiền xe')
            ->where('expenses.rows.0.amount', 450000)
            ->where('expenses.total', 570000)
            ->where('expenses.kinds', ['Bốc xếp', 'Tiền xe'])
            ->where('can.expenses', true)
            ->where('history.0.action', 'receipt.expense_updated')
            ->where('history.0.text', 'Sửa chi phí phát sinh "Tiền xe" thành 450.000đ')
            ->where('history.0.before', '500.000đ (Xe tải Đà Lạt)')
            ->where('history.0.after', '450.000đ'));

        $this->delete("/receipts/{$receipt->id}/expenses/{$xe->id}")->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('receipt_expenses', ['id' => $xe->id]);
        // Hai lần thêm, một lần sửa, một lần xóa.
        $this->assertSame(4, ActivityLog::query()->where('action', 'like', 'receipt.expense_%')->where('subject_id', $receipt->id)->count());
    }

    public function test_input_is_validated_and_expense_must_belong_to_the_receipt(): void
    {
        $receipt = $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);
        $other = $this->sendReceipt($this->stall, [['Cà tím', 'Thùng 20 kg', 1, 'Đà Lạt']]);
        $this->signIn($this->admin);

        $this->post("/receipts/{$receipt->id}/expenses", ['kind' => '', 'amount' => 0])
            ->assertSessionHasErrors(['kind', 'amount']);

        $this->post("/receipts/{$other->id}/expenses", ['kind' => 'Tiền xe', 'amount' => 100000]);
        $expense = ReceiptExpense::query()->firstOrFail();

        $this->put("/receipts/{$receipt->id}/expenses/{$expense->id}", ['kind' => 'Tiền xe', 'amount' => 1])->assertNotFound();
        $this->delete("/receipts/{$receipt->id}/expenses/{$expense->id}")->assertNotFound();
    }

    public function test_cancelled_receipts_and_viewers_without_cost_cannot_record_expenses(): void
    {
        $receipt = $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);
        $this->signIn($this->admin)->post("/receipts/{$receipt->id}/expenses", ['kind' => 'Tiền xe', 'amount' => 300000]);

        // Thủ kho thao tác được phiếu nhưng không xem giá vốn: không thấy và không ghi được chi phí.
        $this->signIn($this->makeWholesale('warehouse'));
        $this->get("/receipts/{$receipt->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('expenses', null)
            ->where('can.expenses', false)
            ->where('history', fn ($rows) => collect($rows)->every(fn ($row) => ! str_starts_with($row['action'], 'receipt.expense_'))));
        $this->withHeader('X-Inertia', 'true')->post("/receipts/{$receipt->id}/expenses", ['kind' => 'Tiền xe', 'amount' => 1])
            ->assertSessionHasErrors('domain');
        $this->flushHeaders();

        // Vựa ngoài phạm vi: không tồn tại.
        $this->signIn($this->makeWholesale('accountant', [$this->stallB]))
            ->post("/receipts/{$receipt->id}/expenses", ['kind' => 'Tiền xe', 'amount' => 1])
            ->assertNotFound();

        $this->signIn($this->admin)->post("/receipts/{$receipt->id}/cancel", ['reason' => 'Đổi xe']);
        $this->postJson("/receipts/{$receipt->id}/expenses", ['kind' => 'Tiền xe', 'amount' => 1])
            ->assertStatus(409)->assertJsonPath('code', 'RECEIPT_CANCELLED');
        $this->get("/receipts/{$receipt->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('can.expenses', false)
            ->has('expenses.rows', 1));
    }

    public function test_hub_overview_totals_expenses_by_receipt_date_and_kind(): void
    {
        $a1 = $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);
        $a2 = $this->sendReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 3, 'Đà Lạt']]);
        $old = $this->sendReceipt($this->stall, [['Cà tím', 'Thùng 20 kg', 1, 'Đà Lạt']]);
        $old->update(['receipt_date' => '2026-11-20']);
        $cancelled = $this->sendReceipt($this->stall, [['Cà tím', 'Thùng 20 kg', 1, 'Đà Lạt']]);

        $this->signIn($this->admin);
        foreach ([
            [$a1, 'Tiền xe', 500000],
            [$a1, 'Bốc xếp', 100000],
            [$a2, 'tiền  xe', 300000],
            [$old, 'Tiền xe', 200000],
            [$cancelled, 'Tiền xe', 999000],
        ] as [$receipt, $kind, $amount]) {
            $this->post("/receipts/{$receipt->id}/expenses", ['kind' => $kind, 'amount' => $amount])->assertSessionHasNoErrors();
        }
        $this->post("/receipts/{$cancelled->id}/cancel", ['reason' => 'Đổi xe']);

        $this->get('/overview/hub')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('expenses.total', 900000)
            ->where('expenses.previous_total', 0)
            ->where('expenses.count', 3)
            ->where('expenses.receipts_count', 2)
            // "tiền  xe" gộp với "Tiền xe".
            ->where('expenses.by_kind', [
                ['kind' => 'Tiền xe', 'amount' => 800000, 'count' => 2],
                ['kind' => 'Bốc xếp', 'amount' => 100000, 'count' => 1],
            ])
            ->where('expenses.by_day', [['date' => '2026-12-08', 'amount' => 900000]]));

        $this->get('/overview/hub?stall_id='.$this->stallB->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('expenses.total', 300000));

        $this->get('/overview/hub?from=2026-11-15&to=2026-11-30')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('expenses.total', 200000));

        // Thủ kho không xem giá vốn: không có khối chi phí.
        $this->signIn($this->makeWholesale('warehouse'))->get('/overview/hub')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('expenses', null));
    }
}
