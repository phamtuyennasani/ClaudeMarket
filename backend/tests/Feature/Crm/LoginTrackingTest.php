<?php

namespace Tests\Feature\Crm;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;

class LoginTrackingTest extends CrmTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Đăng nhập thật, không dùng tài khoản đăng nhập sẵn của MarketTestCase.
        $this->app['auth']->forgetGuards();
    }

    public function test_app_login_records_the_time_and_the_device(): void
    {
        $this->assertNull($this->staff->refresh()->last_login_at);

        $this->postJson('/api/v1/auth/login', [
            'phone' => '0935555447',
            'password' => 'matkhau-thu-nghiem',
            'device_name' => 'Máy tính bảng quầy',
            'device_type' => 'tablet',
        ])->assertOk();

        $this->staff->refresh();
        $this->assertTrue($this->staff->last_login_at->equalTo(now()));
        $this->assertSame('Máy tính bảng quầy', $this->staff->last_login_device);

        // Đăng nhập lại từ máy khác vào lúc khác thì ghi đè.
        $this->at('2026-12-09 05:10');
        $this->postJson('/api/v1/auth/login', [
            'phone' => '0935555447',
            'password' => 'matkhau-thu-nghiem',
            'device_type' => 'phone',
        ])->assertOk();

        $this->staff->refresh();
        $this->assertSame('2026-12-09 05:10', $this->staff->last_login_at->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i'));
        $this->assertSame('Điện thoại', $this->staff->last_login_device);
    }

    public function test_a_long_device_name_is_cut_to_fit_the_column(): void
    {
        $name = 'Máy tính bảng quầy số 1 của Sạp A1 đặt cạnh cổng chính';

        $this->postJson('/api/v1/auth/login', [
            'phone' => '0935555447',
            'password' => 'matkhau-thu-nghiem',
            'device_name' => $name,
            'device_type' => 'tablet',
        ])->assertOk();

        $this->assertSame(mb_substr($name, 0, 30), $this->staff->refresh()->last_login_device);
    }

    public function test_a_failed_app_login_records_nothing(): void
    {
        $this->postJson('/api/v1/auth/login', ['phone' => '0935555447', 'password' => 'sai-mat-khau'])
            ->assertStatus(422)->assertJsonPath('code', 'INVALID_CREDENTIALS');

        $this->staff->forceFill(['is_active' => false])->save();
        $this->postJson('/api/v1/auth/login', ['phone' => '0935555447', 'password' => 'matkhau-thu-nghiem'])
            ->assertJsonPath('code', 'ACCOUNT_LOCKED');

        $this->staff->refresh();
        $this->assertNull($this->staff->last_login_at);
        $this->assertNull($this->staff->last_login_device);
    }

    public function test_crm_login_records_the_time_for_the_owner_and_wholesale_staff(): void
    {
        $accountant = $this->makeWholesale('accountant');

        Auth::guard('web')->login($this->admin);
        $this->at('2026-12-08 14:00');
        Auth::guard('web')->login($accountant);

        $this->admin->refresh();
        $this->assertSame('2026-12-08 13:42', $this->admin->last_login_at->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i'));
        $this->assertSame('web', $this->admin->last_login_device);

        $accountant->refresh();
        $this->assertSame('2026-12-08 14:00', $accountant->last_login_at->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i'));
        $this->assertSame('web', $accountant->last_login_device);
    }

    public function test_only_crm_users_on_the_web_guard_are_recorded_by_the_listener(): void
    {
        // Nhân viên sạp không dùng CRM: có lọt vào cổng web cũng không ghi.
        Auth::guard('web')->login($this->staffB);
        $this->assertNull($this->staffB->refresh()->last_login_at);

        // Sự kiện đăng nhập của cổng khác không tính là đăng nhập CRM.
        event(new Login('sanctum', $this->admin, false));
        $this->assertNull($this->admin->refresh()->last_login_at);
    }
}
