<?php

namespace Tests\Feature\Crm;

use App\Models\BankTransfer;
use App\Services\BankTransferService;
use App\Support\SepayWebhook;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Trang Chuyển khoản của CRM: thương lái tạo khóa webhook SePay và xem các giao dịch ngân hàng báo về.
 */
class TransferPagesTest extends CrmWebTestCase
{
    public function test_owner_creates_rotates_and_disables_the_webhook_key(): void
    {
        $this->signIn($this->admin)->get('/transfers')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('crm/transfers/Index')
            ->where('webhook.url', url('/api/webhooks/sepay'))
            ->where('webhook.key', null)
            ->where('counts.all', 0));

        $this->act('post', '/transfers/key')->assertRedirect('/')->assertSessionHas('success', 'Đã tạo khóa. Dán địa chỉ và khóa này vào webhook trên SePay.');
        $first = SepayWebhook::key();
        $this->assertNotNull($first);
        $this->assertSame(48, strlen($first));
        // Khóa lưu mã hóa, không để nguyên văn trong bảng.
        $this->assertDatabaseMissing('settings', ['key' => 'sepay_webhook_key', 'value' => $first]);

        $this->get('/transfers')->assertInertia(fn (Assert $page) => $page->where('webhook.key', $first));

        $this->act('post', '/transfers/key')->assertSessionHas('success', 'Đã tạo khóa mới. Dán khóa này vào webhook trên SePay, khóa cũ không dùng được nữa.');
        $this->assertNotSame($first, SepayWebhook::key());
        $this->assertDatabaseHas('activity_logs', ['action' => 'settings.sepay_key', 'after_text' => 'Khóa mới']);

        $this->act('delete', '/transfers/key')->assertSessionHas('success', 'Đã tắt nhận webhook SePay.');
        $this->assertNull(SepayWebhook::key());
    }

    public function test_log_lists_matched_and_unmatched_transfers(): void
    {
        $sale = $this->sell();
        $service = app(BankTransferService::class);
        // Khách chuyển thiếu rồi chuyển thêm: mỗi dòng mang tổng đã nhận của đơn, không chỉ số của dòng.
        $service->record(['id' => 1, 'gateway' => 'VPBank', 'transferType' => 'in', 'transferAmount' => 600000, 'content' => $sale->code.' chuyen tien', 'transactionDate' => '2026-12-08 13:50:00']);
        $service->record(['id' => 2, 'gateway' => 'VPBank', 'transferType' => 'in', 'transferAmount' => 50000, 'content' => 'tien ve khong ma', 'transactionDate' => '2026-12-08 13:55:00']);
        $service->record(['id' => 3, 'gateway' => 'VPBank', 'transferType' => 'in', 'transferAmount' => 400000, 'content' => $sale->code.' chuyen them', 'transactionDate' => '2026-12-08 13:58:00']);

        $this->signIn($this->admin)->get('/transfers')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('counts.all', 3)
            ->where('counts.unmatched', 1)
            ->has('transfers.data', 3)
            ->where('transfers.data.0.status', BankTransfer::MATCHED)
            ->where('transfers.data.0.sale.received_amount', 1000000)
            ->where('transfers.data.1.status', BankTransfer::UNMATCHED)
            ->where('transfers.data.1.sale', null)
            ->where('transfers.data.2.status', BankTransfer::MATCHED)
            ->where('transfers.data.2.sale.code', $sale->code)
            ->where('transfers.data.2.sale.expected_amount', 1000000)
            ->where('transfers.data.2.sale.received_amount', 1000000)
            ->where('transfers.data.2.stall.code', 'A1'));

        $this->get('/transfers?status=unmatched')->assertInertia(fn (Assert $page) => $page
            ->where('status', 'unmatched')
            ->has('transfers.data', 1)
            ->where('transfers.data.0.content', 'tien ve khong ma'));
    }

    public function test_only_the_owner_opens_the_transfer_page(): void
    {
        $this->signIn($this->makeWholesale('accountant'));

        $this->get('/transfers')->assertForbidden();
        $this->act('post', '/transfers/key')->assertForbidden();
        $this->assertNull(SepayWebhook::key());
    }
}
