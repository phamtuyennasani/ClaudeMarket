<?php

namespace Tests\Feature\Crm;

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

/**
 * Hai lớp chặn của CRM: "crm" (đúng loại tài khoản, còn hoạt động) và "crm.can" (quyền theo chức năng).
 * Test dùng vài route thử vì trang thật của từng mục làm ở mục 3.3.
 */
class CrmMiddlewareTest extends CrmWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'auth', 'crm'])->prefix('_thu')->group(function () {
            Route::get('receipts', fn () => 'xem phiếu')->middleware('crm.can:receipts');
            Route::post('receipts', fn () => 'sửa phiếu')->middleware('crm.can:receipts,act');
            Route::get('payables', fn () => 'xem công nợ')->middleware('crm.can:payables');
            Route::post('payables', fn () => 'trả nợ')->middleware('crm.can:payables,act');
            Route::get('staff', fn () => 'nhân viên đầu mối')->middleware('crm.can:owner');
            Route::get('unknown', fn () => 'mục lạ')->middleware('crm.can:khong_co');
        });
    }

    public function test_owner_passes_every_check(): void
    {
        $this->signIn($this->admin);

        $this->get('/')->assertOk();
        $this->get('/_thu/receipts')->assertOk();
        $this->post('/_thu/receipts')->assertOk();
        $this->get('/_thu/payables')->assertOk();
        $this->post('/_thu/payables')->assertOk();
        $this->get('/_thu/staff')->assertOk();
    }

    public function test_stall_staff_session_is_ended(): void
    {
        // Nhân viên sạp không đăng nhập CRM được; nếu vẫn có phiên thì bị đăng xuất ngay.
        $this->signIn($this->staff)->get('/')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['phone' => 'Tài khoản này không dùng được CRM hoặc đã bị khóa.']);

        $this->assertGuest('web');
    }

    public function test_account_locked_mid_session_is_logged_out_on_next_request(): void
    {
        $user = $this->makeWholesale('viewer');
        $this->signIn($user)->get('/')->assertOk();

        $user->forceFill(['is_active' => false])->save();

        $this->get('/')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['phone' => 'Tài khoản này không dùng được CRM hoặc đã bị khóa.']);
        $this->assertGuest('web');
    }

    public function test_view_level_can_open_but_not_act(): void
    {
        $this->signIn($this->makeWholesale('viewer'));

        $this->get('/_thu/receipts')->assertOk();
        $this->post('/_thu/receipts')->assertForbidden();
    }

    public function test_act_level_can_do_both(): void
    {
        $this->signIn($this->makeWholesale('warehouse'));

        $this->get('/_thu/receipts')->assertOk();
        $this->post('/_thu/receipts')->assertOk();
    }

    public function test_page_without_permission_shows_the_forbidden_screen(): void
    {
        // Mẫu "Chỉ xem" không có mục Nhật ký và không được xem giá vốn.
        $this->signIn($this->makeWholesale('viewer'));

        $this->get('/_thu/payables')
            ->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('crm/Forbidden')
                ->where('title', 'Nhà cung cấp')
                ->where('needsCost', true));
    }

    public function test_cost_features_need_the_cost_permission_even_when_the_level_is_set(): void
    {
        // Bảng quyền ghi mức 2 cho công nợ nhà cung cấp nhưng quyền giá vốn đang tắt.
        $this->signIn($this->makeWholesale('warehouse', levels: ['payables' => 2], cost: false));

        $this->get('/_thu/payables')->assertForbidden();
        $this->post('/_thu/payables')->assertForbidden();
    }

    public function test_accountant_can_act_on_payables_but_not_owner_pages(): void
    {
        $this->signIn($this->makeWholesale('accountant'));

        $this->get('/_thu/payables')->assertOk();
        $this->post('/_thu/payables')->assertOk();

        $this->get('/_thu/staff')
            ->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('crm/Forbidden')
                ->where('title', 'Chỉ chủ đầu mối dùng mục này')
                ->where('needsCost', false));
    }

    public function test_json_and_write_requests_get_a_plain_403_message(): void
    {
        $this->signIn($this->makeWholesale('viewer'));

        $this->getJson('/_thu/payables')
            ->assertForbidden()
            ->assertJsonPath('message', 'Tài khoản của bạn chưa được cấp quyền thao tác ở mục này.');

        $this->postJson('/_thu/receipts')
            ->assertForbidden()
            ->assertJsonPath('message', 'Tài khoản của bạn chưa được cấp quyền thao tác ở mục này.');
    }

    public function test_unknown_feature_is_denied_for_staff(): void
    {
        $this->signIn($this->makeWholesale('accountant'));

        $this->get('/_thu/unknown')->assertForbidden();
    }

    public function test_guests_never_reach_the_permission_check(): void
    {
        $this->get('/_thu/receipts')->assertRedirect(route('login'));
        $this->post('/_thu/receipts')->assertRedirect(route('login'));
    }
}
