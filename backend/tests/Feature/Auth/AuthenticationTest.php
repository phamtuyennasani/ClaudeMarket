<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Crm\CrmWebTestCase;

/**
 * Đăng nhập CRM bằng số điện thoại: chỉ thương lái và nhân viên thương lái đang hoạt động.
 */
class AuthenticationTest extends CrmWebTestCase
{
    private const ADMIN_PHONE = '0901555001';

    /** Mật khẩu mặc định của UserFactory. */
    private const PASSWORD = 'password';

    private function wholesaleWithPhone(string $phone = '0902555002'): User
    {
        $user = $this->makeWholesale('warehouse');
        $user->forceFill(['phone' => $phone])->save();

        return $user->refresh();
    }

    public function test_login_screen_can_be_rendered(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('auth/Login'));
    }

    public function test_guests_are_sent_to_the_login_screen(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_owner_can_log_in_with_phone_and_password(): void
    {
        $response = $this->post(route('login.store'), ['phone' => self::ADMIN_PHONE, 'password' => self::PASSWORD]);

        $response->assertRedirect(route('crm.dashboard', absolute: false));
        $this->assertAuthenticatedAs($this->admin, 'web');

        // Lần đăng nhập CRM gần nhất được ghi lại để hiện ở trang Nhân viên thương lái.
        $this->admin->refresh();
        $this->assertNotNull($this->admin->last_login_at);
        $this->assertSame('web', $this->admin->last_login_device);
    }

    public function test_wholesale_staff_can_log_in_on_the_same_screen(): void
    {
        $user = $this->wholesaleWithPhone();

        $this->post(route('login.store'), ['phone' => '0902555002', 'password' => self::PASSWORD])
            ->assertRedirect(route('crm.dashboard', absolute: false));

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_phone_is_normalized_before_lookup(): void
    {
        // Gõ có khoảng trắng hoặc đầu số +84 vẫn ra đúng tài khoản.
        foreach (['0901 555 001', '+84 901 555 001', '0901.555.001'] as $typed) {
            $this->post(route('login.store'), ['phone' => $typed, 'password' => self::PASSWORD])
                ->assertRedirect(route('crm.dashboard', absolute: false));

            $this->assertAuthenticatedAs($this->admin, 'web');
            $this->post(route('logout'));
            $this->assertGuest('web');
        }
    }

    public function test_wrong_password_and_unknown_phone_get_the_same_message(): void
    {
        $this->post(route('login.store'), ['phone' => self::ADMIN_PHONE, 'password' => 'sai-mat-khau'])
            ->assertSessionHasErrors(['phone' => 'Số điện thoại hoặc mật khẩu không đúng.']);

        $this->post(route('login.store'), ['phone' => '0909999999', 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['phone' => 'Số điện thoại hoặc mật khẩu không đúng.']);

        $this->assertGuest('web');
    }

    public function test_stall_staff_cannot_log_in_to_the_crm(): void
    {
        // Nhân viên vựa chỉ dùng app; mật khẩu đúng vẫn không vào được CRM.
        $this->post(route('login.store'), ['phone' => '0935555447', 'password' => 'matkhau-thu-nghiem'])
            ->assertSessionHasErrors(['phone' => 'Tài khoản này dùng cho app của vựa, không đăng nhập CRM được.']);

        $this->assertGuest('web');
    }

    public function test_locked_account_cannot_log_in(): void
    {
        $user = $this->wholesaleWithPhone();
        $user->forceFill(['is_active' => false])->save();

        $this->post(route('login.store'), ['phone' => '0902555002', 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['phone' => 'Tài khoản đã bị khóa. Hãy báo thương lái.']);

        $this->assertGuest('web');
    }

    public function test_locked_account_with_wrong_password_does_not_reveal_the_lock(): void
    {
        $user = $this->wholesaleWithPhone();
        $user->forceFill(['is_active' => false])->save();

        $this->post(route('login.store'), ['phone' => '0902555002', 'password' => 'sai-mat-khau'])
            ->assertSessionHasErrors(['phone' => 'Số điện thoại hoặc mật khẩu không đúng.']);
    }

    public function test_login_is_rate_limited_per_phone(): void
    {
        // Năm lần thử trong một phút, kể cả khi gõ số theo kiểu khác nhau.
        foreach (['0901555001', '0901 555 001', '+84901555001', '0901555001', '0901555001'] as $typed) {
            $this->post(route('login.store'), ['phone' => $typed, 'password' => 'sai-mat-khau'])
                ->assertSessionHasErrors(['phone' => 'Số điện thoại hoặc mật khẩu không đúng.']);
        }

        $this->post(route('login.store'), ['phone' => self::ADMIN_PHONE, 'password' => self::PASSWORD])
            ->assertSessionHasErrors(['phone' => 'Nhập sai nhiều lần. Chờ 60 giây rồi thử lại.']);
        $this->assertGuest('web');

        // Số khác không bị ảnh hưởng.
        $this->wholesaleWithPhone();
        $this->post(route('login.store'), ['phone' => '0902555002', 'password' => self::PASSWORD])
            ->assertRedirect(route('crm.dashboard', absolute: false));
    }

    public function test_rate_limited_json_request_gets_429(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(route('login.store'), ['phone' => self::ADMIN_PHONE, 'password' => 'sai-mat-khau'])->assertStatus(422);
        }

        $this->postJson(route('login.store'), ['phone' => self::ADMIN_PHONE, 'password' => self::PASSWORD])
            ->assertStatus(429)
            ->assertJsonPath('errors.phone.0', 'Nhập sai nhiều lần. Chờ 60 giây rồi thử lại.');
    }

    public function test_users_can_log_out(): void
    {
        $this->signIn($this->admin)->post(route('logout'))->assertRedirect('/login');

        $this->assertGuest('web');
    }

    public function test_logged_in_users_skip_the_login_screen(): void
    {
        $this->signIn($this->admin)->get(route('login'))->assertRedirect('/');
    }

    public function test_registration_reset_and_two_factor_routes_are_gone(): void
    {
        foreach (['/register', '/forgot-password', '/reset-password/abc', '/two-factor-challenge', '/passkeys/login/options'] as $path) {
            $this->get($path)->assertNotFound();
        }

        $this->post('/register', ['name' => 'Người lạ', 'phone' => '0909999999', 'password' => 'mat-khau-moi'])->assertNotFound();
        $this->post('/forgot-password', ['email' => 'ai-do@example.com'])->assertNotFound();
        $this->assertSame(0, User::query()->where('phone', '0909999999')->count());

        // Các trang cần đăng nhập của bộ khởi tạo cũng không còn.
        $this->signIn($this->admin);
        foreach (['/dashboard', '/settings/profile', '/settings/security', '/email/verify', '/user/confirm-password'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }
}
