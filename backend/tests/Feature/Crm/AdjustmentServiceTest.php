<?php

namespace Tests\Feature\Crm;

use App\Enums\AdjustmentMode;
use App\Enums\ReceiptStatus;
use App\Enums\StockMovementType;
use App\Models\Receipt;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\SupplierPayment;
use App\Services\Crm\AdjustmentService;
use App\Services\Crm\HubProfitService;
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

    /**
     * Khoản phải trả Đà Lạt của phiếu và lợi nhuận thương lái trên lô Cà tím.
     *
     * @return array{0: int|null, 1: int|null}
     */
    private function moneyOf(Receipt $receipt): array
    {
        $payable = collect(app(PayableService::class)->forReceipt($receipt))->firstWhere('supplier_name', 'Vườn rau Đà Lạt');
        $row = collect(app(HubProfitService::class)->report($this->admin)['rows'])->firstWhere('product_name', 'Cà tím');

        return [$payable['amount'], $row['profit']];
    }

    private function completed(): Receipt
    {
        $receipt = $this->receipt();
        $this->setPrices($receipt, ['Cà tím' => ['bao' => 300000, 'cost' => 250000], 'Su su' => ['bao' => 80000, 'cost' => 70000]]);
        app(ReceiptAdminService::class)->complete($this->admin, $receipt);

        return $receipt->refresh();
    }

    private function payDaLat(Receipt $receipt): SupplierPayment
    {
        return app(PayableService::class)->markPaid($this->admin, [
            ['receipt_id' => $receipt->id, 'supplier_id' => $this->suppliers['Đà Lạt']->id],
        ], '2026-12-08', null)[0];
    }

    public function test_a_completed_receipt_not_paid_yet_can_change_the_supplier_money_or_only_the_stock(): void
    {
        $receipt = $this->completed();
        $lot = $this->lotOf($receipt, 'Cà tím');
        $this->assertSame([2500000, 500000], $this->moneyOf($receipt));

        // Chỉ đổi tồn: tiền nhà cung cấp và lợi nhuận thương lái giữ nguyên, phần giảm không bị coi là hao hụt.
        $only = $this->service->create($this->admin, $lot->id, -1, 'Hư một thùng', AdjustmentMode::StockOnly);
        $lot->refresh();
        $this->assertSame(AdjustmentMode::StockOnly, $only->refresh()->mode);
        $this->assertSame([180000, 0, -20000, 200000, 0], [$lot->remaining_qty, $lot->adjusted_qty, $lot->stock_only_qty, $lot->netReceivedQty(), $lot->shrinkQty(0)]);
        $this->assertSame([2500000, 500000], $this->moneyOf($receipt));

        // Tính lại tiền nhà cung cấp: 9 thùng × 250.000đ, lãi 9 × 50.000đ.
        $this->service->create($this->admin, $lot->id, -1, 'Nhận thiếu một thùng', AdjustmentMode::Supplier);
        $lot->refresh();
        $this->assertSame([160000, -20000, -20000, 180000, 0], [$lot->remaining_qty, $lot->adjusted_qty, $lot->stock_only_qty, $lot->netReceivedQty(), $lot->shrinkQty(0)]);
        $this->assertSame([2250000, 450000], $this->moneyOf($receipt));
        $this->assertSame(ReceiptStatus::Completed, $receipt->refresh()->status);
    }

    public function test_after_the_supplier_is_paid_only_the_stock_can_change(): void
    {
        $receipt = $this->completed();
        $payment = $this->payDaLat($receipt);
        $lot = $this->lotOf($receipt, 'Cà tím');

        $this->assertDomainError('LOT_PAYABLE_PAID', fn () => $this->service->create($this->admin, $lot->id, -1, 'Đã trả rồi', AdjustmentMode::Supplier));
        $this->assertSame(200000, $lot->refresh()->remaining_qty);

        $this->service->create($this->admin, $lot->id, -2, 'Đếm lại kho thiếu', AdjustmentMode::StockOnly);
        $this->service->create($this->admin, $lot->id, 1, 'Tìm thấy một thùng', AdjustmentMode::StockOnly);
        $this->assertSame([180000, 0, -20000], [$lot->refresh()->remaining_qty, $lot->adjusted_qty, $lot->stock_only_qty]);
        $this->assertSame([2500000, 500000], $this->moneyOf($receipt));
        $this->assertSame(2500000, $payment->refresh()->amount);

        // Lô của nhà cung cấp chưa trả trên cùng phiếu vẫn tính lại tiền được.
        $this->service->create($this->admin, $this->lotOf($receipt, 'Su su')->id, -1, 'Thiếu một bịch');
        $this->assertSame(190000, $this->lotOf($receipt, 'Su su')->netReceivedQty());

        // Bỏ đánh dấu thì tính lại tiền được; số phải trả không gồm phần chỉ đổi tồn.
        app(PayableService::class)->unmark($this->admin, $payment, 'Tính lại số lượng');
        $this->assertSame([2500000, 500000], $this->moneyOf($receipt));
        $this->service->create($this->admin, $lot->id, -1, 'Trả lại một thùng');
        $this->assertSame([2250000, 450000], $this->moneyOf($receipt));
    }

    public function test_the_received_quantity_never_goes_below_zero(): void
    {
        $receipt = $this->receipt();
        $lot = $this->lotOf($receipt, 'Cà tím');

        // Thêm 5 thùng chỉ đổi tồn: tồn 15 thùng nhưng chỉ thực nhận 10.
        $this->service->create($this->admin, $lot->id, 5, 'Vựa đếm dư', AdjustmentMode::StockOnly);
        $error = $this->assertDomainError('ADJUSTMENT_ABOVE_RECEIVED', fn () => $this->service->create($this->admin, $lot->id, -11, 'Giảm quá số nhận'));
        $this->assertEquals(200, $error->meta['net_received_qty']);

        $this->service->create($this->admin, $lot->id, -10, 'Trả hết cho nhà cung cấp');
        $this->assertSame([100000, 0], [$lot->refresh()->remaining_qty, $lot->netReceivedQty()]);
    }

    public function test_shrinkage_of_a_shift_is_kept_apart_from_stock_only_adjustments(): void
    {
        $lot = $this->lotOf($this->receipt(), 'Cà tím');
        $this->service->create($this->admin, $lot->id, -2, 'Chỉ sửa tồn', AdjustmentMode::StockOnly);

        // Bán 1 thùng, lúc chốt ca đếm thiếu 1 thùng.
        $lot->refresh()->forceFill(['remaining_qty' => $lot->remaining_qty - 40000])->save();
        $this->assertSame(20000, $lot->shrinkQty(20000));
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
        $this->assertFalse(ShiftService::withTransactionsQuery()->whereKey($shifts->current($this->stallB)->id)->exists());
    }
}
