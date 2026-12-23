<?php

namespace Tests\Feature\Crm;

use App\Notifications\MarketNotification;
use App\Services\Crm\CrmAccess;
use Inertia\Testing\AssertableInertia;

/**
 * Dữ liệu khung HandleInertiaRequests chia sẻ cho mọi trang: người dùng, bảng quyền,
 * vựa trong phạm vi, số việc đang chờ, thông báo chưa đọc, thông báo thành công và lỗi.
 */
class SharedPropsTest extends CrmWebTestCase
{
    public function test_login_screen_shares_nothing_about_the_market(): void
    {
        $this->get(route('login'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.user', null)
            ->where('auth.can', null)
            ->where('auth.sees_cost', false)
            ->where('auth.stalls', null)
            ->where('nav.todo', null)
            ->where('nav.unread_notifications', null)
            ->where('flash.success', null)
            ->where('flash.error', null));
    }

    public function test_owner_gets_full_permissions_and_every_stall(): void
    {
        $this->signIn($this->admin)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/Dashboard')
            ->where('auth.user', [
                'id' => $this->admin->id,
                'name' => 'Thương lái',
                'phone' => '0901555001',
                'role' => 'admin',
                'role_label' => 'Thương lái',
                'is_owner' => true,
            ])
            ->where('auth.can', collect(CrmAccess::FEATURES)->map(fn (array $def): int => $def['max'])->all())
            ->where('auth.sees_cost', true)
            ->where('auth.stalls', [
                ['id' => $this->stall->id, 'code' => 'A1', 'name' => 'Sạp A1', 'is_active' => true],
                ['id' => $this->stallB->id, 'code' => 'A2', 'name' => 'Sạp A2', 'is_active' => true],
            ])
            ->where('nav.todo', ['waiting' => 0, 'short' => 0, 'over' => 0, 'bao_overdue' => 0, 'missing_cost' => 0, 'unclosed_shifts' => 0, 'unconfirmed_shifts' => 0])
            ->where('nav.unread_notifications', 0));
    }

    public function test_user_payload_never_carries_secrets(): void
    {
        $this->signIn($this->admin)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('auth.user.password')
            ->missing('auth.user.remember_token')
            ->missing('auth.user.two_factor_secret')
            ->missing('auth.user.crm_permissions'));
    }

    public function test_staff_gets_their_levels_scope_and_no_cost_groups(): void
    {
        // Thủ kho chỉ phụ trách Sạp A2, không xem giá vốn.
        $user = $this->makeWholesale('warehouse', [$this->stallB]);

        $this->signIn($user)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.user.role', 'wholesale_staff')
            ->where('auth.user.role_label', 'Thủ kho')
            ->where('auth.user.is_owner', false)
            ->where('auth.can.receipts', 2)
            ->where('auth.can.adjustments', 1)
            ->where('auth.can.payables', 0)
            ->where('auth.can.reports_hub', 0)
            ->where('auth.can.cat_staff', 0)
            ->where('auth.sees_cost', false)
            ->where('auth.stalls', [
                ['id' => $this->stallB->id, 'code' => 'A2', 'name' => 'Sạp A2', 'is_active' => true],
            ])
            // Nhóm "thiếu giá vốn" chỉ dành cho người được xem giá vốn.
            ->where('nav.todo', ['waiting' => 0, 'short' => 0, 'over' => 0, 'bao_overdue' => 0, 'unclosed_shifts' => 0, 'unconfirmed_shifts' => 0]));
    }

    public function test_custom_permissions_fall_back_to_a_generic_role_label(): void
    {
        $user = $this->makeWholesale('viewer');
        $user->forceFill(['permission_template' => 'custom'])->save();

        $this->signIn($user)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.user.role_label', 'Nhân viên thương lái'));
    }

    public function test_sidebar_counts_follow_the_stall_scope(): void
    {
        // Một phiếu chờ nhận ở Sạp A1.
        $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]);

        $this->signIn($this->admin)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('nav.todo.waiting', 1));

        $this->signIn($this->makeWholesale('warehouse', [$this->stallB]))->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('nav.todo.waiting', 0));

        $this->signIn($this->makeWholesale('warehouse', [$this->stall]))->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('nav.todo.waiting', 1));
    }

    public function test_staff_without_shift_permission_gets_no_shift_count(): void
    {
        $user = $this->makeWholesale('viewer', levels: ['shifts' => 0, 'receipts' => 0]);

        $this->signIn($user)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.can.shifts', 0)
            ->where('nav.todo', []));
    }

    public function test_unread_notifications_are_counted_per_user(): void
    {
        $this->admin->notify(new MarketNotification('receipt.short', 'Sạp A1 nhận thiếu', 'Phiếu PN-001 thiếu 2 thùng.'));
        $this->admin->notify(new MarketNotification('shift.unclosed', 'Sạp A2 chưa chốt ca', 'Ca ngày 07/12.'));
        $this->admin->notifications()->first()?->markAsRead();

        $this->signIn($this->admin)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('nav.unread_notifications', 1));

        $this->signIn($this->makeWholesale('viewer'))->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('nav.unread_notifications', 0));
    }

    public function test_flash_messages_are_shared_once(): void
    {
        $this->signIn($this->admin)
            ->withSession(['success' => 'Đã lưu phiếu.', 'error' => 'Không gửi được thông báo.'])
            ->get('/')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('flash.success', 'Đã lưu phiếu.')
                ->where('flash.error', 'Không gửi được thông báo.'));
    }
}
