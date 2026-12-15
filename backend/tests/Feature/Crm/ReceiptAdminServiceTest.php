<?php

namespace Tests\Feature\Crm;

use App\Enums\ReceiptStatus;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\SupplierPayment;
use App\Services\Crm\PayableService;
use App\Services\Crm\ReceiptAdminService;
use App\Services\ReceiptService;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ReceiptAdminServiceTest extends CrmTestCase
{
    private ReceiptAdminService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(ReceiptAdminService::class);
    }

    /** Phiếu mẫu ba dòng của hai nhà cung cấp. */
    private function threeLines(): array
    {
        return [
            ['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000],
            ['Su su', 'Bịch 10 kg', 20, 'Lâm Đồng', 95000],
            ['Bắp cải', 'Ký', 100, 'Đà Lạt', 12000],
        ];
    }

    private function assertInvalid(string $key, callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());

            return;
        }

        $this->fail('Dữ liệu sai lẽ ra phải bị từ chối ở ô '.$key.'.');
    }

    public function test_a_draft_is_saved_then_sent_to_the_stall(): void
    {
        $data = $this->receiptData($this->stall, $this->threeLines());

        $draft = $this->service->save($this->admin, null, $data, false);

        $this->assertSame('PN-081226-01', $draft->code);
        $this->assertSame(ReceiptStatus::Draft, $draft->status);
        $this->assertNull($draft->sent_at);
        $this->assertSame(3, $draft->lines()->count());
        $this->assertSame(0, $this->notified($this->staff, 'receipt.new'));

        $line = $this->line($draft, 'Cà tím');
        $this->assertSame(10000, $line->expected_qty);
        $this->assertSame(20000, $line->unit_base_qty);
        $this->assertSame('Thùng 20 kg', $line->packaging_label);
        $this->assertSame($this->suppliers['Đà Lạt']->id, $line->supplier_id);
        $this->assertSame(340000, $line->default_sale_price);

        $sent = $this->service->save($this->admin, $draft, $data, true);

        $this->assertSame(ReceiptStatus::Waiting, $sent->status);
        $this->assertNotNull($sent->sent_at);
        $this->assertSame(3, $sent->lines()->count());
        $this->assertSame(1, $this->notified($this->staff, 'receipt.new'));
        // Vựa khác không nhận thông báo của vựa này.
        $this->assertSame(0, $this->notified($this->staffB, 'receipt.new'));

        // Phiếu kế tiếp cùng ngày nhận số thứ tự tiếp theo, tính chung mọi vựa.
        $this->assertSame('PN-081226-02', $this->sendReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']])->code);
    }

    public function test_invalid_receipt_data_is_rejected(): void
    {
        $this->assertInvalid('lines', fn () => $this->service->save($this->admin, null, $this->receiptData($this->stall, []), true));

        $zero = $this->receiptData($this->stall, [['Cà tím', 'Thùng 20 kg', 0, 'Đà Lạt']]);
        $this->assertInvalid('lines.0.expected_qty', fn () => $this->service->save($this->admin, null, $zero, true));
        // Lưu nháp thì chưa cần số lượng.
        $this->assertSame(ReceiptStatus::Draft, $this->service->save($this->admin, null, $zero, false)->status);

        $duplicate = $this->receiptData($this->stall, [
            ['Cà tím', 'Thùng 20 kg', 5, 'Đà Lạt'],
            ['Cà tím', 'Ký', 30, 'Đà Lạt'],
        ]);
        $this->assertInvalid('lines.1.product_id', fn () => $this->service->save($this->admin, null, $duplicate, true));

        // Cùng sản phẩm nhưng khác nhà cung cấp thì được.
        $twoSuppliers = $this->receiptData($this->stall, [
            ['Cà tím', 'Thùng 20 kg', 5, 'Đà Lạt'],
            ['Cà tím', 'Thùng 20 kg', 5, 'Lâm Đồng'],
        ]);
        $this->assertSame(2, $this->service->save($this->admin, null, $twoSuppliers, true)->lines()->count());

        $noSupplier = $this->receiptData($this->stall, [['Cà tím', 'Thùng 20 kg', 5, 'Đà Lạt']]);
        $noSupplier['lines'][0]['supplier_id'] = 0;
        $this->assertInvalid('lines.0.supplier_id', fn () => $this->service->save($this->admin, null, $noSupplier, true));

        // Quy cách của sản phẩm khác.
        $wrongPackaging = $this->receiptData($this->stall, [['Cà tím', 'Thùng 20 kg', 5, 'Đà Lạt']]);
        $wrongPackaging['lines'][0]['packaging_id'] = $this->packagings['Su su|Bịch 10 kg']->id;
        $this->assertInvalid('lines.0.packaging_id', fn () => $this->service->save($this->admin, null, $wrongPackaging, true));

        $this->stallB->forceFill(['is_active' => false])->save();
        $stopped = $this->receiptData($this->stallB, [['Cà tím', 'Thùng 20 kg', 5, 'Đà Lạt']]);
        $this->assertInvalid('stall_id', fn () => $this->service->save($this->admin, null, $stopped, true));
    }

    public function test_editing_a_waiting_receipt_bumps_the_revision(): void
    {
        $receipt = $this->sendReceipt($this->stall, $this->threeLines());
        $this->assertSame(0, $receipt->revision);

        $data = $this->receiptData($this->stall, $this->threeLines());
        foreach ($data['lines'] as $i => $row) {
            $data['lines'][$i]['id'] = $this->line($receipt, ['Cà tím', 'Su su', 'Bắp cải'][$i])->id;
        }
        $data['lines'][0]['expected_qty'] = 12;
        unset($data['lines'][2]);

        $edited = $this->service->save($this->admin, $receipt, $data, true);

        $this->assertSame(1, $edited->revision);
        $this->assertSame(ReceiptStatus::Waiting, $edited->status);
        $this->assertSame(2, $edited->lines()->count());
        $this->assertSame(12000, $this->line($edited, 'Cà tím')->expected_qty);
        // Sửa phiếu đang chờ không gửi lại thông báo phiếu mới.
        $this->assertSame(1, $this->notified($this->staff, 'receipt.new'));

        // Phiếu vựa đang thấy thì không được để số lượng 0 hay hết dòng, kể cả khi bấm lưu thay vì gửi.
        $data['lines'][0]['expected_qty'] = 0;
        $this->assertInvalid('lines.0.expected_qty', fn () => $this->service->save($this->admin, $edited, $data, false));
        $this->assertInvalid('lines', fn () => $this->service->save($this->admin, $edited, ['lines' => []] + $data, false));
        $this->assertSame(1, $edited->refresh()->revision);
    }

    public function test_editing_a_draft_keeps_the_revision(): void
    {
        $data = $this->receiptData($this->stall, $this->threeLines());
        $draft = $this->service->save($this->admin, null, $data, false);

        $this->assertSame(0, $this->service->save($this->admin, $draft, $data, false)->revision);
    }

    public function test_a_received_receipt_cannot_be_edited_or_cancelled(): void
    {
        $receipt = $this->receivedReceipt($this->stall, $this->threeLines());
        $data = $this->receiptData($this->stall, $this->threeLines());

        $this->assertDomainError('RECEIPT_NOT_EDITABLE', fn () => $this->service->save($this->admin, $receipt, $data, true));
        $this->assertDomainError('RECEIPT_NOT_CANCELLABLE', fn () => $this->service->cancel($this->admin, $receipt, 'Nhập nhầm'));
        $this->assertSame(ReceiptStatus::Received, $receipt->refresh()->status);
    }

    public function test_a_user_without_cost_permission_keeps_existing_cost_prices(): void
    {
        $data = $this->receiptData($this->stall, [['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000, 300000, 250000]]);
        $receipt = $this->service->save($this->admin, null, $data, true);
        $this->assertSame(250000, $this->line($receipt, 'Cà tím')->cost_price);

        $warehouse = $this->makeWholesale('warehouse');
        $data['lines'][0]['id'] = $this->line($receipt, 'Cà tím')->id;
        $data['lines'][0]['cost_price'] = 1;
        $data['lines'][0]['bao_price'] = 310000;
        $data['lines'][] = $this->receiptData($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Lâm Đồng', 95000, 80000, 70000]])['lines'][0];

        $this->service->save($warehouse, $receipt, $data, true);

        $this->assertSame(250000, $this->line($receipt, 'Cà tím')->cost_price);
        $this->assertSame(310000, $this->line($receipt, 'Cà tím')->bao_price);
        $this->assertNull($this->line($receipt, 'Su su')->cost_price);
        $this->assertSame(80000, $this->line($receipt, 'Su su')->bao_price);
    }

    public function test_cancelling_a_waiting_receipt(): void
    {
        $receipt = $this->sendReceipt($this->stall, $this->threeLines());

        $cancelled = $this->service->cancel($this->admin, $receipt, 'Nhà cung cấp hết hàng');

        $this->assertSame(ReceiptStatus::Cancelled, $cancelled->status);
        $this->assertSame('waiting', $cancelled->status_before_cancel);
        $this->assertSame('Nhà cung cấp hết hàng', $cancelled->cancel_reason);
        $this->assertSame($this->admin->id, $cancelled->cancelled_by);
        $this->assertNotNull($cancelled->cancelled_at);
        $this->assertSame(1, $cancelled->revision);

        $this->assertDomainError('RECEIPT_NOT_CANCELLABLE', fn () => $this->service->cancel($this->admin, $cancelled, null));
        // Vựa bấm nhận phiếu đã hủy thì bị chặn, tồn không đổi.
        $this->assertDomainError('RECEIPT_CANCELLED', fn () => $this->receive($cancelled));
        $this->assertSame(0, Lot::query()->where('receipt_id', $cancelled->id)->count());
    }

    public function test_cancelling_a_draft(): void
    {
        $draft = $this->service->save($this->admin, null, $this->receiptData($this->stall, $this->threeLines()), false);

        $cancelled = $this->service->cancel($this->admin, $draft, null);

        $this->assertSame(ReceiptStatus::Cancelled, $cancelled->status);
        $this->assertSame('draft', $cancelled->status_before_cancel);
        $this->assertNull($cancelled->cancel_reason);
    }

    public function test_receipts_outside_the_stall_scope_look_missing(): void
    {
        $scoped = $this->makeWholesale('warehouse', [$this->stallB]);
        $waiting = $this->sendReceipt($this->stall, $this->threeLines());
        $received = $this->receivedReceipt($this->stall, [['Cà tím', 'Thùng 20 kg', 4, 'Đà Lạt']]);
        $lineId = $this->line($received, 'Cà tím')->id;

        $attempts = [
            'tạo phiếu' => fn () => $this->service->save($scoped, null, $this->receiptData($this->stall, $this->threeLines()), true),
            // Đổi vựa của phiếu ngoài phạm vi về vựa của mình cũng không được.
            'kéo phiếu về vựa mình' => fn () => $this->service->save($scoped, $waiting, $this->receiptData($this->stallB, $this->threeLines()), true),
            'hủy' => fn () => $this->service->cancel($scoped, $waiting, null),
            'nhận thay' => fn () => $this->service->receiveOnBehalf($scoped, $waiting, [], null),
            'xác nhận thiếu' => fn () => $this->service->confirmShort($scoped, $received),
            'xóa dòng' => fn () => $this->service->deleteLine($scoped, $received, $lineId),
            'nhập giá' => fn () => $this->service->setPrices($scoped, $received, [['line_id' => $lineId, 'bao_price' => 300000]]),
            'hoàn tất' => fn () => $this->service->complete($scoped, $received),
        ];

        foreach ($attempts as $name => $attempt) {
            try {
                $attempt();
                $this->fail('Lẽ ra phải bị chặn: '.$name);
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame($this->stall->id, $waiting->refresh()->stall_id);
        $this->assertSame(ReceiptStatus::Waiting, $waiting->status);

        // Trong phạm vi thì làm được.
        $own = $this->service->save($scoped, null, $this->receiptData($this->stallB, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]), true);
        $this->assertSame(ReceiptStatus::Waiting, $own->status);
    }

    public function test_the_wholesaler_receives_on_behalf_of_the_stall(): void
    {
        $receipt = $this->service->save($this->admin, null, $this->receiptData($this->stall, [
            ['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000, 300000, 250000],
            ['Su su', 'Bịch 10 kg', 20, 'Lâm Đồng', 95000],
        ]), true);

        $lines = [
            ['line_id' => $this->line($receipt, 'Cà tím')->id, 'received_qty' => 10],
            ['line_id' => $this->line($receipt, 'Su su')->id, 'received_qty' => 20],
        ];

        $received = $this->service->receiveOnBehalf($this->admin, $receipt, $lines, 'Vựa gọi điện nhờ nhận');

        $this->assertSame(ReceiptStatus::Received, $received->status);
        $this->assertTrue($received->received_on_behalf);
        $this->assertSame($this->admin->id, $received->received_by);
        $this->assertSame('Vựa gọi điện nhờ nhận', $received->receive_note);
        $this->assertSame('2026-12-10T23:59:59+07:00', $received->bao_price_due_at->setTimezone('Asia/Ho_Chi_Minh')->toIso8601String());

        $lot = $this->lotOf($received, 'Cà tím');
        $this->assertSame(200000, $lot->received_qty);
        $this->assertSame(200000, $lot->remaining_qty);
        $this->assertSame($this->suppliers['Đà Lạt']->id, $lot->supplier_id);
        $this->assertSame(300000, $lot->bao_price);
        $this->assertSame(250000, $lot->cost_price);
        $this->assertSame(340000, $lot->default_sale_price);
        $this->assertNull($this->lotOf($received, 'Su su')->bao_price);
    }

    public function test_a_short_receipt_needs_confirmation_and_empty_lines_removed(): void
    {
        $receipt = $this->receivedReceipt($this->stall, $this->threeLines(), ['Cà tím' => 8, 'Su su' => 0]);
        $caTim = $this->line($receipt, 'Cà tím')->id;
        $suSu = $this->line($receipt, 'Su su')->id;

        $this->assertSame(ReceiptStatus::Short, $receipt->status);
        $this->assertSame(2, Lot::query()->where('receipt_id', $receipt->id)->count());

        $this->assertDomainError('RECEIPT_SHORT_UNCONFIRMED', fn () => $this->service->complete($this->admin, $receipt));
        $this->assertDomainError('RECEIPT_LINE_HAS_STOCK', fn () => $this->service->deleteLine($this->admin, $receipt, $caTim));
        $this->assertDomainError('RECEIPT_LINE_NOT_FOUND', fn () => $this->service->deleteLine($this->admin, $receipt, 999999));
        // Xác nhận kèm một dòng sai thì cả thao tác bị hủy, phiếu vẫn thiếu hàng.
        $this->assertDomainError('RECEIPT_LINE_HAS_STOCK', fn () => $this->service->confirmShort($this->admin, $receipt, [$suSu, $caTim]));
        $this->assertSame(ReceiptStatus::Short, $receipt->refresh()->status);
        $this->assertSame(3, $receipt->lines()->count());

        $confirmed = $this->service->confirmShort($this->admin, $receipt);

        $this->assertSame(ReceiptStatus::Received, $confirmed->status);
        $this->assertSame($this->admin->id, $confirmed->short_confirmed_by);
        $this->assertNotNull($confirmed->short_confirmed_at);
        // Số thực nhận giữ nguyên.
        $this->assertSame(8000, $this->line($confirmed, 'Cà tím')->received_qty);
        $this->assertDomainError('RECEIPT_NOT_SHORT', fn () => $this->service->confirmShort($this->admin, $confirmed));

        $this->setPrices($confirmed, ['Cà tím' => ['bao' => 300000, 'cost' => 250000], 'Bắp cải' => ['bao' => 9500, 'cost' => 8000]]);
        $this->assertDomainError('RECEIPT_HAS_EMPTY_LINES', fn () => $this->service->complete($this->admin, $confirmed));

        $this->service->deleteLine($this->admin, $confirmed, $suSu);
        $this->assertSame(2, $confirmed->lines()->count());

        $this->assertSame(ReceiptStatus::Completed, $this->service->complete($this->admin, $confirmed)->status);
    }

    public function test_confirming_short_can_delete_empty_lines(): void
    {
        $receipt = $this->receivedReceipt($this->stall, $this->threeLines(), ['Su su' => 0]);

        $confirmed = $this->service->confirmShort($this->admin, $receipt, [$this->line($receipt, 'Su su')->id]);

        $this->assertSame(ReceiptStatus::Received, $confirmed->status);
        $this->assertSame(2, $confirmed->lines()->count());
    }

    public function test_a_receipt_keeps_at_least_one_line(): void
    {
        $receipt = $this->receivedReceipt($this->stall, [['Cà tím', 'Thùng 20 kg', 5, 'Đà Lạt']], ['Cà tím' => 0]);
        $lineId = $this->line($receipt, 'Cà tím')->id;

        $this->assertSame(ReceiptStatus::Short, $receipt->status);
        $this->assertDomainError('RECEIPT_NEEDS_LINE', fn () => $this->service->confirmShort($this->admin, $receipt, [$lineId]));
        $this->assertDomainError('RECEIPT_NEEDS_LINE', fn () => $this->service->deleteLine($this->admin, $receipt, $lineId));
        $this->assertSame(ReceiptStatus::Short, $receipt->refresh()->status);
    }

    public function test_prices_are_entered_on_a_received_receipt(): void
    {
        $waiting = $this->sendReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);
        $this->assertDomainError('RECEIPT_NOT_PRICING', fn () => $this->setPrices($waiting, ['Su su' => ['bao' => 80000]]));

        $receipt = $this->receivedReceipt($this->stall, $this->threeLines(), ['Su su' => 0]);
        $this->assertDomainError('RECEIPT_LINE_NOT_RECEIVED', fn () => $this->setPrices($receipt, ['Su su' => ['bao' => 80000]]));

        // Thương lái về giá cho lái lần đầu và giá vốn: không có gì để báo cho vựa.
        $this->setPrices($receipt, ['Cà tím' => ['bao' => 300000, 'cost' => 250000]]);

        $lot = $this->lotOf($receipt, 'Cà tím');
        $this->assertSame(300000, $lot->bao_price);
        $this->assertSame(250000, $lot->cost_price);
        $this->assertSame($this->admin->id, $lot->bao_price_set_by);
        $this->assertNotNull($lot->bao_price_set_at);
        $line = $this->line($receipt, 'Cà tím');
        $this->assertSame([300000, 250000], [$line->bao_price, $line->cost_price]);
        $this->assertSame(0, $this->notified($this->staff, 'receipt.bao_price_changed'));

        // Thương lái tự sửa giá cho lái của chính mình: vựa không nhận thông báo.
        $this->setPrices($receipt, ['Cà tím' => ['bao' => 305000]]);
        $this->assertSame(0, $this->notified($this->staff, 'receipt.bao_price_changed'));

        // Vựa về giá cho lái, thương lái sửa lại: vựa được báo một lần.
        app(ReceiptService::class)->saveBaoPrices($this->stall, $this->staff, $receipt->id, [
            ['line_id' => $this->line($receipt, 'Bắp cải')->id, 'bao_price' => 9000],
        ]);
        $this->setPrices($receipt, ['Bắp cải' => ['bao' => 9500]]);
        $this->assertSame(9500, $this->lotOf($receipt, 'Bắp cải')->bao_price);
        $this->assertSame(1, $this->notified($this->staff, 'receipt.bao_price_changed'));

        // Gửi lại đúng giá đang có thì không ghi gì và không báo thêm.
        $this->setPrices($receipt, ['Bắp cải' => ['bao' => 9500]]);
        $this->assertSame(1, $this->notified($this->staff, 'receipt.bao_price_changed'));

        // Thương lái sửa lần hai giá cho lái mà vựa đã từng nhập: vựa vẫn được báo, dù người đặt giá gần nhất là thương lái.
        $this->setPrices($receipt, ['Bắp cải' => ['bao' => 9800]]);
        $this->assertSame(2, $this->notified($this->staff, 'receipt.bao_price_changed'));
        // Dòng chỉ có thương lái về giá cho lái thì sửa bao nhiêu lần cũng không báo.
        $this->setPrices($receipt, ['Cà tím' => ['bao' => 310000]]);
        $this->assertSame(2, $this->notified($this->staff, 'receipt.bao_price_changed'));

        // Đổi giá bán mặc định thay vựa thì luôn báo cho vựa.
        $this->setPrices($receipt, ['Bắp cải' => ['sale' => 13000]]);
        $this->assertSame(13000, $this->lotOf($receipt, 'Bắp cải')->default_sale_price);
        $this->assertSame(13000, $this->line($receipt, 'Bắp cải')->default_sale_price);
        $this->assertSame(1, $this->notified($this->staff, 'lot.default_price_changed'));
        $this->assertSame(0, $this->notified($this->staffB, 'lot.default_price_changed'));
    }

    public function test_cost_price_needs_permission_and_locks_once_the_supplier_is_paid(): void
    {
        $receipt = $this->receivedReceipt($this->stall, $this->threeLines());
        $warehouse = $this->makeWholesale('warehouse');

        $this->assertDomainError('COST_PRICE_FORBIDDEN', fn () => $this->setPrices($receipt, ['Cà tím' => ['cost' => 250000]], $warehouse));
        // Giá cho lái thì nhân viên kho vẫn nhập được.
        $this->setPrices($receipt, ['Cà tím' => ['bao' => 300000]], $warehouse);
        $this->assertSame(300000, $this->lotOf($receipt, 'Cà tím')->bao_price);
        $this->assertNull($this->lotOf($receipt, 'Cà tím')->cost_price);

        $this->setPrices($receipt, ['Cà tím' => ['cost' => 250000], 'Bắp cải' => ['cost' => 8000], 'Su su' => ['cost' => 70000]]);
        app(PayableService::class)->markPaid($this->admin, [
            ['receipt_id' => $receipt->id, 'supplier_id' => $this->suppliers['Đà Lạt']->id],
        ], '2026-12-08', null);

        $this->assertDomainError('COST_PRICE_LOCKED', fn () => $this->setPrices($receipt, ['Cà tím' => ['cost' => 260000]]));
        $this->assertSame(250000, $this->lotOf($receipt, 'Cà tím')->cost_price);
        // Dòng của nhà cung cấp chưa trả vẫn sửa được, giá cho lái của dòng đã trả cũng vậy.
        $this->setPrices($receipt, ['Su su' => ['cost' => 72000], 'Cà tím' => ['bao' => 310000]]);
        $this->assertSame(72000, $this->lotOf($receipt, 'Su su')->cost_price);
        $this->assertSame(310000, $this->lotOf($receipt, 'Cà tím')->bao_price);

        app(PayableService::class)->unmark($this->admin, SupplierPayment::query()->firstOrFail(), 'Đánh dấu nhầm');
        $this->setPrices($receipt, ['Cà tím' => ['cost' => 260000]]);
        $this->assertSame(260000, $this->lotOf($receipt, 'Cà tím')->cost_price);
    }

    public function test_default_price_of_a_sold_out_lot_cannot_change(): void
    {
        $receipt = $this->receivedReceipt($this->stall, $this->threeLines());
        $this->lotOf($receipt, 'Cà tím')->forceFill(['remaining_qty' => 0])->save();

        $this->assertDomainError('LOT_EMPTY', fn () => $this->setPrices($receipt, ['Cà tím' => ['sale' => 350000]]));
        // Giá cho lái và giá vốn của lô đã bán hết vẫn nhập được.
        $this->setPrices($receipt, ['Cà tím' => ['bao' => 300000, 'cost' => 250000]]);
        $this->assertSame(300000, $this->lotOf($receipt, 'Cà tím')->bao_price);
    }

    public function test_completing_needs_all_prices_and_locks_the_receipt(): void
    {
        $waiting = $this->sendReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);
        $this->assertDomainError('RECEIPT_NOT_RECEIVED', fn () => $this->service->complete($this->admin, $waiting));

        $receipt = $this->receivedReceipt($this->stall, $this->threeLines());
        $this->setPrices($receipt, ['Cà tím' => ['bao' => 300000, 'cost' => 250000], 'Su su' => ['bao' => 80000], 'Bắp cải' => ['cost' => 8000]]);

        $error = $this->assertDomainError('RECEIPT_MISSING_PRICES', fn () => $this->service->complete($this->admin, $receipt));
        $this->assertStringContainsString('Su su, Bắp cải', $error->getMessage());

        $this->setPrices($receipt, ['Su su' => ['cost' => 70000], 'Bắp cải' => ['bao' => 9500]]);
        $done = $this->service->complete($this->admin, $receipt);

        $this->assertSame(ReceiptStatus::Completed, $done->status);
        $this->assertSame($this->admin->id, $done->completed_by);
        $this->assertNotNull($done->completed_at);

        $this->assertDomainError('RECEIPT_NOT_PRICING', fn () => $this->setPrices($done, ['Cà tím' => ['bao' => 1]]));
        $this->assertDomainError('RECEIPT_NOT_RECEIVED', fn () => $this->service->complete($this->admin, $done));
        $this->assertDomainError('RECEIPT_NOT_PRICING', fn () => $this->service->deleteLine($this->admin, $done, $this->line($done, 'Cà tím')->id));
        $this->assertDomainError('RECEIPT_BAO_PRICE_CLOSED', fn () => app(ReceiptService::class)->saveBaoPrices($this->stall, $this->staff, $done->id, [
            ['line_id' => $this->line($done, 'Cà tím')->id, 'bao_price' => 1],
        ]));
        $this->assertSame(1, Receipt::query()->where('status', ReceiptStatus::Completed)->count());
    }
}
