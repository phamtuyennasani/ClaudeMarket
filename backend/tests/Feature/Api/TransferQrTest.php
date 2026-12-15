<?php

namespace Tests\Feature\Api;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/**
 * Chuyển khoản bằng mã QR: app cần tài khoản nhận tiền của vựa (`GET /me`) và mã của đơn, lần thu nợ
 * để làm nội dung chuyển khoản. Mã thu nợ đánh số theo ca như mã đơn.
 */
class TransferQrTest extends MarketTestCase
{
    public function test_me_carries_the_stall_bank_account_once_both_bank_and_number_are_set(): void
    {
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('stall.bank', null);

        $this->stall->forceFill(['bank_bin' => '970436', 'bank_account_no' => '0123456789', 'bank_account_name' => 'NGUYEN VAN A'])->save();
        // Nhân viên đăng nhập sẵn giữ vựa đã nạp ở lệnh trước; lấy lại như một lệnh mới.
        $this->staff->unsetRelation('stall');
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('stall.bank', [
            'bin' => '970436',
            'code' => 'VCB',
            'short_name' => 'Vietcombank',
            'name' => 'Ngân hàng TMCP Ngoại Thương Việt Nam',
            'account_no' => '0123456789',
            'account_name' => 'NGUYEN VAN A',
        ]);

        // Ngân hàng không còn trong danh sách: coi như chưa có tài khoản.
        $this->stall->forceFill(['bank_bin' => '000000'])->save();
        $this->staff->unsetRelation('stall');
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('stall.bank', null);
    }

    public function test_each_collection_gets_a_code_numbered_within_the_shift(): void
    {
        $first = $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 300000, 'payment_method' => 'transfer'])
            ->assertCreated()
            ->assertJsonPath('data.code', 'TN-A1-081226-001')
            ->json('data.id');

        // Khách sỉ đưa dư lúc mua: phần dư thành lần thu nợ, cũng có mã kế tiếp.
        $sale = $this->postJson('/api/v1/sales', [
            'customer_id' => $this->customer->id,
            'cash_given' => 220000,
            'lines' => [['lot_id' => $this->lots['Bắp cải']->id, 'quantity' => 10, 'unit_price' => 12000]],
        ])->assertCreated()->json('data');
        $this->assertSame('DB-A1-081226-001', $sale['code']);

        $ledger = collect($this->getJson('/api/v1/customers/'.$this->customer->id)->assertOk()->json('ledger'))
            ->where('type', 'collection')
            ->pluck('collection.code', 'collection.id');
        $this->assertSame('TN-A1-081226-001', $ledger[$first]);
        $this->assertContains('TN-A1-081226-002', $ledger->values()->all());

        // Đảo lần thu không làm đổi mã, lần thu sau vẫn lấy số kế tiếp.
        $this->postJson('/api/v1/collections/'.$first.'/reverse', ['reason' => 'Ghi nhầm'])->assertOk()->assertJsonPath('data.code', 'TN-A1-081226-001');
        $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 100000])
            ->assertCreated()
            ->assertJsonPath('data.code', 'TN-A1-081226-003');

        // Ca mới: số thu nợ đếm lại từ 1, theo ngày của ca.
        Date::setTestNow(CarbonImmutable::parse('2026-12-09 06:12:00', 'Asia/Ho_Chi_Minh'));
        $this->closeShiftCleanly();
        $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', ['amount' => 50000])
            ->assertCreated()
            ->assertJsonPath('data.code', 'TN-A1-091226-001');
    }
}
