<?php

namespace Tests\Feature\Crm;

use App\Models\PushInstallation;
use App\Models\User;
use App\Notifications\MarketNotification;
use App\Services\Notifier;
use App\Services\PushInstallations;
use App\Support\Push\FcmClient;
use App\Support\Push\WebPush;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/**
 * Thông báo đẩy tới trình duyệt của người dùng CRM: đăng ký trình duyệt, gửi kèm thông báo vựa báo về thương lái,
 * mở đúng chứng từ khi bấm, và gỡ trình duyệt khi đăng xuất, đổi tài khoản, đổi mật khẩu.
 * Google được giả bằng Http::fake như ở Api\PushNotificationTest.
 */
class BrowserPushTest extends CrmWebTestCase
{
    private const SEND_URL = 'https://fcm.googleapis.com/v1/projects/claudemarket-thu/messages:send';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private string $credentialsPath;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privatePem);

        $this->credentialsPath = tempnam(sys_get_temp_dir(), 'fcm').'.json';
        file_put_contents($this->credentialsPath, json_encode([
            'type' => 'service_account',
            'project_id' => 'claudemarket-thu',
            'private_key' => $privatePem,
            'client_email' => 'push@claudemarket-thu.iam.gserviceaccount.com',
            'token_uri' => self::TOKEN_URL,
        ]));

        $this->configure();
    }

    protected function tearDown(): void
    {
        @unlink($this->credentialsPath);

        parent::tearDown();
    }

    /** Máy chủ đã cài Firebase; $web là cấu hình "Web app" (null: chưa khai). */
    private function configure(?array $web = ['api_key' => 'khoa-web', 'app_id' => '1:99:web:abc', 'sender_id' => '99', 'vapid_key' => null]): void
    {
        config([
            'services.fcm.credentials' => $this->credentialsPath,
            'services.fcm.web' => $web ?? ['api_key' => null, 'app_id' => null, 'sender_id' => null, 'vapid_key' => null],
        ]);
        $this->app->forgetInstance(FcmClient::class);
    }

    private function fakeGoogle(): void
    {
        Http::fake([
            self::TOKEN_URL => Http::response(['access_token' => 'ma-truy-cap', 'expires_in' => 3599]),
            self::SEND_URL => Http::response(['name' => 'projects/claudemarket-thu/messages/1']),
        ]);
    }

    private function browser(User $user, string $fid = 'fid-trinh-duyet'): PushInstallation
    {
        return PushInstallation::query()->create([
            'installation_id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'platform' => WebPush::PLATFORM,
            'fid' => $fid,
            'permission_status' => 'authorized',
            'last_seen_at' => now(),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function sentMessages(): array
    {
        return Http::recorded(fn (Request $request) => $request->url() === self::SEND_URL)
            ->map(fn (array $pair) => $pair[0]['message'])
            ->values()
            ->all();
    }

    public function test_crm_pages_get_the_firebase_web_config_only_when_the_server_has_it(): void
    {
        $this->signIn($this->admin)->get('/notifications')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('push', [
                'apiKey' => 'khoa-web',
                'projectId' => 'claudemarket-thu',
                'messagingSenderId' => '99',
                'appId' => '1:99:web:abc',
                'vapidKey' => null,
            ]));

        // Chưa khai Web app: không có nút bật thông báo.
        $this->configure(web: null);
        $this->get('/notifications')->assertInertia(fn (AssertableInertia $page) => $page->where('push', null));

        // Có Web app nhưng chưa có khóa service account thì máy chủ cũng không gửi được: coi như chưa cài.
        $this->configure();
        config(['services.fcm.credentials' => null]);
        $this->app->forgetInstance(FcmClient::class);
        $this->get('/notifications')->assertInertia(fn (AssertableInertia $page) => $page->where('push', null));
    }

    public function test_a_browser_registers_updates_and_unregisters_itself(): void
    {
        $id = (string) Str::uuid();

        $this->signIn($this->admin)->putJson('/push-installations/'.$id, ['fid' => 'fid-1', 'permission_status' => 'authorized'])
            ->assertOk()
            ->assertJson(['installation_id' => $id, 'permission_status' => 'authorized'])
            ->assertCookie(WebPush::COOKIE, $id);

        $this->assertDatabaseHas('push_installations', [
            'installation_id' => $id, 'user_id' => $this->admin->id, 'platform' => 'web', 'fid' => 'fid-1', 'token_id' => null,
        ]);

        // Firebase cấp mã mới: cùng trình duyệt gửi lại, không thêm dòng.
        $this->putJson('/push-installations/'.$id, ['fid' => 'fid-2', 'permission_status' => 'authorized'])->assertOk();
        $this->assertSame(['fid-2'], PushInstallation::query()->pluck('fid')->all());

        $this->putJson('/push-installations/khong-phai-uuid', ['fid' => 'x', 'permission_status' => 'authorized'])
            ->assertJsonValidationErrors('installation_id');
        $this->putJson('/push-installations/'.$id, ['fid' => 'x', 'permission_status' => 'provisional'])
            ->assertJsonValidationErrors('permission_status');

        $this->deleteJson('/push-installations/'.$id)->assertOk()->assertCookieExpired(WebPush::COOKIE);
        $this->assertSame(0, PushInstallation::query()->count());
    }

    public function test_registering_needs_a_crm_account_and_the_web_config(): void
    {
        $id = (string) Str::uuid();

        $this->putJson('/push-installations/'.$id, ['fid' => 'fid-1', 'permission_status' => 'authorized'])->assertUnauthorized();

        // Nhân viên vựa dùng app, không đăng ký qua CRM.
        $this->signIn($this->staff)->put('/push-installations/'.$id, ['fid' => 'fid-1', 'permission_status' => 'authorized'])
            ->assertRedirect(route('login'));

        $this->configure(web: null);
        $this->signIn($this->admin)->putJson('/push-installations/'.$id, ['fid' => 'fid-1', 'permission_status' => 'authorized'])
            ->assertNotFound();

        $this->assertSame(0, PushInstallation::query()->count());
    }

    public function test_one_browser_cannot_remove_another_accounts_registration(): void
    {
        $other = $this->browser($this->makeWholesale('viewer'));

        $this->signIn($this->admin)->deleteJson('/push-installations/'.$other->installation_id)->assertOk();

        $this->assertModelExists($other);
    }

    public function test_a_stall_closing_its_shift_is_pushed_to_the_wholesalers_browser(): void
    {
        $this->fakeGoogle();
        $this->browser($this->admin);

        Notifier::wholesaler($this->stall->id, 'shift.closed', 'Vựa đã chốt ca', 'Sạp A1: ca ngày 12/12 đã chốt.', ['shift_id' => 9]);
        Http::assertNothingSent();
        $this->app->terminate();

        $messages = $this->sentMessages();
        $this->assertCount(1, $messages);
        $inbox = $this->admin->notifications()->firstOrFail();
        $this->assertSame('fid-trinh-duyet', $messages[0]['fid']);
        $this->assertSame(['title' => 'Vựa đã chốt ca', 'body' => 'Sạp A1: ca ngày 12/12 đã chốt.'], $messages[0]['notification']);
        $this->assertSame([
            'notification_id' => $inbox->id,
            'kind' => 'shift.closed',
            'url' => "/notifications/{$inbox->id}/open",
        ], $messages[0]['data']);
        $this->assertSame(['Urgency' => 'high', 'TTL' => (string) FcmClient::WEB_TTL], $messages[0]['webpush']['headers']);
    }

    public function test_wholesale_staff_without_the_feature_or_the_stall_get_no_push(): void
    {
        $this->fakeGoogle();
        // Nhân viên chỉ phụ trách Sạp A2 không nhận thông báo của Sạp A1.
        $this->browser($this->makeWholesale('viewer', [$this->stallB]), 'fid-ngoai-pham-vi');

        Notifier::wholesaler($this->stall->id, 'shift.closed', 'Vựa đã chốt ca', 'Sạp A1 chốt ca.');
        $this->app->terminate();

        $this->assertSame([], $this->sentMessages());
    }

    public function test_clicking_a_push_marks_it_read_and_opens_the_document(): void
    {
        $this->admin->notify(new MarketNotification('shift.closed', 'Vựa đã chốt ca', 'Sạp A1 chốt ca.', ['stall_id' => $this->stall->id, 'shift_id' => 9]));
        $notice = $this->admin->notifications()->firstOrFail();

        $this->signIn($this->admin)->get("/notifications/{$notice->id}/open")->assertRedirect('/shifts/9');
        $this->assertNotNull($notice->refresh()->read_at);

        // Chưa đăng nhập (phiên đã hết hạn): qua trang đăng nhập rồi quay lại đúng thông báo.
        $this->app['auth']->forgetGuards();
        $this->post('/logout');
        $this->get("/notifications/{$notice->id}/open")->assertRedirect(route('login'));
    }

    public function test_someone_elses_or_a_missing_notification_opens_the_inbox(): void
    {
        $other = $this->makeWholesale('viewer');
        $other->notify(new MarketNotification('shift.closed', 'Của người khác', 'Sạp A1 chốt ca.', ['shift_id' => 9]));
        $notice = $other->notifications()->firstOrFail();

        $this->signIn($this->admin)->get("/notifications/{$notice->id}/open")->assertRedirect('/notifications');
        $this->assertNull($notice->refresh()->read_at);

        $this->get('/notifications/'.Str::uuid().'/open')->assertRedirect('/notifications');
        $this->get('/notifications/khong-phai-ma/open')->assertRedirect('/notifications');
    }

    public function test_push_target_matches_the_bell_in_the_crm(): void
    {
        // Cùng bảng với notificationTarget() ở resources/js/lib/notifications.ts.
        $this->assertSame('/receipts/7', WebPush::target('receipt.received', ['receipt_id' => 7, 'stall_id' => 1]));
        $this->assertSame('/receipts/7', WebPush::target('shift.closed', ['receipt_id' => 7, 'shift_id' => 9]));
        $this->assertSame('/shifts/9', WebPush::target('shift.closed', ['shift_id' => 9, 'stall_id' => 1]));
        $this->assertSame('/shifts?stall_id=3', WebPush::target('shift.unclosed', ['stall_id' => 3, 'shift_id' => 9]));
        $this->assertSame('/shifts', WebPush::target('shift.unclosed', []));
        $this->assertSame('/notifications', WebPush::target('announcement', ['announcement_id' => 2]));
        $this->assertSame('/notifications', WebPush::target('', ['receipt_id' => 'abc']));
    }

    public function test_signing_out_stops_push_on_this_browser_only(): void
    {
        $here = $this->browser($this->admin, 'fid-may-nay');
        $elsewhere = $this->browser($this->admin, 'fid-may-khac');

        $this->signIn($this->admin)->withCookie(WebPush::COOKIE, $here->installation_id)->post('/logout');

        $this->assertModelMissing($here);
        $this->assertModelExists($elsewhere);
    }

    public function test_another_account_signing_in_on_the_same_browser_takes_it_away_from_the_previous_one(): void
    {
        // Phiên của thương lái hết hạn chứ chưa đăng xuất, trình duyệt vẫn đang đăng ký cho người đó.
        $shared = $this->browser($this->admin, 'fid-may-chung');
        $elsewhere = $this->browser($this->admin, 'fid-may-rieng');
        $next = $this->makeWholesale('viewer');
        $next->forceFill(['phone' => '0901555030', 'password' => 'matkhau-thu-1'])->save();

        $this->withCookie(WebPush::COOKIE, $shared->installation_id)
            ->post('/login', ['phone' => '0901555030', 'password' => 'matkhau-thu-1'])
            ->assertRedirect('/');

        $this->assertModelMissing($shared);
        $this->assertModelExists($elsewhere);
    }

    public function test_the_same_account_signing_in_again_keeps_its_browser(): void
    {
        $this->admin->forceFill(['password' => 'matkhau-thu-1'])->save();
        $here = $this->browser($this->admin);

        $this->withCookie(WebPush::COOKIE, $here->installation_id)
            ->post('/login', ['phone' => '0901555001', 'password' => 'matkhau-thu-1'])
            ->assertRedirect('/');

        $this->assertModelExists($here);
    }

    public function test_changing_the_password_keeps_this_browser_and_drops_the_others(): void
    {
        $current = Str::random(10).'a1';
        $next = Str::random(10).'a1';
        $this->admin->forceFill(['password' => $current])->save();
        $here = $this->browser($this->admin, 'fid-may-nay');
        $elsewhere = $this->browser($this->admin, 'fid-may-khac');
        $phone = PushInstallation::query()->create([
            'installation_id' => (string) Str::uuid(), 'user_id' => $this->staff->id, 'platform' => 'android',
            'fid' => 'fid-app', 'permission_status' => 'authorized',
        ]);

        $this->signIn($this->admin->refresh())->withCookie(WebPush::COOKIE, $here->installation_id);
        $this->act('put', '/account/password', ['current_password' => $current, 'password' => $next, 'password_confirmation' => $next])
            ->assertSessionHas('success', 'Đã đổi mật khẩu.');

        $this->assertModelExists($here);
        $this->assertModelMissing($elsewhere);
        $this->assertModelExists($phone);
    }

    public function test_browsers_count_toward_the_per_account_limit(): void
    {
        $this->signIn($this->admin);

        foreach (range(1, PushInstallations::MAX_PER_USER + 2) as $i) {
            $this->travel(1)->minutes();
            $this->putJson('/push-installations/'.Str::uuid(), ['fid' => 'fid-'.$i, 'permission_status' => 'authorized'])->assertOk();
        }

        $this->assertSame(PushInstallations::MAX_PER_USER, PushInstallation::query()->where('user_id', $this->admin->id)->count());
    }

    public function test_push_test_command_reaches_a_crm_users_browser(): void
    {
        $this->fakeGoogle();
        $this->browser($this->admin);

        $this->artisan('market:push-test', ['phone' => '0901555001'])
            ->expectsOutputToContain('Đã gửi')
            ->assertSuccessful();

        $this->assertSame(['kind' => 'test', 'url' => '/notifications'], $this->sentMessages()[0]['data']);
        $this->assertSame(0, $this->admin->notifications()->count());

        $this->artisan('market:push-test', ['phone' => '0900000000'])
            ->expectsOutputToContain('Không có tài khoản nào dùng số')
            ->assertFailed();
    }
}
