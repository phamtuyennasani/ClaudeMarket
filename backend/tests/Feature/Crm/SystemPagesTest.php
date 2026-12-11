<?php

namespace Tests\Feature\Crm;

use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\PushInstallation;
use App\Models\User;
use App\Notifications\MarketNotification;
use App\Rules\PlainPassword;
use App\Services\Activity;
use App\Services\Crm\CrmAccess;
use App\Support\MarketSettings;
use App\Support\Push\FcmClient;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/**
 * T23 đến T27 Hệ thống qua trình duyệt: thông báo, nhật ký, cài đặt, nhân viên đầu mối và phân quyền.
 */
class SystemPagesTest extends CrmWebTestCase
{
    public function test_inbox_shows_only_my_notifications_and_marks_them_read(): void
    {
        $this->admin->notify(new MarketNotification('receipt.short', 'Sạp A1 nhận thiếu', 'Phiếu PN-001 thiếu 2 thùng.', ['receipt_id' => 7]));
        $this->admin->notify(new MarketNotification('shift.unclosed', 'Sạp A2 chưa chốt ca', 'Ca ngày 07/12.'));
        $other = $this->makeWholesale('viewer');
        $other->notify(new MarketNotification('receipt.short', 'Của người khác', 'Không phải của chủ đầu mối.'));
        $otherId = (string) $other->notifications()->firstOrFail()->id;

        $this->signIn($this->admin)->get('/notifications')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/notifications/Index')
            ->where('tab', 'inbox')
            ->has('notifications.data', 2)
            ->where('unread_count', 2)
            ->where('announcements', null)
            ->where('sent_count', 0)
            ->where('can_view_sent', true)
            ->where('can_send', true)
            // Số nhân viên sẽ nhận ở từng sạp, hiện trong hộp xác nhận gửi thông báo chung.
            ->where('staff_counts.'.$this->stall->id, 1));

        $this->getJson('/notifications/recent')->assertOk()->assertJsonPath('unread_count', 2)->assertJsonCount(2, 'data');

        $first = (string) $this->admin->notifications()->firstOrFail()->id;
        $this->act('post', '/notifications/'.$first.'/read')->assertRedirect('/');
        $this->assertSame(1, $this->admin->unreadNotifications()->count());

        // Không đánh dấu được thông báo của người khác.
        $this->act('post', '/notifications/'.$otherId.'/read')->assertNotFound();
        $this->assertSame(1, $other->unreadNotifications()->count());

        $this->get('/notifications?unread=1')->assertInertia(fn (AssertableInertia $page) => $page->has('notifications.data', 1));

        $this->act('post', '/notifications/read-all')->assertSessionHas('success');
        $this->assertSame(0, $this->admin->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_compose_shows_whether_push_is_ready_and_how_many_devices_get_it(): void
    {
        config(['services.fcm.credentials' => null]);
        $this->app->forgetInstance(FcmClient::class);

        $this->signIn($this->admin)->get('/notifications')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('push_enabled', false)
            ->where('push_devices', null));

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $path = tempnam(sys_get_temp_dir(), 'fcm').'.json';
        file_put_contents($path, json_encode(['project_id' => 'thu', 'client_email' => 'a@thu.iam.gserviceaccount.com', 'private_key' => $pem]));
        config(['services.fcm.credentials' => $path]);
        $this->app->forgetInstance(FcmClient::class);

        foreach ([['tok-1', 'authorized'], ['tok-2', 'authorized'], ['tok-3', 'denied']] as [$fid, $permission]) {
            PushInstallation::query()->create(['installation_id' => (string) Str::uuid(), 'user_id' => $this->staff->id,
                'platform' => 'android', 'fid' => $fid, 'permission_status' => $permission]);
        }

        $this->get('/notifications')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('push_enabled', true)
            // Máy từ chối thông báo không tính.
            ->where('push_devices.'.$this->stall->id, 2));

        // Người không có quyền gửi thì không cần biết.
        $this->signIn($this->makeWholesale('viewer'))->get('/notifications')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('push_enabled', false)
            ->where('push_devices', null));

        @unlink($path);
    }

    public function test_announcement_reaches_staff_of_the_chosen_stalls(): void
    {
        $locked = $this->makeStaff($this->stall, '0935555448', 'Nhân viên đã khóa');
        $locked->forceFill(['is_active' => false])->save();

        $this->signIn($this->admin)->act('post', '/announcements', [
            'title' => 'Nghỉ chợ ngày 10/12', 'body' => 'Chợ nghỉ một ngày để sửa điện.', 'all_stalls' => true,
        ])->assertRedirect('/notifications?tab=sent')->assertSessionHas('success', 'Đã gửi thông báo tới 2 nhân viên của 2 sạp.');

        $announcement = Announcement::query()->firstOrFail();
        $this->assertTrue($announcement->all_stalls);
        $this->assertSame(2, $announcement->recipients_count);
        $this->assertSame(1, $this->notified($this->staff, 'announcement'));
        $this->assertSame(1, $this->notified($this->staffB, 'announcement'));
        $this->assertSame(0, $this->notified($locked, 'announcement'));

        // Gửi riêng Sạp A2.
        $this->act('post', '/announcements', [
            'title' => 'Hàng về trễ', 'body' => 'Xe hàng về lúc 23 giờ.', 'all_stalls' => false, 'stall_ids' => [$this->stallB->id],
        ])->assertSessionHas('success');
        $this->assertSame(1, $this->notified($this->staff, 'announcement'));
        $this->assertSame(2, $this->notified($this->staffB, 'announcement'));

        // Chọn gửi riêng mà không chọn sạp nào.
        $this->act('post', '/announcements', ['title' => 'Thiếu sạp', 'body' => 'Không có nơi nhận.', 'all_stalls' => false])
            ->assertSessionHasErrors('stall_ids');

        // Một nhân viên Sạp A2 đọc thông báo đầu tiên: số người đã xem tăng lên 1.
        $this->staffB->notifications()->get()
            ->first(fn ($n): bool => ($n->data['data']['announcement_id'] ?? null) === $announcement->id)?->markAsRead();

        $this->get('/notifications?tab=sent')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tab', 'sent')
            ->has('announcements', 2)
            ->where('announcements.0.title', 'Hàng về trễ')
            ->where('announcements.0.all_stalls', false)
            ->where('announcements.0.stalls.0.code', 'A2')
            ->where('announcements.0.recipients_count', 1)
            ->where('announcements.0.read_count', 0)
            ->where('announcements.1.title', 'Nghỉ chợ ngày 10/12')
            ->where('announcements.1.all_stalls', true)
            ->where('announcements.1.read_count', 1)
            ->where('announcements.1.sent_by', 'Chủ đầu mối')
            ->where('sent_count', 2));

        // Số trên thẻ Thông báo chung đã gửi có cả khi đang đứng ở hộp thư.
        $this->get('/notifications')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tab', 'inbox')
            ->where('sent_count', 2));
    }

    public function test_announcements_follow_permission_and_scope(): void
    {
        $payload = ['title' => 'Thông báo thử', 'body' => 'Nội dung thử.', 'all_stalls' => true];

        // Mẫu Chỉ xem không có quyền ở mục Thông báo: vẫn đọc hộp thư của mình, không thấy thẻ đã gửi, không gửi được.
        $viewer = $this->makeWholesale('viewer');
        $this->signIn($viewer)->get('/notifications?tab=sent')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tab', 'inbox')
            ->where('announcements', null)
            ->where('can_view_sent', false)
            ->where('can_send', false)
            ->where('staff_counts', null));
        $this->act('post', '/announcements', $payload)->assertForbidden();

        // Người chỉ phụ trách Sạp A2: "tất cả" nghĩa là các sạp trong phạm vi, và không gửi được cho Sạp A1.
        $scoped = $this->makeWholesale('viewer', [$this->stallB], ['notifications' => 2]);
        $this->signIn($scoped)->act('post', '/announcements', $payload)->assertSessionHas('success', 'Đã gửi thông báo tới 1 nhân viên của 1 sạp.');
        $announcement = Announcement::query()->firstOrFail();
        $this->assertFalse($announcement->all_stalls);
        $this->assertSame([$this->stallB->id], $announcement->stall_ids);
        $this->assertSame(0, $this->notified($this->staff, 'announcement'));

        $this->act('post', '/announcements', ['all_stalls' => false, 'stall_ids' => [$this->stall->id]] + $payload)->assertSessionHasErrors('stall_ids');
        $this->assertSame(1, Announcement::query()->count());

        // Thông báo chủ đầu mối gửi mọi sạp không hiện với người bị giới hạn sạp.
        $this->signIn($this->admin)->act('post', '/announcements', $payload)->assertSessionHas('success');
        $this->signIn($scoped)->get('/notifications?tab=sent')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('announcements', 1)
            ->where('sent_count', 1)
            ->where('announcements.0.id', $announcement->id));
    }

    public function test_activity_log_filters_and_scope(): void
    {
        $this->sell();
        $receipt = $this->receivedReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000]]);
        $this->setPrices($receipt, ['Su su' => ['cost' => 60000]]);

        $this->signIn($this->admin)->get('/activity')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/activity/Index')
            ->where('logs.data.0.action', 'receipt.cost_price_entered')
            ->where('logs.data.0.action_label', 'Nhập giá vốn')
            ->where('logs.data.0.user.name', 'Chủ đầu mối')
            ->where('logs.data.0.stall.code', 'A2')
            ->where('logs.data.0.before', 'chưa có')
            ->where('logs.data.0.after', '60.000đ')
            ->has('groups')
            ->has('people', 3));

        $this->get('/activity?group=sale')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.action', 'sale.created')
            ->where('logs.data.0.user.is_stall_staff', true));
        $this->get('/activity?user_id='.$this->staffB->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.action', 'receipt.received'));
        $this->get('/activity?from=2026-12-09')->assertInertia(fn (AssertableInertia $page) => $page->has('logs.data', 0));

        // Ô tìm lọc theo mã chứng từ ghi ở cột Đối tượng.
        $response = $this->get('/activity?q='.$receipt->code)->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->where('filters.q', $receipt->code));
        $targets = collect($response->inertiaProps('logs.data'))->pluck('target');
        $this->assertNotEmpty($targets);
        $this->assertTrue($targets->every(fn (?string $target): bool => str_contains((string) $target, $receipt->code)));
        $this->get('/activity?q=KHONG-CO-MA-NAY')->assertInertia(fn (AssertableInertia $page) => $page->has('logs.data', 0));

        // Người có quyền xem Nhật ký nhưng không có quyền giá vốn: không thấy dòng giá vốn.
        $noCost = $this->makeWholesale('viewer', levels: ['activity' => 1]);
        $response = $this->signIn($noCost)->get('/activity')->assertOk();
        $actions = collect($response->inertiaProps('logs.data'))->pluck('action');
        $this->assertContains('receipt.received', $actions);
        $this->assertNotContains('receipt.cost_price_entered', $actions);
        $this->assertStringNotContainsString('60.000', (string) json_encode($response->inertiaProps('logs'), JSON_UNESCAPED_UNICODE));

        // Dòng về tài khoản đầu mối, cài đặt, nhân viên sạp và số điện thoại của người khác: chỉ chủ đầu mối thấy.
        Activity::log(null, $this->admin, 'team.created', $noCost, [], 'Người mới, 0901555099');
        Activity::log(null, $this->admin, 'settings.updated', null, ['key' => 'video_max_mb'], 'Dung lượng video');
        Activity::log(null, $this->admin, 'auth.profile_updated', $this->admin, [], 'Chủ đầu mối', 'Chủ, 0901555001', 'Chủ, 0901555002');
        Activity::log($this->stall->id, $this->admin, 'staff.updated', $this->staff, [], 'Trần Thị Mai', 'Mai, 0935555447', 'Mai, 0935555440');
        $response = $this->get('/activity')->assertOk();
        $actions = collect($response->inertiaProps('logs.data'))->pluck('action');
        foreach (['team.created', 'settings.updated', 'auth.profile_updated', 'staff.updated'] as $hidden) {
            $this->assertNotContains($hidden, $actions);
        }
        $this->assertStringNotContainsString('0901555', (string) json_encode($response->inertiaProps('logs'), JSON_UNESCAPED_UNICODE));
        $actions = collect($this->signIn($this->admin)->get('/activity')->inertiaProps('logs.data'))->pluck('action');
        $this->assertContains('team.created', $actions);
        $this->assertContains('staff.updated', $actions);

        // Kế toán chỉ phụ trách Sạp A1: không thấy thao tác ở Sạp A2.
        $scoped = $this->makeWholesale('accountant', [$this->stall]);
        $response = $this->signIn($scoped)->get('/activity')->assertOk();
        $this->assertSame(['A1'], collect($response->inertiaProps('logs.data'))->pluck('stall.code')->unique()->values()->all());
        $this->get('/activity?stall_id='.$this->stallB->id)->assertNotFound();

        $this->signIn($this->makeWholesale('viewer'))->get('/activity')->assertForbidden();
    }

    public function test_only_the_owner_opens_settings_and_team(): void
    {
        $accountant = $this->makeWholesale('accountant');
        $this->signIn($accountant);

        foreach (['/settings', '/team', '/team/'.$accountant->id.'/permissions'] as $url) {
            $this->get($url)->assertForbidden()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('crm/Forbidden')
                ->where('title', 'Chỉ chủ đầu mối dùng mục này'));
        }

        $this->act('put', '/settings', ['bao_due_days' => 9])->assertForbidden();
        $this->act('post', '/team', ['name' => 'Người mới', 'phone' => '0901555099', 'password' => Str::random(10).'a1', 'template' => 'viewer'])->assertForbidden();
        // Không tự nâng quyền cho mình được.
        $this->act('put', '/team/'.$accountant->id.'/permissions', ['levels' => ['cat_staff' => 2], 'can_view_cost' => true, 'stall_scope' => 'all'])->assertForbidden();

        $this->assertSame(0, CrmAccess::level($accountant->refresh(), 'cat_staff'));
        $this->assertSame('2', MarketSettings::get('bao_due_days'));
    }

    public function test_owner_saves_settings(): void
    {
        $this->signIn($this->admin)->get('/settings')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/settings/Index')
            ->where('settings.rollover_time', '06:00')
            ->where('settings.bao_due_days', 2)
            ->where('settings.video_max_mb', 200)
            ->where('account.phone', '0901555001')
            ->where('account.is_owner', true)
            ->missing('account.password'));

        $data = ['rollover_time' => '05:30', 'close_remind_time' => '07:00', 'close_alert_time' => '09:00', 'bao_due_days' => 3,
            'bao_remind_time' => '07:00', 'media_retention_months' => 2, 'video_max_mb' => 200];

        $this->act('put', '/settings', $data)->assertRedirect('/')->assertSessionHas('success', 'Đã lưu cài đặt.');
        $this->assertSame('05:30', MarketSettings::get('rollover_time'));
        $this->assertSame(3, MarketSettings::int('bao_due_days'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'settings.updated', 'target' => 'hạn giá báo', 'before_text' => '2', 'after_text' => '3']);
        $this->assertDatabaseCount('activity_logs', 2);

        $this->act('put', '/settings', $data)->assertSessionHas('success', 'Cài đặt không có gì thay đổi.');
        $this->act('put', '/settings', ['rollover_time' => '25:00', 'bao_due_days' => 0] + $data)->assertSessionHasErrors(['rollover_time', 'bao_due_days']);
        $this->act('put', '/settings', ['close_remind_time' => '10:00'] + $data)->assertSessionHasErrors('close_alert_time');
        $this->assertSame('05:30', MarketSettings::get('rollover_time'));
    }

    public function test_owner_changes_their_own_password(): void
    {
        $current = Str::random(10).'a1';
        $next = Str::random(10).'a1';
        $this->admin->forceFill(['password' => $current])->save();
        $this->signIn($this->admin);

        $this->act('put', '/account/password', ['current_password' => 'sai-mat-khau', 'password' => $next, 'password_confirmation' => $next])
            ->assertSessionHasErrors(['current_password' => 'Mật khẩu hiện tại không đúng.']);
        $this->act('put', '/account/password', ['current_password' => $current, 'password' => $next, 'password_confirmation' => $next.'x'])
            ->assertSessionHasErrors('password');
        // Mật khẩu mới không được có khoảng trắng hoặc chữ có dấu.
        foreach (['mat khau moi 2026', 'mậtkhẩumới2026'] as $bad) {
            $this->act('put', '/account/password', ['current_password' => $current, 'password' => $bad, 'password_confirmation' => $bad])
                ->assertSessionHasErrors(['password' => PlainPassword::MESSAGE]);
        }
        $this->assertTrue(Hash::check($current, $this->admin->refresh()->password));

        $this->act('put', '/account/password', ['current_password' => $current, 'password' => $next, 'password_confirmation' => $next])
            ->assertSessionHas('success', 'Đã đổi mật khẩu.');
        $this->assertTrue(Hash::check($next, $this->admin->refresh()->password));
        $this->assertNotNull($this->admin->password_changed_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.password_changed', 'user_id' => $this->admin->id]);

        // Phiên đang dùng vẫn còn hiệu lực.
        $this->get('/settings')->assertOk();
    }

    public function test_owner_adds_a_wholesale_member_from_a_template(): void
    {
        $password = Str::random(10).'a1';

        $response = $this->signIn($this->admin)->act('post', '/team', [
            'name' => 'Phạm  Thị Hoa', 'phone' => '0901 555 010', 'password' => $password, 'template' => 'accountant',
        ]);
        $member = User::query()->where('phone', '0901555010')->firstOrFail();
        $response->assertRedirect('/team/'.$member->id.'/permissions')->assertSessionHas('success');

        $this->assertSame('Phạm Thị Hoa', $member->name);
        $this->assertSame(UserRole::WholesaleStaff, $member->role);
        $this->assertSame('accountant', $member->permission_template);
        $this->assertTrue($member->can_view_cost);
        $this->assertSame(2, CrmAccess::level($member, 'payables'));
        $this->assertNull(CrmAccess::stallIds($member));
        $this->assertTrue(Hash::check($password, $member->password));

        $this->act('post', '/team', ['name' => 'Trùng số', 'phone' => '0935555447', 'password' => $password, 'template' => 'viewer'])
            ->assertSessionHasErrors(['phone' => 'Số điện thoại này đã gắn với tài khoản Trần Thị Mai.']);
        $this->act('post', '/team', ['name' => 'Sai mẫu', 'phone' => '0901555011', 'password' => $password, 'template' => 'owner'])
            ->assertSessionHasErrors('template');
        $this->act('post', '/team', ['name' => 'Mật khẩu có dấu', 'phone' => '0901555012', 'password' => 'mật khẩu 2026', 'template' => 'viewer'])
            ->assertSessionHasErrors(['password' => PlainPassword::MESSAGE]);
        $this->act('post', '/team/'.$member->id.'/password', ['password' => 'mật khẩu 2026'])
            ->assertSessionHasErrors(['password' => PlainPassword::MESSAGE]);
        $this->assertTrue(Hash::check($password, $member->refresh()->password));

        $response = $this->get('/team')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/team/Index')
            ->has('members', 2)
            ->where('members.0.is_owner', true)
            ->where('members.0.template_label', 'Chủ đầu mối')
            ->where('members.1.name', 'Phạm Thị Hoa')
            ->where('members.1.template_label', 'Kế toán')
            ->where('members.1.can_view_cost', true)
            ->where('members.1.stall_scope', 'all')
            ->missing('members.1.password')
            ->has('templates', 3));
    }

    public function test_owner_edits_permissions_scope_and_cost_switch(): void
    {
        $member = $this->makeWholesale('accountant');

        $this->signIn($this->admin)->get('/team/'.$member->id.'/permissions')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/team/Permissions')
            ->where('member.id', $member->id)
            ->where('levels.payables', 2)
            ->where('levels.cat_staff', 0)
            ->where('can_view_cost', true)
            ->where('stall_scope', 'all')
            ->where('stall_ids', [])
            ->has('features', 15)
            ->where('features.0.key', 'receipts')
            ->has('templates', 3)
            ->has('stalls', 2));

        // Tắt giá vốn: các mục cần giá vốn tự về 0 dù gửi lên mức cao; mức vượt trần bị hạ về trần.
        $this->act('put', '/team/'.$member->id.'/permissions', [
            'levels' => ['receipts' => 2, 'payables' => 2, 'reports_hub' => 1, 'sales' => 2, 'cat_staff' => 2],
            'can_view_cost' => false,
            'stall_scope' => 'selected',
            'stall_ids' => [$this->stallB->id],
        ])->assertRedirect('/')->assertSessionHas('success');

        $member->refresh();
        $this->assertSame('custom', $member->permission_template);
        $this->assertFalse(CrmAccess::seesCost($member));
        $this->assertSame(0, CrmAccess::level($member, 'payables'));
        $this->assertSame(0, CrmAccess::level($member, 'reports_hub'));
        $this->assertSame(1, CrmAccess::level($member, 'sales'));
        $this->assertSame(2, CrmAccess::level($member, 'cat_staff'));
        $this->assertSame([$this->stallB->id], CrmAccess::stallIds($member));
        $this->assertDatabaseHas('activity_logs', ['action' => 'team.permissions_changed', 'subject_id' => $member->id]);

        // Chọn phạm vi riêng mà không chọn sạp nào.
        $this->act('put', '/team/'.$member->id.'/permissions', ['levels' => [], 'can_view_cost' => false, 'stall_scope' => 'selected', 'stall_ids' => []])
            ->assertSessionHasErrors('stall_ids');

        // Gửi đúng bảng quyền của mẫu Chỉ xem và trả phạm vi về tất cả sạp: nhận lại tên mẫu.
        $this->act('put', '/team/'.$member->id.'/permissions', [
            'levels' => CrmAccess::TEMPLATES['viewer']['levels'], 'can_view_cost' => false, 'stall_scope' => 'all',
        ])->assertSessionHas('success');
        $member->refresh();
        $this->assertSame('viewer', $member->permission_template);
        $this->assertNull(CrmAccess::stallIds($member));
    }

    public function test_owner_resets_password_and_locks_a_member(): void
    {
        $member = $this->makeWholesale('warehouse');
        $password = Str::random(10).'a1';
        $this->signIn($this->admin);

        $this->act('put', '/team/'.$member->id, ['name' => 'Lý Văn Kho', 'phone' => '0901555020'])->assertSessionHas('success');
        $this->assertSame('0901555020', $member->refresh()->phone);

        $this->act('post', '/team/'.$member->id.'/password', ['password' => $password])->assertSessionHas('success');
        $this->assertTrue(Hash::check($password, $member->refresh()->password));

        $this->act('post', '/team/'.$member->id.'/lock')->assertSessionHas('success', 'Đã khóa Lý Văn Kho.');
        $this->assertFalse($member->refresh()->is_active);

        // Tài khoản bị khóa đang mở CRM: lần bấm kế tiếp bị đưa về trang đăng nhập.
        $this->signIn($member)->get('/')->assertRedirect(route('login'));

        $this->signIn($this->admin)->act('post', '/team/'.$member->id.'/unlock')->assertSessionHas('success');
        $this->assertTrue($member->refresh()->is_active);
    }

    public function test_owner_account_and_stall_staff_are_not_team_targets(): void
    {
        $this->signIn($this->admin);
        $password = Str::random(10).'a1';

        // Tài khoản chủ đầu mối không khóa, không đổi quyền, không đặt lại mật khẩu ở trang này.
        $this->act('post', '/team/'.$this->admin->id.'/lock')->assertSessionHas('error');
        $this->act('post', '/team/'.$this->admin->id.'/password', ['password' => $password])->assertSessionHas('error');
        $this->act('put', '/team/'.$this->admin->id.'/permissions', ['levels' => [], 'can_view_cost' => false, 'stall_scope' => 'all'])->assertSessionHas('error');
        $this->assertTrue($this->admin->refresh()->is_active);
        $this->assertTrue($this->admin->isOwner());

        // Nhân viên sạp không phải đối tượng của trang Nhân viên đầu mối.
        $this->act('post', '/team/'.$this->staff->id.'/lock')->assertNotFound();
        $this->get('/team/'.$this->staff->id.'/permissions')->assertNotFound();
        $this->assertTrue($this->staff->refresh()->is_active);
    }
}
