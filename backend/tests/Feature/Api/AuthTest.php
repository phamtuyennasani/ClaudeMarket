<?php

namespace Tests\Feature\Api;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\LoginThrottle;

class AuthTest extends MarketTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Các bài ở đây đi qua token thật, không dùng tài khoản đăng nhập sẵn.
        $this->app['auth']->forgetGuards();
    }

    private function login(string $device = 'Điện thoại', string $type = 'phone'): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'phone' => '0935 555 447',
            'password' => 'matkhau-thu-nghiem',
            'device_name' => $device,
            'device_type' => $type,
            'remember' => true,
        ])->assertOk()->json('token');
    }

    private function asToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_login_by_phone_returns_token_and_stall_context(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'phone' => '0935 555 447',
            'password' => 'matkhau-thu-nghiem',
            'device_type' => 'phone',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.name', 'Trần Thị Mai')
            ->assertJsonPath('stall.code', 'A1')
            ->assertJsonPath('shift.status', 'open')
            ->assertJsonPath('shift.work_date', '2026-12-08')
            ->assertJsonPath('device.device_type', 'phone');

        $this->asToken($response->json('token'))->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('stall.name', 'Sạp A1');
    }

    public function test_login_from_the_web_build_is_accepted_and_unknown_platforms_are_not(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'phone' => '0935 555 447',
            'password' => 'matkhau-thu-nghiem',
            'device_name' => 'Tablet (trình duyệt)',
            'device_type' => 'tablet',
            'platform' => 'web',
        ]);

        $response->assertOk()->assertJsonPath('device.device_type', 'tablet');
        $this->assertDatabaseHas('personal_access_tokens', [
            'name' => 'Tablet (trình duyệt)',
            'platform' => 'web',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'phone' => '0935 555 447',
            'password' => 'matkhau-thu-nghiem',
            'platform' => 'symbian',
        ])->assertStatus(422)->assertJsonValidationErrors('platform');
    }

    public function test_wrong_password_and_locked_or_non_stall_accounts_are_rejected(): void
    {
        $this->postJson('/api/v1/auth/login', ['phone' => '0935555447', 'password' => 'sai'])
            ->assertStatus(422)->assertJsonPath('code', 'INVALID_CREDENTIALS');

        $this->staff->forceFill(['is_active' => false])->save();
        $this->postJson('/api/v1/auth/login', ['phone' => '0935555447', 'password' => 'matkhau-thu-nghiem'])
            ->assertStatus(403)->assertJsonPath('code', 'ACCOUNT_LOCKED');

        $admin = User::factory()->create(['phone' => '0901555001', 'password' => 'matkhau-thu-nghiem']);
        $admin->forceFill(['role' => UserRole::Admin])->save();
        // Tài khoản CRM nhập đúng mật khẩu cũng nhận câu trả lời y như sai mật khẩu:
        // app không được thành chỗ thử mật khẩu của chủ đầu mối.
        $this->postJson('/api/v1/auth/login', ['phone' => '0901555001', 'password' => 'matkhau-thu-nghiem'])
            ->assertStatus(422)->assertJsonPath('code', 'INVALID_CREDENTIALS');
    }

    public function test_a_phone_is_locked_after_too_many_wrong_passwords_from_any_address(): void
    {
        // Mỗi lần thử đi từ một địa chỉ mạng khác, nên giới hạn theo địa chỉ không chặn được.
        foreach (range(1, LoginThrottle::MAX_ATTEMPTS) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.'.intdiv($i, 250).'.'.($i % 250 + 1)])
                ->postJson('/api/v1/auth/login', ['phone' => '0935555447', 'password' => 'sai-'.$i])
                ->assertStatus(422)->assertJsonPath('code', 'INVALID_CREDENTIALS');
        }

        // Hết lượt: mật khẩu đúng cũng phải chờ, từ địa chỉ mới cũng vậy.
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])
            ->postJson('/api/v1/auth/login', ['phone' => '0935555447', 'password' => 'matkhau-thu-nghiem'])
            ->assertStatus(429)->assertJsonPath('code', 'TOO_MANY_ATTEMPTS');

        $this->travel(LoginThrottle::DECAY_SECONDS + 1)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])
            ->postJson('/api/v1/auth/login', ['phone' => '0935555447', 'password' => 'matkhau-thu-nghiem'])
            ->assertOk();
    }

    public function test_requests_without_a_token_are_unauthorized(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->getJson('/api/v1/sell/products')->assertUnauthorized();
    }

    public function test_a_locked_account_loses_access_with_its_existing_token(): void
    {
        $token = $this->login();
        $this->staff->forceFill(['is_active' => false])->save();

        $this->asToken($token)->getJson('/api/v1/me')->assertStatus(403)->assertJsonPath('code', 'ACCOUNT_LOCKED');
    }

    public function test_changing_password_signs_out_other_devices_only(): void
    {
        $phone = $this->login('Điện thoại', 'phone');
        $tablet = $this->login('iPad', 'tablet');

        $this->asToken($phone)->getJson('/api/v1/me')->assertOk()->assertJsonCount(1, 'other_devices');

        $this->asToken($phone)->putJson('/api/v1/me/password', [
            'current_password' => 'sai-mat-khau',
            'password' => 'matkhau-moi-2026',
            'password_confirmation' => 'matkhau-moi-2026',
        ])->assertStatus(422)->assertJsonPath('code', 'CURRENT_PASSWORD_INVALID');

        // Mật khẩu mới không được có khoảng trắng hoặc chữ có dấu; các máy khác chưa bị đăng xuất.
        foreach (['mat khau moi 2026', 'mậtkhẩumới2026'] as $bad) {
            $this->asToken($phone)->putJson('/api/v1/me/password', [
                'current_password' => 'matkhau-thu-nghiem',
                'password' => $bad,
                'password_confirmation' => $bad,
            ])->assertStatus(422);
        }
        $this->asToken($tablet)->getJson('/api/v1/me')->assertOk();

        $this->asToken($phone)->putJson('/api/v1/me/password', [
            'current_password' => 'matkhau-thu-nghiem',
            'password' => 'matkhau-moi-2026',
            'password_confirmation' => 'matkhau-moi-2026',
        ])->assertOk()->assertJsonPath('revoked_devices', 1);

        $this->asToken($tablet)->getJson('/api/v1/me')->assertUnauthorized();
        $this->asToken($phone)->getJson('/api/v1/me')->assertOk()->assertJsonCount(0, 'other_devices');
    }

    public function test_remember_changes_only_the_current_device_expiry(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'phone' => '0935 555 447',
            'password' => 'matkhau-thu-nghiem',
            'device_name' => 'Điện thoại',
        ])->assertOk();
        $phone = $response->json('token');
        $tablet = $this->login('iPad', 'tablet');
        $this->assertNotNull($response->json('expires_at'));

        // Bật vân tay: phiên của máy này sống qua hạn 16 giờ, nhưng vẫn có hạn.
        $this->asToken($phone)->putJson('/api/v1/auth/remember', ['remember' => true])
            ->assertOk()->assertJsonPath('expires_at', fn ($v) => is_string($v));
        $this->travel(17)->hours();
        $this->asToken($phone)->getJson('/api/v1/me')->assertOk();

        // Tắt vân tay: hết hạn sau 16 giờ kể từ lúc tắt.
        $this->asToken($phone)->putJson('/api/v1/auth/remember', ['remember' => false])
            ->assertOk()->assertJsonPath('expires_at', fn ($v) => is_string($v));
        $this->travel(15)->hours();
        $this->asToken($phone)->getJson('/api/v1/me')->assertOk();
        $this->travel(2)->hours();
        $this->asToken($phone)->getJson('/api/v1/me')->assertUnauthorized();

        // Máy kia không bị đổi.
        $this->asToken($tablet)->getJson('/api/v1/me')->assertOk();
        $this->asToken($tablet)->putJson('/api/v1/auth/remember', [])->assertStatus(422);
    }

    public function test_a_remembered_session_expires_after_idle_days_and_slides_while_used(): void
    {
        config(['market.remember_days' => 30]);
        $token = $this->login();

        // Dùng đều thì hạn lùi ra: 3 lần cách nhau 20 ngày vẫn còn phiên.
        foreach (range(1, 3) as $ignored) {
            $this->travel(20)->days();
            $this->asToken($token)->getJson('/api/v1/me')->assertOk();
        }

        // Bỏ không dùng quá 30 ngày thì phải đăng nhập lại.
        $this->travel(31)->days();
        $this->asToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_logout_revokes_only_the_current_device(): void
    {
        $phone = $this->login('Điện thoại');
        $tablet = $this->login('iPad', 'tablet');

        $this->asToken($phone)->postJson('/api/v1/auth/logout')->assertOk();

        $this->asToken($phone)->getJson('/api/v1/me')->assertUnauthorized();
        $this->asToken($tablet)->getJson('/api/v1/me')->assertOk();
    }
}
