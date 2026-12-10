<?php

namespace Tests\Feature\Crm;

use App\Models\User;
use App\Rules\PlainPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/**
 * Tài khoản của tôi: ai dùng CRM cũng tự sửa họ tên, số điện thoại đăng nhập và đổi mật khẩu của chính mình.
 */
class AccountPageTest extends CrmWebTestCase
{
    private function member(string $password): User
    {
        $member = $this->makeWholesale('viewer');
        $member->forceFill(['name' => 'Lý Văn Kho', 'phone' => '0901555020', 'password' => $password])->save();

        return $member->refresh();
    }

    public function test_any_crm_user_opens_their_own_account_page(): void
    {
        $member = $this->member(Str::random(10).'a1');

        $this->signIn($member)->get('/account')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/account/Index')
            ->where('account.id', $member->id)
            ->where('account.name', 'Lý Văn Kho')
            ->where('account.phone', '0901555020')
            ->where('account.is_owner', false)
            ->missing('account.password'));

        $this->signIn($this->admin)->get('/account')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('account.id', $this->admin->id)
            ->where('account.is_owner', true));

        // Nhân viên sạp không dùng CRM nên không mở được.
        $this->signIn($this->staff)->get('/account')->assertRedirect(route('login'));
    }

    public function test_user_renames_themselves_without_a_password(): void
    {
        $member = $this->member(Str::random(10).'a1');
        $this->signIn($member);

        $this->act('put', '/account', ['name' => '  Lý  Văn Khoa ', 'phone' => '0901 555 020'])
            ->assertSessionHas('success', 'Đã lưu thông tin tài khoản.');
        $this->assertSame('Lý Văn Khoa', $member->refresh()->name);
        $this->assertSame('0901555020', $member->phone);
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.profile_updated', 'user_id' => $member->id]);

        $this->act('put', '/account', ['name' => 'Lý Văn Khoa', 'phone' => '0901555020'])
            ->assertSessionHas('success', 'Thông tin tài khoản không có gì thay đổi.');
        $this->act('put', '/account', ['name' => 'L', 'phone' => '0901555020'])->assertSessionHasErrors('name');
    }

    public function test_changing_the_login_phone_needs_the_current_password(): void
    {
        $password = Str::random(10).'a1';
        $member = $this->member($password);
        $this->signIn($member);

        $this->act('put', '/account', ['name' => 'Lý Văn Kho', 'phone' => '0901555021'])
            ->assertSessionHasErrors(['current_password' => 'Nhập mật khẩu hiện tại để đổi số điện thoại đăng nhập.']);
        $this->act('put', '/account', ['name' => 'Lý Văn Kho', 'phone' => '0901555021', 'current_password' => 'sai-mat-khau'])
            ->assertSessionHasErrors(['current_password' => 'Mật khẩu hiện tại không đúng.']);
        // Mỗi số chỉ gắn với một tài khoản, kể cả tài khoản của sạp. Nhân viên không được biết số đó của ai.
        $this->act('put', '/account', ['name' => 'Lý Văn Kho', 'phone' => '0935555447', 'current_password' => $password])
            ->assertSessionHasErrors(['phone' => 'Số điện thoại này đã có trong hệ thống, hãy dùng số khác.']);
        $this->assertSame('0901555020', $member->refresh()->phone);

        $this->act('put', '/account', ['name' => 'Lý Văn Kho', 'phone' => '0901 555 021', 'current_password' => $password])
            ->assertSessionHas('success', 'Đã lưu thông tin tài khoản.');
        $this->assertSame('0901555021', $member->refresh()->phone);

        // Phiên đang dùng vẫn còn hiệu lực sau khi đổi số.
        $this->get('/account')->assertOk();
    }

    public function test_phone_is_checked_against_existing_accounts_before_saving(): void
    {
        $member = $this->member(Str::random(10).'a1');
        $this->signIn($member);

        // Số chưa ai dùng, viết có khoảng trắng vẫn được chuẩn hóa.
        $this->postJson('/account/phone-check', ['phone' => '0901 555 021'])->assertOk()
            ->assertJson(['available' => true, 'phone' => '0901555021', 'unchanged' => false]);
        // Số của chính mình thì không tính là trùng.
        $this->postJson('/account/phone-check', ['phone' => '0901555020'])->assertOk()
            ->assertJson(['available' => true, 'unchanged' => true]);
        // Số đã gắn với tài khoản khác, của sạp hay của đầu mối đều không dùng được.
        foreach (['0935555447', '0901 555 001'] as $taken) {
            $this->postJson('/account/phone-check', ['phone' => $taken])->assertOk()
                ->assertExactJson(['available' => false, 'message' => 'Số điện thoại này đã có trong hệ thống, hãy dùng số khác.']);
        }
        $this->postJson('/account/phone-check', ['phone' => '0901'])->assertOk()
            ->assertExactJson(['available' => false, 'message' => 'Số điện thoại cần từ 9 tới 11 chữ số.']);
        $this->postJson('/account/phone-check', [])->assertStatus(422);

        // Chủ đầu mối quản lý mọi tài khoản nên được biết số đó của ai.
        $this->signIn($this->admin)->postJson('/account/phone-check', ['phone' => '0935555447'])->assertOk()
            ->assertExactJson(['available' => false, 'message' => 'Số điện thoại này đã gắn với tài khoản Trần Thị Mai.']);
        $this->act('put', '/account', ['name' => 'Chủ đầu mối', 'phone' => '0935555447', 'current_password' => 'password'])
            ->assertSessionHasErrors(['phone' => 'Số điện thoại này đã gắn với tài khoản Trần Thị Mai.']);

        // Kiểm tra không ghi gì vào tài khoản.
        $this->assertSame('0901555020', $member->refresh()->phone);
        $this->assertSame('0901555001', $this->admin->refresh()->phone);
    }

    public function test_wholesale_staff_changes_their_own_password(): void
    {
        $current = Str::random(10).'a1';
        $next = Str::random(10).'a1';
        $member = $this->member($current);
        $this->signIn($member);

        $this->act('put', '/account/password', ['current_password' => 'sai-mat-khau', 'password' => $next, 'password_confirmation' => $next])
            ->assertSessionHasErrors(['current_password' => 'Mật khẩu hiện tại không đúng.']);
        $this->act('put', '/account/password', ['current_password' => $current, 'password' => 'mật khẩu mới 26', 'password_confirmation' => 'mật khẩu mới 26'])
            ->assertSessionHasErrors(['password' => PlainPassword::MESSAGE]);
        $this->assertTrue(Hash::check($current, $member->refresh()->password));

        $this->act('put', '/account/password', ['current_password' => $current, 'password' => $next, 'password_confirmation' => $next])
            ->assertSessionHas('success', 'Đã đổi mật khẩu.');
        $this->assertTrue(Hash::check($next, $member->refresh()->password));
        $this->assertNotNull($member->password_changed_at);

        // Chỉ đổi của chính mình: mật khẩu chủ đầu mối không bị đụng tới, phiên đang dùng vẫn còn.
        $this->assertFalse(Hash::check($next, $this->admin->refresh()->password));
        $this->get('/account')->assertOk();
    }

    public function test_a_password_changed_elsewhere_signs_this_session_out(): void
    {
        $member = $this->member(Str::random(10).'a1');
        $this->signIn($member)->get('/account')->assertOk();

        // Mật khẩu đổi ở máy khác (hoặc chủ đầu mối đặt lại): phiên này còn giữ dấu mật khẩu cũ.
        User::query()->whereKey($member->id)->update(['password' => Hash::make(Str::random(10).'a1')]);
        $this->app['auth']->forgetGuards();

        $this->get('/account')->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_the_new_password_needs_letters_and_digits(): void
    {
        $current = Str::random(6).'a1';
        $member = $this->member($current);
        $this->signIn($member);

        foreach (['12345678', 'matkhaumoi'] as $weak) {
            $this->act('put', '/account/password', ['current_password' => $current, 'password' => $weak, 'password_confirmation' => $weak])
                ->assertSessionHasErrors('password');
        }
        $this->assertTrue(Hash::check($current, $member->refresh()->password));
    }
}
