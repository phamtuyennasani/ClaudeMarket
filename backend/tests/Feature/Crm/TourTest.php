<?php

namespace Tests\Feature\Crm;

use App\Http\Controllers\Crm\System\TourController;
use Inertia\Testing\AssertableInertia;

/**
 * Hướng dẫn từng bước: máy chủ chia sẻ các hướng dẫn đã xem và cờ tự mở, người dùng tự ghi hai thứ đó.
 */
class TourTest extends CrmWebTestCase
{
    public function test_new_user_has_seen_nothing_and_tours_open_by_themselves(): void
    {
        $this->signIn($this->admin)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tour', ['seen' => [], 'auto' => true]));
    }

    public function test_login_screen_shares_no_tour_state(): void
    {
        $this->get(route('login'))->assertInertia(fn (AssertableInertia $page) => $page->where('tour', null));
    }

    public function test_marking_a_tour_seen_is_kept_once_and_shared_on_the_next_page(): void
    {
        $this->signIn($this->admin);

        $this->postJson('/tours/seen', ['key' => 'main'])->assertOk()->assertJson(['seen' => ['main']]);
        $this->postJson('/tours/seen', ['key' => 'crm/receipts/Index'])->assertOk();
        $this->postJson('/tours/seen', ['key' => 'main'])->assertOk()
            ->assertJson(['seen' => ['main', 'crm/receipts/Index']]);

        $this->assertSame(['main', 'crm/receipts/Index'], $this->admin->refresh()->tours_seen);

        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tour.seen', ['main', 'crm/receipts/Index']));
    }

    public function test_wholesale_staff_without_extra_rights_can_record_their_own_tours(): void
    {
        $viewer = $this->makeWholesale('viewer');

        $this->signIn($viewer)->postJson('/tours/seen', ['key' => 'crm/Dashboard'])->assertOk();
        $this->putJson('/tours/auto', ['auto' => false])->assertOk()->assertJson(['auto' => false]);

        $viewer->refresh();
        $this->assertSame(['crm/Dashboard'], $viewer->tours_seen);
        $this->assertFalse($viewer->tours_auto);
        $this->assertNull($this->admin->refresh()->tours_seen);
    }

    public function test_turning_auto_open_off_and_on_again(): void
    {
        $this->signIn($this->admin);

        $this->putJson('/tours/auto', ['auto' => false])->assertOk();
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('tour.auto', false));

        $this->putJson('/tours/auto', ['auto' => true])->assertOk();
        $this->assertTrue($this->admin->refresh()->tours_auto);
    }

    public function test_tour_key_must_look_like_a_page_name(): void
    {
        $this->signIn($this->admin);

        foreach (['', '/etc/passwd', '<script>', 'a b', str_repeat('a', 81)] as $key) {
            $this->postJson('/tours/seen', ['key' => $key])->assertUnprocessable()->assertJsonValidationErrors('key');
        }

        $this->putJson('/tours/auto', ['auto' => 'maybe'])->assertUnprocessable()->assertJsonValidationErrors('auto');
        $this->assertNull($this->admin->refresh()->tours_seen);
    }

    public function test_seen_list_keeps_only_the_latest_entries(): void
    {
        $this->signIn($this->admin);
        $this->admin->forceFill([
            'tours_seen' => array_map(fn (int $i): string => "page-{$i}", range(1, TourController::MAX_SEEN)),
        ])->save();

        $this->postJson('/tours/seen', ['key' => 'main'])->assertOk();

        $seen = $this->admin->refresh()->tours_seen ?? [];
        $this->assertCount(TourController::MAX_SEEN, $seen);
        $this->assertSame('page-2', $seen[0]);
        $this->assertSame('main', $seen[TourController::MAX_SEEN - 1]);
    }

    public function test_guests_and_app_staff_cannot_record_tours(): void
    {
        $this->postJson('/tours/seen', ['key' => 'main'])->assertUnauthorized();

        // Nhân viên sạp dùng app, không dùng CRM: middleware crm đăng xuất và đưa về trang đăng nhập.
        $this->signIn($this->staff)->postJson('/tours/seen', ['key' => 'main'])->assertRedirect(route('login'));
        $this->assertNull($this->staff->refresh()->tours_seen);
    }
}
