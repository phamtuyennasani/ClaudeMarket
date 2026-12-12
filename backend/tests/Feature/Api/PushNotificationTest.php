<?php

namespace Tests\Feature\Api;

use App\Enums\UserRole;
use App\Jobs\SendPushNotification;
use App\Models\PushInstallation;
use App\Models\User;
use App\Services\Notifier;
use App\Support\Push\FcmClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Thông báo đẩy qua Firebase: gửi kèm mọi thông báo vào hộp thư của người có máy đã đăng ký (nhân viên sạp
 * trên app, người dùng CRM trên trình duyệt; phần của CRM xem thêm Crm\BrowserPushTest).
 * Google được giả bằng Http::fake; khóa service account là cặp khóa RSA tạo riêng cho bài thử.
 */
class PushNotificationTest extends MarketTestCase
{
    private const SEND_URL = 'https://fcm.googleapis.com/v1/projects/claudemarket-thu/messages:send';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private string $publicKey;

    private string $credentialsPath;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privatePem);
        $this->publicKey = openssl_pkey_get_details($key)['key'];

        $this->credentialsPath = tempnam(sys_get_temp_dir(), 'fcm').'.json';
        file_put_contents($this->credentialsPath, json_encode([
            'type' => 'service_account',
            'project_id' => 'claudemarket-thu',
            'private_key' => $privatePem,
            'client_email' => 'push@claudemarket-thu.iam.gserviceaccount.com',
            'token_uri' => self::TOKEN_URL,
        ]));
    }

    protected function tearDown(): void
    {
        @unlink($this->credentialsPath);

        parent::tearDown();
    }

    private function configure(?string $path): void
    {
        config(['services.fcm.credentials' => $path]);
        $this->app->forgetInstance(FcmClient::class);
    }

    private function device(User $user, string $fid, string $permission = 'authorized'): PushInstallation
    {
        return PushInstallation::query()->create([
            'installation_id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'platform' => 'android',
            'fid' => $fid,
            'permission_status' => $permission,
            'last_seen_at' => now(),
        ]);
    }

    /** Google trả mã truy cập; FCM nhận mọi máy trừ những FID trong $gone. */
    private function fakeGoogle(array $gone = []): void
    {
        Http::fake(function (Request $request) use ($gone) {
            if ($request->url() === self::TOKEN_URL) {
                return Http::response(['access_token' => 'ma-truy-cap', 'expires_in' => 3599, 'token_type' => 'Bearer']);
            }

            if (in_array($request['message']['fid'] ?? null, $gone, true)) {
                return Http::response(['error' => [
                    'code' => 404,
                    'status' => 'NOT_FOUND',
                    'message' => 'Requested entity was not found.',
                    'details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'UNREGISTERED']],
                ]], 404);
            }

            return Http::response(['name' => 'projects/claudemarket-thu/messages/1']);
        });
    }

    /** Chạy các việc hẹn "sau khi trả lời" như cuối một yêu cầu thật. */
    private function finishRequest(): void
    {
        $this->app->terminate();
    }

    /** @return list<array<string, mixed>> */
    private function sentMessages(): array
    {
        return Http::recorded(fn (Request $request) => $request->url() === self::SEND_URL)
            ->map(fn (array $pair) => $pair[0]['message'])
            ->values()
            ->all();
    }

    public function test_stall_notification_is_pushed_to_allowed_devices_with_title_body_and_inbox_id(): void
    {
        $this->configure($this->credentialsPath);
        $this->fakeGoogle();
        $this->device($this->staff, 'token-may-ban');
        $this->device($this->staff, 'token-tu-choi', 'denied');
        PushInstallation::query()->create([
            'installation_id' => (string) Str::uuid(), 'user_id' => $this->staff->id, 'platform' => 'android',
            'fid' => null, 'permission_status' => 'authorized',
        ]);

        Notifier::stall($this->stall->id, 'receipt.new', 'Có phiếu nhập hàng mới', 'PN-081226-01, 3 dòng hàng chờ sạp nhận.', ['receipt_id' => 5]);
        Http::assertNothingSent();
        $this->finishRequest();

        $messages = $this->sentMessages();
        $this->assertCount(1, $messages);
        $inbox = $this->staff->notifications()->firstOrFail();
        $this->assertSame('token-may-ban', $messages[0]['fid']);
        $this->assertArrayNotHasKey('token', $messages[0]);
        $this->assertSame(['title' => 'Có phiếu nhập hàng mới', 'body' => 'PN-081226-01, 3 dòng hàng chờ sạp nhận.'], $messages[0]['notification']);
        $this->assertSame(['notification_id' => $inbox->id, 'kind' => 'receipt.new'], $messages[0]['data']);
        $this->assertSame('high', $messages[0]['android']['priority']);
        $this->assertSame(FcmClient::ANDROID_CHANNEL, $messages[0]['android']['notification']['channel_id']);

        Http::assertSent(fn (Request $request) => $request->url() === self::SEND_URL
            && $request->header('Authorization') === ['Bearer ma-truy-cap']);
    }

    public function test_access_token_is_a_signed_service_account_jwt_and_is_reused(): void
    {
        $this->configure($this->credentialsPath);
        $this->fakeGoogle();
        $this->device($this->staff, 'token-may-ban');

        Notifier::stall($this->stall->id, 'announcement', 'Nghỉ chợ', 'Chợ nghỉ ngày 10/12.');
        Notifier::stall($this->stall->id, 'announcement', 'Mở lại', 'Chợ mở lại ngày 11/12.');
        $this->finishRequest();

        $tokenRequests = Http::recorded(fn (Request $request) => $request->url() === self::TOKEN_URL);
        $this->assertCount(1, $tokenRequests, 'Mã truy cập lấy một lần rồi giữ trong cache.');
        $this->assertCount(2, $this->sentMessages());

        $form = $tokenRequests->first()[0]->data();
        $this->assertSame('urn:ietf:params:oauth:grant-type:jwt-bearer', $form['grant_type']);
        [$header, $claims, $signature] = explode('.', $form['assertion']);
        $decode = fn (string $part): string => base64_decode(strtr($part, '-_', '+/'));
        $this->assertSame(['alg' => 'RS256', 'typ' => 'JWT'], json_decode($decode($header), true));
        $payload = json_decode($decode($claims), true);
        $this->assertSame('push@claudemarket-thu.iam.gserviceaccount.com', $payload['iss']);
        $this->assertSame(FcmClient::SCOPE, $payload['scope']);
        $this->assertSame(self::TOKEN_URL, $payload['aud']);
        $this->assertSame(3600, $payload['exp'] - $payload['iat']);
        $this->assertSame(1, openssl_verify("{$header}.{$claims}", $decode($signature), $this->publicKey, OPENSSL_ALGO_SHA256));
    }

    public function test_unregistered_token_removes_only_that_device(): void
    {
        $this->configure($this->credentialsPath);
        $this->fakeGoogle(gone: ['token-da-go-app']);
        $old = $this->device($this->staff, 'token-da-go-app');
        $current = $this->device($this->staff, 'token-may-ban');

        $result = (new SendPushNotification($this->staff->id, 'Tiêu đề', 'Nội dung'))->handle(app(FcmClient::class));

        $this->assertSame('invalid_token', $result[$old->id]->value);
        $this->assertSame('sent', $result[$current->id]->value);
        $this->assertModelMissing($old);
        $this->assertModelExists($current);
    }

    public function test_invalid_argument_about_the_fid_removes_the_device_but_payload_errors_do_not(): void
    {
        $this->configure($this->credentialsPath);
        Http::fake(function (Request $request) {
            if ($request->url() === self::TOKEN_URL) {
                return Http::response(['access_token' => 'ma-truy-cap', 'expires_in' => 3599]);
            }

            $message = $request['message']['fid'] === 'fid-sai'
                ? 'The fid is not a valid Firebase Installation ID.'
                : 'Invalid value at \'message.android.notification.color\'.';

            return Http::response(['error' => ['code' => 400, 'status' => 'INVALID_ARGUMENT', 'message' => $message]], 400);
        });
        $bad = $this->device($this->staff, 'fid-sai');
        $fine = $this->device($this->staff, 'fid-dung');

        (new SendPushNotification($this->staff->id, 'Tiêu đề', 'Nội dung'))->handle(app(FcmClient::class));

        $this->assertModelMissing($bad);
        $this->assertModelExists($fine);
    }

    public function test_server_errors_keep_the_device(): void
    {
        $this->configure($this->credentialsPath);
        Http::fake([
            self::TOKEN_URL => Http::response(['access_token' => 'ma-truy-cap', 'expires_in' => 3599]),
            self::SEND_URL => Http::response(['error' => ['code' => 503, 'status' => 'UNAVAILABLE', 'message' => 'Thử lại sau.']], 503),
        ]);
        $device = $this->device($this->staff, 'token-may-ban');

        $result = (new SendPushNotification($this->staff->id, 'Tiêu đề', 'Nội dung'))->handle(app(FcmClient::class));

        $this->assertSame('failed', $result[$device->id]->value);
        $this->assertModelExists($device);
    }

    public function test_nothing_is_pushed_without_firebase_config(): void
    {
        $this->configure(null);
        Http::fake();
        $this->device($this->staff, 'token-may-ban');

        Notifier::stall($this->stall->id, 'receipt.new', 'Có phiếu nhập hàng mới', 'PN-081226-01');
        $this->finishRequest();

        Http::assertNothingSent();
        $this->assertSame(1, $this->staff->notifications()->count(), 'Thông báo vẫn vào hộp thư.');

        $this->configure('storage/app/private/khong-co-tep.json');
        $this->assertFalse(app(FcmClient::class)->configured());
    }

    public function test_wholesaler_notifications_are_pushed_to_their_browsers_with_a_link(): void
    {
        $this->configure($this->credentialsPath);
        $this->fakeGoogle();
        $admin = User::factory()->create(['phone' => '0901555001']);
        $admin->forceFill(['role' => UserRole::Admin])->save();
        PushInstallation::query()->create([
            'installation_id' => (string) Str::uuid(), 'user_id' => $admin->id, 'platform' => 'web',
            'fid' => 'fid-trinh-duyet-dau-moi', 'permission_status' => 'authorized',
        ]);

        Notifier::wholesaler($this->stall->id, 'shift.closed', 'Sạp đã chốt ca', 'Sạp A1 chốt ca.');
        $this->finishRequest();

        $inbox = $admin->notifications()->firstOrFail();
        $messages = $this->sentMessages();
        $this->assertCount(1, $messages);
        $this->assertSame('fid-trinh-duyet-dau-moi', $messages[0]['fid']);
        // Người dùng CRM có thêm đường dẫn để service worker mở khi bấm; app sạp không có (bài thử đầu).
        $this->assertSame("/notifications/{$inbox->id}/open", $messages[0]['data']['url']);
    }

    public function test_a_crm_user_without_a_registered_browser_is_not_pushed(): void
    {
        $this->configure($this->credentialsPath);
        $this->fakeGoogle();
        $admin = User::factory()->create(['phone' => '0901555001']);
        $admin->forceFill(['role' => UserRole::Admin])->save();

        Notifier::wholesaler($this->stall->id, 'shift.closed', 'Sạp đã chốt ca', 'Sạp A1 chốt ca.');
        $this->finishRequest();

        $this->assertSame(1, $admin->notifications()->count());
        Http::assertNothingSent();
    }

    public function test_push_is_skipped_when_the_inbox_row_was_rolled_back(): void
    {
        $this->configure($this->credentialsPath);
        $this->fakeGoogle();
        $this->device($this->staff, 'token-may-ban');

        $result = (new SendPushNotification($this->staff->id, 'Tiêu đề', 'Nội dung', [
            'notification_id' => (string) Str::uuid(),
            'kind' => 'receipt.new',
        ]))->handle(app(FcmClient::class));

        $this->assertSame([], $result);
        Http::assertNothingSent();
    }

    public function test_long_body_is_shortened_for_the_lock_screen(): void
    {
        $this->configure($this->credentialsPath);
        $this->fakeGoogle();
        $this->device($this->staff, 'token-may-ban');

        (new SendPushNotification($this->staff->id, 'Thông báo dài', str_repeat('Rau về trễ. ', 100)))->handle(app(FcmClient::class));

        $body = $this->sentMessages()[0]['notification']['body'];
        $this->assertSame(400, mb_strlen($body));
        $this->assertStringEndsWith('…', $body);
    }

    public function test_push_test_command_reports_each_device(): void
    {
        $this->configure($this->credentialsPath);
        $this->fakeGoogle(gone: ['token-da-go-app']);
        $this->device($this->staff, 'token-may-ban');
        $this->device($this->staff, 'token-da-go-app');

        $this->artisan('market:push-test', ['phone' => '0935 555 447'])
            ->expectsOutputToContain('claudemarket-thu')
            ->expectsOutputToContain('Đã gửi')
            ->expectsOutputToContain('Mã máy hết hiệu lực, đã xóa máy này')
            ->assertSuccessful();

        $this->assertSame(['kind' => 'test'], $this->sentMessages()[0]['data']);
        $this->assertSame(0, $this->staff->notifications()->count(), 'Lệnh thử không ghi vào hộp thư.');
        $this->assertSame(1, PushInstallation::query()->count());

        $this->configure(null);
        $this->artisan('market:push-test', ['phone' => '0935555447'])->assertFailed();
    }
}
