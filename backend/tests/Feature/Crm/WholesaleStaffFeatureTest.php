<?php

namespace Tests\Feature\Crm;

use App\Services\Crm\CrmAccess;
use App\Services\Notifier;
use Inertia\Testing\AssertableInertia;

/**
 * Công tắc MARKET_WHOLESALE_STAFF (config market.wholesale_staff). Tắt: trang Nhân viên thương lái 404,
 * mục ẩn khỏi thanh bên, nhân viên thương lái không đăng nhập CRM được và không nhận thông báo.
 * Bộ test chung chạy với công tắc bật (phpunit.xml).
 */
class WholesaleStaffFeatureTest extends CrmWebTestCase
{
    private function turnOff(): void
    {
        config(['market.wholesale_staff' => false]);
    }

    public function test_team_pages_are_hidden_from_the_owner_when_off(): void
    {
        $member = $this->makeWholesale('warehouse');
        $this->turnOff();
        $this->signIn($this->admin);

        $this->get('/team')->assertNotFound();
        $this->get('/team/'.$member->id.'/permissions')->assertNotFound();
        $this->act('post', '/team/'.$member->id.'/lock')->assertNotFound();
        $this->act('put', '/team/'.$member->id.'/permissions', ['levels' => ['adjustments' => 2], 'can_view_cost' => false, 'stall_scope' => 'all'])
            ->assertNotFound();
        $this->assertSame(1, $member->refresh()->crm_permissions['adjustments']);

        // Các trang khác của thương lái vẫn mở.
        $this->get('/settings')->assertOk();
    }

    public function test_owner_sees_the_team_page_and_the_flag_when_on(): void
    {
        $this->signIn($this->admin);

        $this->get('/team')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/team/Index')
            ->where('auth.features.wholesale_staff', true));
    }

    public function test_shared_flag_tells_the_sidebar_to_hide_the_entry_when_off(): void
    {
        $this->turnOff();
        $this->signIn($this->admin);

        $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.features.wholesale_staff', false));
    }

    public function test_wholesale_staff_cannot_log_in_when_off(): void
    {
        $member = $this->makeWholesale('warehouse');
        $member->forceFill(['phone' => '0902555002'])->save();
        $this->turnOff();

        $this->from('/login')->post(route('login.store'), ['phone' => '0902555002', 'password' => 'password'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['phone' => CrmAccess::STAFF_OFF]);
        $this->assertGuest('web');

        // Sai mật khẩu thì vẫn chỉ báo sai, không lộ đây là tài khoản nhân viên thương lái.
        $this->from('/login')->post(route('login.store'), ['phone' => '0902555002', 'password' => 'sai-mat-khau'])
            ->assertSessionHasErrors(['phone' => 'Số điện thoại hoặc mật khẩu không đúng.']);
    }

    public function test_open_staff_session_is_ended_on_the_next_click_when_turned_off(): void
    {
        $this->signIn($this->makeWholesale('warehouse'));
        $this->get('/stock')->assertOk();

        $this->turnOff();

        $this->get('/stock')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['phone' => CrmAccess::STAFF_OFF]);
        $this->assertGuest('web');
    }

    public function test_staff_get_no_notifications_while_off(): void
    {
        $member = $this->makeWholesale('warehouse');
        $this->turnOff();

        Notifier::wholesaler($this->stall->id, 'stall.thu', 'Thử', 'Thông báo thử');

        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertSame(0, $member->notifications()->count());
    }

    public function test_turning_it_back_on_restores_the_account_and_its_permissions(): void
    {
        $member = $this->makeWholesale('warehouse');
        $this->turnOff();
        $this->assertFalse($member->usesCrm());
        $this->assertSame(CrmAccess::NONE, CrmAccess::level($member, 'receipts'));

        config(['market.wholesale_staff' => true]);
        $this->assertTrue($member->usesCrm());
        $this->assertSame(CrmAccess::ACT, CrmAccess::level($member, 'receipts'));
    }
}
