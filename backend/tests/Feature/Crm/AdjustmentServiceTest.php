<?php

namespace Tests\Feature\Crm;

use App\Enums\StockMovementType;
use App\Models\Receipt;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Services\Crm\AdjustmentService;
use App\Services\Crm\PayableService;
use App\Services\Crm\ReceiptAdminService;
use App\Services\ShiftService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AdjustmentServiceTest extends CrmTestCase
{
    private AdjustmentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(AdjustmentService::class);
    }

    private function receipt(): Receipt
    {
        return $this->receivedReceipt($this->stall, [
            ['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000],
            ['Su su', 'Bịch 10 kg', 20, 'Lâm Đồng', 95000],
        ]);
    }

    public function test_a_decrease_is_entered_in_the_lots_packaging_unit(): void
    {
        $lot = $this->lotOf($this->receipt(), 'Cà tím');

        $adjustment = $this->service->create($this->admin, $lot->id, -2, 'Vựa tích nhầm 2 thùng');

        // 2 thùng 20 kg là 40 kg trên sổ.
        $this->assertSame(200000, $adjustment->before_qty);
        $this->assertSame(-40000, $adjustment->delta_qty);
        $this->assertSame(160000, $adjustment->after_qty);
        $this->assertSame('Vựa tích nhầm 2 thùng', $adjustment->note);
        $this->assertSame($this->admin->id, $adjustment->user_id);
        $this->assertSame($this->stall->id, $adjustment->stall_id);

        $lot->refresh();
        $this->assertSame(160000, $lot->remaining_qty);
        $this->assertSame(-40000, $lot->adjusted_qty);
        // Số trên phiếu lúc nhận giữ nguyên, số thực nhận sau điều chỉnh mới đổi.
        $this->assertSame(200000, $lot->received_qty);
        $this->assertSame(160000, $lot->netReceivedQty());

        $movement = StockMovement::query()->where('lot_id', $lot->id)->where('type', StockMovementType::Adjustment)->sole();
        $this->assertSame(-40000, $movement->qty);
        $this->assertSame(160000, $movement->balance_after);
    }

    public function test_increases_and_fractions(): void
    {
        $lot = $this->lotOf($this->receipt(), 'Cà tím');

        $this->service->create($this->admin, $lot->id, '1.5', 'Đếm lại dư một thùng rưỡi');
        $this->service->create($this->admin, $lot->id, -0.5, 'Trừ lại nửa thùng');

        $lot->refresh();
        $this->assertSame(220000, $lot->remaining_qty);
        $this->assertSame(20000, $lot->adjusted_qty);
        $this->assertSame(2, StockAdjustment::query()->where('lot_id', $lot->id)->count());
    }

    public function test_invalid_adjustments_are_rejected(): void
    {
        $lot = $this->lotOf($this->receipt(), 'Cà tím');

        $this->assertDomainError('ADJUSTMENT_ZERO', fn () => $this->service->create($this->admin, $lot->id, 0, 'Không đổi'));
        $below = $this->assertDomainError('ADJUSTMENT_BELOW_ZERO', fn () => $this->service->create($this->admin, $lot->id, -11, 'Giảm quá tồn'));
        $this->assertEquals(200, $below->meta['remaining_qty']);
        $notFound = $this->assertDomainError('LOT_NOT_FOUND', fn () => $this->service->create($this->admin, 999999, 1, 'Lô lạ'));
        $this->assertSame(404, $notFound->status);

        // Giảm đúng hết tồn thì được.
        $this->service->create($this->admin, $lot->id, -10, 'Trả cả lô về thương lái');
        $this->assertSame(0, $lot->refresh()->remaining_qty);
        $this->assertSame(0, $lot->netReceivedQty());
        $this->assertSame(1, StockAdjustment::query()->count());
    }

    public function test_lots_of_a_completed_receipt_are_locked(): void
    {
        $receipt = $this->receipt();
        $this->setPrices($receipt, ['Cà tím' => ['bao' => 300000, 'cost' => 250000], 'Su su' => ['bao' => 80000, 'cost' => 70000]]);
        app(ReceiptAdminService::class)->complete($this->admin, $receipt);

        $this->assertDomainError('LOT_RECEIPT_COMPLETED', fn () => $this->service->create($this->admin, $this->lotOf($receipt, 'Cà tím')->id, -1, 'Muộn rồi'));
        $this->assertSame(200000, $this->lotOf($receipt, 'Cà tím')->remaining_qty);
    }

    public function test_lots_of_a_paid_payable_are_locked_until_unmarked(): void
    {
        $receipt = $this->receipt();
        $this->setPrices($receipt, ['Cà tím' => ['cost' => 250000]]);
        $payables = app(PayableService::class);
        [$payment] = $payables->markPaid($this->admin, [
            ['receipt_id' => $receipt->id, 'supplier_id' => $this->suppliers['Đà Lạt']->id],
        ], '2026-12-08', null);

        $this->assertDomainError('LOT_PAYABLE_PAID', fn () => $this->service->create($this->admin, $this->lotOf($receipt, 'Cà tím')->id, -1, 'Đã trả rồi'));
        // Lô của nhà cung cấp chưa trả trên cùng phiếu vẫn điều chỉnh được.
        $this->service->create($this->admin, $this->lotOf($receipt, 'Su su')->id, -1, 'Thiếu một bịch');
        $this->assertSame(190000, $this->lotOf($receipt, 'Su su')->remaining_qty);

        $payables->unmark($this->admin, $payment, 'Tính lại số lượng');
        $this->service->create($this->admin, $this->lotOf($receipt, 'Cà tím')->id, -1, 'Trả lại một thùng');
        $this->assertSame(180000, $this->lotOf($receipt, 'Cà tím')->remaining_qty);
    }

    public function test_lots_outside_the_stall_scope_look_missing(): void
    {
        $lot = $this->lotOf($this->receipt(), 'Cà tím');
        $scoped = $this->makeWholesale('warehouse', [$this->stallB]);

        try {
            $this->service->create($scoped, $lot->id, -1, 'Thử');
            $this->fail('Nhân viên ngoài phạm vi vựa lẽ ra không điều chỉnh được.');
        } catch (NotFoundHttpException) {
            $this->assertSame(0, StockAdjustment::query()->count());
            $this->assertSame(200000, $lot->refresh()->remaining_qty);
        }
    }

    public function test_an_adjustment_is_not_a_shift_transaction(): void
    {
        // Sạp A2 chưa có giao dịch nào, lô này có sẵn từ trước.
        $lot = $this->makeLot($this->stallB, 'Su su', 'Bịch 10 kg', 6, 95000, '2026-12-07 21:40');
        $shifts = app(ShiftService::class);

        $this->service->create($this->admin, $lot->id, -1, 'Sửa số đầu kỳ');

        $this->assertSame(50000, $lot->refresh()->remaining_qty);
        $this->assertFalse($shifts->hasTransactions($shifts->current($this->stallB)));
    }
}
