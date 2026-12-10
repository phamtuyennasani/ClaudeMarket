<?php

namespace Tests\Feature\Crm;

use App\Support\LoginThrottle;
use Illuminate\Support\Facades\Hash;

/**
 * Chủ đầu mối quên mật khẩu: đặt lại bằng lệnh `market:reset-owner-password` trên máy chủ.
 */
class ResetOwnerPasswordTest extends CrmTestCase
{
    public function test_the_owner_gets_a_new_password_and_is_signed_out_everywhere(): void
    {
        $this->admin->forceFill(['remember_token' => 'cu'])->save();
        foreach (range(1, LoginThrottle::MAX_ATTEMPTS) as $ignored) {
            LoginThrottle::hit($this->admin->phone);
        }
        $this->assertGreaterThan(0, LoginThrottle::secondsBlocked($this->admin->phone));

        $this->artisan('market:reset-owner-password')
            ->expectsQuestion('Mật khẩu mới (ít nhất 8 ký tự, có cả chữ và số)', 'matkhau-moi-2026')
            ->expectsQuestion('Nhập lại mật khẩu mới', 'matkhau-moi-2026')
            ->expectsOutputToContain('Đã đặt lại mật khẩu cho Chủ đầu mối')
            ->assertSuccessful();

        $owner = $this->admin->refresh();
        $this->assertTrue(Hash::check('matkhau-moi-2026', $owner->password));
        $this->assertNull($owner->remember_token);
        $this->assertNotNull($owner->password_changed_at);
        $this->assertSame(0, LoginThrottle::secondsBlocked($owner->phone));
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.password_reset', 'user_id' => $owner->id]);
    }

    public function test_a_weak_or_mistyped_password_changes_nothing(): void
    {
        $before = $this->admin->password;

        $this->artisan('market:reset-owner-password')
            ->expectsQuestion('Mật khẩu mới (ít nhất 8 ký tự, có cả chữ và số)', '12345678')
            ->assertFailed();
        $this->artisan('market:reset-owner-password')
            ->expectsQuestion('Mật khẩu mới (ít nhất 8 ký tự, có cả chữ và số)', 'matkhau-moi-2026')
            ->expectsQuestion('Nhập lại mật khẩu mới', 'matkhau-moi-2027')
            ->expectsOutputToContain('Hai lần nhập chưa giống nhau')
            ->assertFailed();

        $this->assertSame($before, $this->admin->refresh()->password);
    }

    public function test_only_an_owner_account_can_be_reset_this_way(): void
    {
        $member = $this->makeWholesale('accountant');
        $member->forceFill(['phone' => '0901555020'])->save();
        $before = $member->password;

        // Số của nhân viên đầu mối hay nhân viên sạp đều không dùng được ở lệnh này.
        foreach (['0901555020', '0935555447'] as $phone) {
            $this->artisan('market:reset-owner-password', ['phone' => $phone, '--generate' => true])
                ->expectsOutputToContain('Không có chủ đầu mối nào dùng số')
                ->assertFailed();
        }
        $this->assertSame($before, $member->refresh()->password);

        // Ghi số của chủ (có khoảng trắng cũng nhận) và để lệnh tự tạo mật khẩu.
        $old = $this->admin->password;
        $this->artisan('market:reset-owner-password', ['phone' => '0901 555 001', '--generate' => true])
            ->expectsOutputToContain('Mật khẩu mới: ')
            ->assertSuccessful();
        $this->assertNotSame($old, $this->admin->refresh()->password);
    }
}
