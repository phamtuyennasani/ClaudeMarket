<?php

namespace Tests\Feature\Api;

use App\Models\BankTransfer;
use App\Models\Stall;
use App\Services\BankTransferService;
use App\Support\SepayWebhook;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

/**
 * SePay báo tiền chuyển khoản về (webhook): xác thực bằng khóa tạo ở CRM, chống ghi trùng, tìm mã
 * đơn, mã thu nợ trong nội dung để app đang hiện mã QR chuyển sang màn đã nhận tiền.
 */
class SepayWebhookTest extends MarketTestCase
{
    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->key = SepayWebhook::generate();
    }

    /** @param  array<string, mixed>  $overrides */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'id' => 92704,
            'gateway' => 'VPBank',
            'transactionDate' => '2026-12-08 13:45:10',
            'accountNumber' => '0000000003',
            'subAccount' => '',
            'code' => null,
            'content' => 'DB-A1-081226-001',
            'transferType' => 'in',
            'description' => 'NGUYEN VAN A chuyen tien',
            'transferAmount' => 680000,
            'accumulated' => 0,
            'referenceCode' => 'FT26342123456',
        ], $overrides);
    }

    /** @param  array<string, mixed>  $payload */
    private function webhook(array $payload, ?string $key = null): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Apikey '.($key ?? $this->key)])
            ->postJson('/api/webhooks/sepay', $payload);
    }

    /** Đơn khách lẻ mua 2 thùng cà tím, trả bằng chuyển khoản. */
    private function transferSale(): array
    {
        return $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => 680000,
            'payment_method' => 'transfer',
            'lines' => [['lot_id' => $this->lots['Cà tím']->id, 'quantity' => 2, 'unit_price' => 340000]],
        ])->assertCreated()->json('data');
    }

    public function test_only_requests_carrying_the_crm_key_are_accepted(): void
    {
        $this->postJson('/api/webhooks/sepay', $this->payload())->assertUnauthorized()->assertJsonPath('success', false);
        $this->webhook($this->payload(), 'khoa-sai')->assertUnauthorized();

        // Tắt nhận webhook ở CRM: khóa cũ thôi dùng được.
        SepayWebhook::disable();
        $this->webhook($this->payload())->assertUnauthorized();
        $this->assertSame(0, BankTransfer::query()->count());

        $key = SepayWebhook::generate();
        $this->webhook($this->payload(), $key)->assertOk()->assertExactJson(['success' => true]);
        $this->assertSame(1, BankTransfer::query()->count());
    }

    public function test_hmac_signed_requests_are_checked_against_the_raw_body_and_time(): void
    {
        $body = json_encode($this->payload(['content' => 'chuyen tien']), JSON_UNESCAPED_UNICODE);
        $send = fn (string $raw, int $timestamp, string $signedBody): TestResponse => $this->call('POST', '/api/webhooks/sepay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SEPAY_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_SEPAY_SIGNATURE' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$signedBody, $this->key),
        ], $raw);

        // Nội dung bị sửa giữa đường: chữ ký không khớp.
        $send(str_replace('680000', '6800000', $body), time(), $body)->assertUnauthorized();
        // Lệnh cũ hơn 5 phút: không nhận dù chữ ký đúng.
        $send($body, time() - 600, $body)->assertUnauthorized();
        $this->assertSame(0, BankTransfer::query()->count());

        $send($body, time(), $body)->assertOk()->assertExactJson(['success' => true]);
        $this->assertSame(BankTransfer::UNMATCHED, BankTransfer::query()->sole()->status);
    }

    public function test_transfer_for_a_sale_is_matched_even_when_the_bank_strips_the_dashes(): void
    {
        $sale = $this->transferSale();
        $this->assertSame('DB-A1-081226-001', $sale['code']);

        $this->getJson('/api/v1/sales/'.$sale['id'].'/transfer')->assertOk()->assertJson(['data' => [
            'code' => 'DB-A1-081226-001',
            'status' => 'waiting',
            'expected_amount' => 680000,
            'received_amount' => 0,
            'remaining_amount' => 680000,
            'received_at' => null,
        ]]);

        $this->webhook($this->payload(['content' => 'MBVCB.12345.DBA1081226001.CT tu 0071000 NGUYEN VAN A']))->assertOk();

        $transfer = BankTransfer::query()->sole();
        $this->assertSame(BankTransfer::MATCHED, $transfer->status);
        $this->assertSame($sale['id'], $transfer->sale_id);
        $this->assertSame($this->stall->id, $transfer->stall_id);
        $this->assertSame('DB-A1-081226-001', $transfer->matched_code);

        $this->getJson('/api/v1/sales/'.$sale['id'].'/transfer')->assertOk()->assertJson(['data' => [
            'status' => 'received',
            'received_amount' => 680000,
            'remaining_amount' => 0,
            'received_at' => '2026-12-08T13:45:10+07:00',
            'gateway' => 'VPBank',
            'transfers_count' => 1,
        ]]);
        $this->getJson('/api/v1/sales/'.$sale['id'])->assertOk()
            ->assertJsonPath('data.transfer.status', 'received')
            ->assertJsonPath('data.transfer.code', 'DB-A1-081226-001');

        // Nhân viên vựa nhận thông báo (app mở đúng đơn khi bấm).
        $notice = $this->staff->notifications()->sole();
        $this->assertSame('transfer.received', $notice->data['kind']);
        $this->assertSame('Đã nhận chuyển khoản 680.000đ', $notice->data['title']);
        $this->assertSame('Đơn DB-A1-081226-001, Khách lẻ. VPBank lúc 13:45.', $notice->data['body']);
        $this->assertSame($sale['id'], $notice->data['data']['sale_id']);

        // SePay gửi lại cùng giao dịch: vẫn trả thành công, không ghi, không báo thêm.
        $this->webhook($this->payload(['content' => 'MBVCB.12345.DBA1081226001.CT tu 0071000 NGUYEN VAN A']))
            ->assertOk()
            ->assertExactJson(['success' => true]);
        $this->assertSame(1, BankTransfer::query()->count());
        $this->assertSame(1, $this->staff->notifications()->count());
    }

    public function test_partial_and_extra_money_is_reported_without_touching_the_sale(): void
    {
        $sale = $this->transferSale();

        $this->webhook($this->payload(['id' => 1, 'content' => 'DB A1 081226 001', 'transferAmount' => 300000]))->assertOk();
        $this->getJson('/api/v1/sales/'.$sale['id'].'/transfer')->assertOk()
            ->assertJsonPath('data.status', 'partial')
            ->assertJsonPath('data.remaining_amount', 380000);
        $notice = $this->staff->notifications()->latest()->first();
        $this->assertSame('transfer.mismatch', $notice->data['kind']);
        $this->assertSame('Mới nhận 300.000đ / 680.000đ', $notice->data['title']);

        $this->webhook($this->payload(['id' => 2, 'content' => 'db-a1-081226-001 chuyen them', 'transferAmount' => 400000]))->assertOk();
        $this->getJson('/api/v1/sales/'.$sale['id'].'/transfer')->assertOk()
            ->assertJsonPath('data.status', 'over')
            ->assertJsonPath('data.received_amount', 700000)
            ->assertJsonPath('data.transfers_count', 2);

        // Số tiền của đơn giữ nguyên như lúc bán.
        $this->getJson('/api/v1/sales/'.$sale['id'])->assertOk()
            ->assertJsonPath('data.cash_given', 680000)
            ->assertJsonPath('data.paid_amount', 680000);
    }

    public function test_paying_the_rest_reports_the_full_amount_received(): void
    {
        $sale = $this->transferSale();

        $this->webhook($this->payload(['id' => 1, 'content' => 'DB-A1-081226-001', 'transferAmount' => 500000]))->assertOk();
        $this->webhook($this->payload(['id' => 2, 'content' => 'DB-A1-081226-001 chuyen them', 'transferAmount' => 180000]))->assertOk();

        $this->getJson('/api/v1/sales/'.$sale['id'].'/transfer')->assertOk()
            ->assertJsonPath('data.status', 'received')
            ->assertJsonPath('data.received_amount', 680000);
        $notices = $this->staff->notifications()->get();
        $this->assertCount(2, $notices);
        $notice = $notices->firstWhere('data.kind', 'transfer.received');
        $this->assertNotNull($notice);
        $this->assertSame('Đã nhận đủ chuyển khoản 680.000đ', $notice->data['title']);
        $this->assertSame('Đơn DB-A1-081226-001, Khách lẻ. Lần cuối 180.000đ, VPBank lúc 13:45.', $notice->data['body']);
    }

    public function test_transfer_for_a_debt_collection_is_matched_by_its_code(): void
    {
        $collection = $this->postJson('/api/v1/customers/'.$this->customer->id.'/collections', [
            'amount' => 1000000,
            'payment_method' => 'transfer',
        ])->assertCreated()->json('data');
        $this->assertSame('TN-A1-081226-001', $collection['code']);

        $this->getJson('/api/v1/collections/'.$collection['id'].'/transfer')->assertOk()->assertJsonPath('data.status', 'waiting');

        $this->webhook($this->payload(['content' => 'QUAN COM UT MUOI TNA1081226001', 'transferAmount' => 1000000]))->assertOk();

        $this->assertSame($collection['id'], BankTransfer::query()->sole()->debt_collection_id);
        $this->getJson('/api/v1/collections/'.$collection['id'].'/transfer')->assertOk()
            ->assertJsonPath('data.code', 'TN-A1-081226-001')
            ->assertJsonPath('data.status', 'received');
        $notice = $this->staff->notifications()->sole();
        $this->assertSame('Lần thu nợ TN-A1-081226-001, Quán cơm Út Mười. VPBank lúc 13:45.', $notice->data['body']);
        $this->assertSame($this->customer->id, $notice->data['data']['customer_id']);
    }

    public function test_unmatched_and_outgoing_transactions_are_kept_for_the_crm_only(): void
    {
        $this->transferSale();
        $this->webhook($this->payload(['id' => 1, 'content' => 'chuyen tien hang']))->assertOk();
        $this->webhook($this->payload(['id' => 2, 'content' => 'DB-A1-081226-001', 'transferType' => 'out']))->assertOk();
        // Mã của vựa khác hoặc mã không có thật: không gắn.
        $this->webhook($this->payload(['id' => 3, 'content' => 'DB-A1-081226-099']))->assertOk();

        $this->assertSame(
            [1 => BankTransfer::UNMATCHED, 2 => BankTransfer::OUTGOING, 3 => BankTransfer::UNMATCHED],
            BankTransfer::query()->pluck('status', 'provider_id')->all(),
        );
        $this->assertSame(0, BankTransfer::query()->whereNotNull('sale_id')->count());
        $this->assertSame(0, $this->staff->notifications()->count());
    }

    /** Chế độ thử của SePay gửi `id` bằng 0: phải nhận được, nhưng không được coi là tiền đã về. */
    public function test_sepay_test_transactions_are_accepted_but_never_count_as_money(): void
    {
        $sale = $this->transferSale();
        $test = $this->payload(['id' => 0, 'referenceCode' => 'SB1A2B3C4D5E']);

        $this->webhook($test)->assertOk()->assertExactJson(['success' => true]);
        $this->webhook($test)->assertOk();
        $this->assertSame(1, BankTransfer::query()->count());
        // Lần thử khác cũng mang id 0 nhưng vẫn hiện thành dòng riêng.
        $this->webhook($this->payload(['id' => 0, 'referenceCode' => 'SB5E4D3C2B1A']))->assertOk();
        $this->assertSame(2, BankTransfer::query()->where('provider', BankTransferService::TEST_PROVIDER)->count());

        // Giao dịch mô phỏng có id thật vẫn là giao dịch thử, và không chiếm id của giao dịch thật.
        $this->withHeaders(['User-Agent' => 'SePay-Testmode-Webhook/1.0']);
        $this->webhook($this->payload(['id' => 92704]))->assertOk();
        $this->assertSame(0, BankTransfer::query()->whereNotNull('sale_id')->count());
        $this->getJson('/api/v1/sales/'.$sale['id'].'/transfer')->assertOk()->assertJsonPath('data.status', 'waiting');

        $this->withHeaders(['User-Agent' => 'SePay']);
        $this->webhook($this->payload(['id' => 92704]))->assertOk();
        $this->assertSame($sale['id'], BankTransfer::query()->where('provider', 'sepay')->sole()->sale_id);
    }

    public function test_codes_of_other_stalls_are_told_apart(): void
    {
        $b2 = Stall::create(['code' => 'B-2', 'name' => 'Sạp B2']);
        $staffB = $this->makeStaff($b2, '0935555448', 'Lê Văn B');
        $sale = $this->transferSale();

        // Vựa B-2 không có đơn này: nội dung "DB-B2-…" không gắn vào đơn của A1.
        $this->webhook($this->payload(['id' => 1, 'content' => 'DBB2081226001']))->assertOk();
        $this->assertNull(BankTransfer::query()->where('provider_id', 1)->value('sale_id'));

        $this->webhook($this->payload(['id' => 2, 'content' => 'DBA1081226001']))->assertOk();
        $this->assertSame($sale['id'], BankTransfer::query()->where('provider_id', 2)->value('sale_id'));
        $this->assertSame(0, $staffB->notifications()->count());
    }

    public function test_status_endpoints_stay_inside_the_stall(): void
    {
        $cash = $this->postJson('/api/v1/sales', [
            'customer_id' => null,
            'cash_given' => 680000,
            'lines' => [['lot_id' => $this->lots['Cà tím']->id, 'quantity' => 2, 'unit_price' => 340000]],
        ])->assertCreated()->json('data');
        // Đơn tiền mặt: không có tiền chuyển khoản để chờ.
        $this->getJson('/api/v1/sales/'.$cash['id'].'/transfer')->assertOk()->assertJsonPath('data', null);
        $this->getJson('/api/v1/sales/'.$cash['id'])->assertOk()->assertJsonPath('data.transfer', null);

        $other = Stall::create(['code' => 'A2', 'name' => 'Sạp A2']);
        $this->actingAsStaffOf($other);
        $this->getJson('/api/v1/sales/'.$cash['id'].'/transfer')->assertNotFound()->assertJsonPath('code', 'SALE_NOT_FOUND');
        $this->getJson('/api/v1/collections/999/transfer')->assertNotFound()->assertJsonPath('code', 'COLLECTION_NOT_FOUND');
    }

    public function test_webhook_has_its_own_rate_limit_apart_from_guest_api_calls(): void
    {
        // SePay gọi không kèm token của app: bỏ người dùng bộ test đặt sẵn.
        $this->app['auth']->forgetGuards();

        // Quá cả 60 lệnh một phút của API chưa đăng nhập lẫn 120 của lớp chặn dồn dập: vẫn nhận đủ.
        for ($i = 1; $i <= 130; $i++) {
            $this->webhook($this->payload(['id' => $i, 'content' => 'chuyen tien']))
                ->assertOk()
                ->assertHeader('X-RateLimit-Limit', (string) SepayWebhook::MAX_PER_MINUTE);
        }
        $this->assertSame(130, BankTransfer::query()->count());

        // Lệnh sai khóa cũng tính vào ngưỡng riêng của webhook: người lạ gọi dồn dập thì bị chặn.
        for ($i = 131; $i <= SepayWebhook::MAX_PER_MINUTE; $i++) {
            $this->webhook($this->payload(['id' => $i]), 'khoa-sai')->assertUnauthorized();
        }
        $this->webhook($this->payload(['id' => 9999]))
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS');
        $this->assertSame(130, BankTransfer::query()->count());

        // Webhook không ăn vào phần của app chưa đăng nhập cùng địa chỉ mạng.
        $this->flushHeaders()->getJson('/api/v1/me')->assertUnauthorized();
    }

    private function actingAsStaffOf(Stall $stall): void
    {
        Sanctum::actingAs($this->makeStaff($stall, '0935555449', 'Nhân viên A2'), ['stall-app']);
    }
}
