<?php

namespace Tests\Feature\Crm;

use App\Models\ActivityLog;
use App\Models\Receipt;
use App\Models\SupplierPayment;
use App\Services\Crm\AdjustmentService;
use App\Services\Crm\PayableService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PayableServiceTest extends CrmTestCase
{
    private PayableService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(PayableService::class);
    }

    /** Phiếu đã nhận: Cà tím và Bắp cải của Đà Lạt, Su su của Lâm Đồng. */
    private function receipt(array $received = []): Receipt
    {
        return $this->receivedReceipt($this->stall, [
            ['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000],
            ['Su su', 'Bịch 10 kg', 20, 'Lâm Đồng', 95000],
            ['Bắp cải', 'Ký', 100, 'Đà Lạt', 12000],
        ], $received);
    }

    /** @return array<string, mixed> */
    private function payable(Receipt $receipt, string $supplier): array
    {
        $rows = collect($this->service->forReceipt($receipt))->keyBy('supplier_id');

        return $rows->get($this->suppliers[$supplier]->id);
    }

    /** @return array{receipt_id: int, supplier_id: int} */
    private function item(Receipt $receipt, string $supplier): array
    {
        return ['receipt_id' => $receipt->id, 'supplier_id' => $this->suppliers[$supplier]->id];
    }

    public function test_each_receipt_and_supplier_pair_is_one_payable(): void
    {
        $receipt = $this->receipt();

        $this->assertCount(2, $this->service->forReceipt($receipt));

        $daLat = $this->payable($receipt, 'Đà Lạt');
        $this->assertSame(2, $daLat['lines_count']);
        $this->assertSame('Vườn rau Đà Lạt', $daLat['supplier_name']);
        $this->assertSame($receipt->code, $daLat['receipt_code']);
        // Chưa có giá vốn thì chưa có số tiền, không hiện 0.
        $this->assertSame('waiting', $daLat['status']);
        $this->assertNull($daLat['amount']);

        // Mới có giá vốn một trong hai dòng: vẫn chờ.
        $this->setPrices($receipt, ['Cà tím' => ['cost' => 250000]]);
        $this->assertSame('waiting', $this->payable($receipt, 'Đà Lạt')['status']);

        $this->setPrices($receipt, ['Bắp cải' => ['cost' => 8000]]);
        $daLat = $this->payable($receipt, 'Đà Lạt');
        $this->assertSame('unpaid', $daLat['status']);
        $this->assertSame(10 * 250000 + 100 * 8000, $daLat['amount']);
        $this->assertSame('waiting', $this->payable($receipt, 'Lâm Đồng')['status']);
    }

    public function test_an_unreceived_receipt_has_no_payable(): void
    {
        $waiting = $this->sendReceipt($this->stall, [['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000, 300000, 250000]]);

        $this->assertSame([], $this->service->forReceipt($waiting));
        $this->assertDomainError('PAYABLE_EMPTY', fn () => $this->service->markPaid($this->admin, [$this->item($waiting, 'Đà Lạt')], '2026-12-08', null));
    }

    public function test_amount_uses_the_received_quantity_after_adjustments(): void
    {
        // Nhận thiếu 2 thùng Cà tím, sau đó thương lái điều chỉnh giảm thêm 1 thùng và tăng 5 ký Bắp cải.
        $receipt = $this->receipt(['Cà tím' => 8]);
        $this->setPrices($receipt, ['Cà tím' => ['cost' => 250000], 'Bắp cải' => ['cost' => 8000]]);

        $this->assertSame(8 * 250000 + 100 * 8000, $this->payable($receipt, 'Đà Lạt')['amount']);

        $adjust = app(AdjustmentService::class);
        $adjust->create($this->admin, $this->lotOf($receipt, 'Cà tím')->id, -1, 'Một thùng dập hỏng trả lại');
        $adjust->create($this->admin, $this->lotOf($receipt, 'Bắp cải')->id, 5, 'Cân lại dư 5 ký');

        $this->assertSame(7 * 250000 + 105 * 8000, $this->payable($receipt, 'Đà Lạt')['amount']);

        [$payment] = $this->service->markPaid($this->admin, [$this->item($receipt, 'Đà Lạt')], '2026-12-08', null);
        $this->assertSame(7 * 250000 + 105 * 8000, $payment->amount);
    }

    public function test_marking_paid_records_the_amount(): void
    {
        $receipt = $this->receipt();
        $this->setPrices($receipt, ['Cà tím' => ['cost' => 250000], 'Bắp cải' => ['cost' => 8000]]);

        $payments = $this->service->markPaid($this->admin, [$this->item($receipt, 'Đà Lạt')], '2026-12-07', 'Chuyển khoản');

        $this->assertCount(1, $payments);
        $this->assertSame(3300000, $payments[0]->amount);
        $this->assertSame('2026-12-07', $payments[0]->paid_on->format('Y-m-d'));
        $this->assertSame($this->admin->id, $payments[0]->paid_by);

        $row = $this->payable($receipt, 'Đà Lạt');
        $this->assertSame('paid', $row['status']);
        $this->assertSame(3300000, $row['amount']);
        $this->assertSame('2026-12-07', $row['paid_on']);
        $this->assertSame('Chuyển khoản', $row['paid_note']);
        $this->assertSame($payments[0]->id, $row['payment_id']);

        $this->assertTrue(PayableService::isPaid($receipt->id, $this->suppliers['Đà Lạt']->id));
        $this->assertFalse(PayableService::isPaid($receipt->id, $this->suppliers['Lâm Đồng']->id));
        $this->assertFalse(PayableService::isPaid($receipt->id, null));
    }

    public function test_a_supplier_discount_settles_the_payable_with_less_money(): void
    {
        $receipt = $this->receipt();
        $this->setPrices($receipt, ['Cà tím' => ['cost' => 250000], 'Bắp cải' => ['cost' => 8000], 'Su su' => ['cost' => 70000]]);

        // Phải trả 3.300.000đ, nhà cung cấp bớt 100.000đ; khoản kia không gửi số thực trả nên trả đủ.
        [$daLat, $lamDong] = $this->service->markPaid($this->admin, [
            [...$this->item($receipt, 'Đà Lạt'), 'paid_amount' => 3200000, 'owed_amount' => 3300000],
            [...$this->item($receipt, 'Lâm Đồng'), 'paid_amount' => null, 'owed_amount' => 1400000],
        ], '2026-12-08', null);

        $this->assertSame([3200000, 100000], [$daLat->amount, $daLat->discount_amount]);
        $this->assertSame([1400000, 0], [$lamDong->amount, $lamDong->discount_amount]);

        // Khoản coi như trả xong, hiện số thực trả và phần được bớt; giá vốn của lô giữ nguyên.
        $row = $this->payable($receipt, 'Đà Lạt');
        $this->assertSame('paid', $row['status']);
        $this->assertSame(3200000, $row['amount']);
        $this->assertSame(100000, $row['discount_amount']);
        $this->assertSame(250000, $this->lotOf($receipt, 'Cà tím')->cost_price);

        $log = ActivityLog::query()->where('action', 'payable.paid')->where('subject_id', $daLat->id)->firstOrFail();
        $this->assertSame('Đã trả 3.200.000đ, tiền mặt, được bớt 100.000đ', $log->after_text);

        // Bỏ đánh dấu thì nợ lại đủ số ban đầu, không trừ phần đã bớt.
        $this->service->unmark($this->admin, $daLat, 'Ghi nhầm số được bớt');
        $row = $this->payable($receipt, 'Đà Lạt');
        $this->assertSame('unpaid', $row['status']);
        $this->assertSame(3300000, $row['amount']);
        $this->assertSame(0, $row['discount_amount']);
    }

    public function test_the_paid_amount_must_fit_the_amount_owed(): void
    {
        $receipt = $this->receipt();
        $this->setPrices($receipt, ['Cà tím' => ['cost' => 250000], 'Bắp cải' => ['cost' => 8000]]);
        $item = $this->item($receipt, 'Đà Lạt');

        $this->assertDomainError('PAYABLE_OVERPAID', fn () => $this->service->markPaid($this->admin, [
            [...$item, 'paid_amount' => 3300001, 'owed_amount' => 3300000],
        ], '2026-12-08', null));

        // Người bấm đang thấy số cũ (giá vốn vừa sửa): không ghi, để phần chênh không thành khoản bớt.
        $changed = $this->assertDomainError('PAYABLE_AMOUNT_CHANGED', fn () => $this->service->markPaid($this->admin, [
            [...$item, 'paid_amount' => 3000000, 'owed_amount' => 3000000],
        ], '2026-12-08', null));
        $this->assertSame(409, $changed->status);

        $this->assertSame(0, SupplierPayment::query()->count());
    }

    public function test_invalid_payables_cannot_be_marked_paid(): void
    {
        $receipt = $this->receipt();
        $this->setPrices($receipt, ['Cà tím' => ['cost' => 250000], 'Bắp cải' => ['cost' => 8000]]);

        $this->assertDomainError('PAYABLE_MISSING_COST', fn () => $this->service->markPaid($this->admin, [$this->item($receipt, 'Lâm Đồng')], '2026-12-08', null));

        $missing = $this->assertDomainError('PAYABLE_NOT_FOUND', fn () => $this->service->markPaid($this->admin, [
            ['receipt_id' => 999999, 'supplier_id' => $this->suppliers['Đà Lạt']->id],
        ], '2026-12-08', null));
        $this->assertSame(404, $missing->status);

        $this->service->markPaid($this->admin, [$this->item($receipt, 'Đà Lạt')], '2026-12-08', null);
        $this->assertDomainError('PAYABLE_ALREADY_PAID', fn () => $this->service->markPaid($this->admin, [$this->item($receipt, 'Đà Lạt')], '2026-12-08', null));
        $this->assertSame(1, SupplierPayment::query()->count());
    }

    public function test_a_batch_is_all_or_nothing(): void
    {
        $receipt = $this->receipt();
        $this->setPrices($receipt, ['Cà tím' => ['cost' => 250000], 'Bắp cải' => ['cost' => 8000]]);

        $this->assertDomainError('PAYABLE_MISSING_COST', fn () => $this->service->markPaid($this->admin, [
            $this->item($receipt, 'Đà Lạt'),
            $this->item($receipt, 'Lâm Đồng'),
        ], '2026-12-08', null));
        $this->assertSame(0, SupplierPayment::query()->count());

        $this->setPrices($receipt, ['Su su' => ['cost' => 70000]]);
        $payments = $this->service->markPaid($this->admin, [
            $this->item($receipt, 'Đà Lạt'),
            $this->item($receipt, 'Lâm Đồng'),
        ], '2026-12-08', null);

        $this->assertSame([3300000, 20 * 70000], array_map(fn (SupplierPayment $p): int => $p->amount, $payments));
    }

    public function test_unmarking_returns_the_payable_to_unpaid(): void
    {
        $receipt = $this->receipt();
        $this->setPrices($receipt, ['Cà tím' => ['cost' => 250000], 'Bắp cải' => ['cost' => 8000]]);
        [$payment] = $this->service->markPaid($this->admin, [$this->item($receipt, 'Đà Lạt')], '2026-12-08', null);

        $this->service->unmark($this->admin, $payment, 'Đánh dấu nhầm phiếu');

        $this->assertSame(0, SupplierPayment::query()->count());
        $row = $this->payable($receipt, 'Đà Lạt');
        $this->assertSame('unpaid', $row['status']);
        $this->assertSame(3300000, $row['amount']);
        $this->assertNull($row['payment_id']);
        $this->assertFalse(PayableService::isPaid($receipt->id, $this->suppliers['Đà Lạt']->id));
    }

    public function test_payables_outside_the_stall_scope_cannot_be_marked_or_unmarked(): void
    {
        $receipt = $this->receipt();
        $this->setPrices($receipt, ['Cà tím' => ['cost' => 250000], 'Bắp cải' => ['cost' => 8000]]);
        $scoped = $this->makeWholesale('accountant', [$this->stallB]);

        try {
            $this->service->markPaid($scoped, [$this->item($receipt, 'Đà Lạt')], '2026-12-08', null);
            $this->fail('Kế toán ngoài phạm vi vựa lẽ ra không đánh dấu được.');
        } catch (NotFoundHttpException) {
            $this->assertSame(0, SupplierPayment::query()->count());
        }

        [$payment] = $this->service->markPaid($this->admin, [$this->item($receipt, 'Đà Lạt')], '2026-12-08', null);

        try {
            $this->service->unmark($scoped, $payment, 'Thử');
            $this->fail('Kế toán ngoài phạm vi vựa lẽ ra không bỏ đánh dấu được.');
        } catch (NotFoundHttpException) {
            $this->assertSame(1, SupplierPayment::query()->count());
        }
    }

    public function test_list_query_groups_by_receipt_and_supplier(): void
    {
        $first = $this->receipt();
        $second = $this->receivedReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000, 70000]]);
        // Phiếu chờ nhận không sinh khoản nào.
        $this->sendReceipt($this->stallB, [['Cà tím', 'Thùng 20 kg', 3, 'Lâm Đồng']]);

        $rows = $this->service->query()->get();

        $this->assertCount(3, $rows);
        $this->assertSame(2, $rows->where('receipt_id', $first->id)->count());

        $row = $rows->firstWhere('receipt_id', $second->id);
        $this->assertSame($this->stallB->id, (int) $row->stall_id);
        $this->assertSame(0, (int) $row->missing_cost);
        $this->assertSame(5 * 70000, (int) round((float) $row->amount));
    }
}
