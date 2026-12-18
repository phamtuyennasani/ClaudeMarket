<?php

namespace Tests\Feature\Crm;

use App\Support\AppRelease;
use App\Support\Push\WebPush;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

/**
 * Bản APK app vựa trên máy chủ: GitHub Actions chép `app-sap.apk` và `app-sap.json` vào thư mục downloads, CRM đưa
 * bản đang có vào `app_release` cho nút "App vựa", và báo thương lái một lần cho mỗi bản dựng mới.
 */
class AppReleaseTest extends CrmWebTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/app-release-'.uniqid());
        File::ensureDirectoryExists($this->dir);
        config(['market.app_release.dir' => $this->dir]);
        $this->at('2026-12-19 08:00');
    }

    protected function tearDown(): void
    {
        // Chỉ xóa đúng thư mục tạm của bài test này.
        if (isset($this->dir) && str_contains($this->dir, 'app-release-')) {
            File::deleteDirectory($this->dir);
        }

        parent::tearDown();
    }

    /** @param  array<string, mixed>|null  $info */
    private function publish(?array $info, string $apk = 'apk-bytes'): void
    {
        File::put($this->dir.'/'.AppRelease::FILE, $apk);

        if ($info === null) {
            File::delete($this->dir.'/'.AppRelease::INFO);
        } else {
            File::put($this->dir.'/'.AppRelease::INFO, (string) json_encode($info));
        }
    }

    public function test_crm_pages_share_the_latest_release_for_the_download_button(): void
    {
        $this->signIn($this->admin);

        // Chưa có tệp APK: không có nút.
        $this->get('/notifications')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('app_release', null));

        $this->publish(['version' => '0.1.0', 'build' => 38, 'commit' => 'c003d2f', 'built_at' => '2026-12-18T17:04:44Z', 'size' => 9, 'sha256' => 'abc']);

        $this->get('/notifications')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('app_release.version', '0.1.0')
            ->where('app_release.build', 38)
            ->where('app_release.commit', 'c003d2f')
            // Giờ dựng trả theo giờ chợ.
            ->where('app_release.built_at', '2026-12-19T00:04:44+07:00')
            ->where('app_release.size', 9)
            ->where('app_release.url', '/downloads/app-sap.apk?v=38')
            ->where('app_release.key', '38'));

        // Nhân viên thương lái cũng thấy nút tải.
        $this->signIn($this->makeWholesale('viewer'))->get('/notifications')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('app_release.build', 38));
    }

    public function test_an_apk_copied_by_hand_without_the_info_file_is_still_offered(): void
    {
        $this->publish(null, 'hand-made');
        touch($this->dir.'/'.AppRelease::FILE, 1797638400);

        $release = AppRelease::current();

        $this->assertNotNull($release);
        $this->assertNull($release['version']);
        $this->assertNull($release['build']);
        $this->assertSame(9, $release['size']);
        // Không có số bản dựng thì khóa theo giờ sửa của tệp: chép bản khác là khóa đổi.
        $this->assertSame('t1797638400', $release['key']);
        $this->assertSame('/downloads/app-sap.apk?v=t1797638400', $release['url']);
        $this->assertNotNull($release['built_at']);

        // Tệp thông tin hỏng thì coi như không có, không làm lỗi trang.
        File::put($this->dir.'/'.AppRelease::INFO, '{hỏng');
        $this->assertNull(AppRelease::current()['build'] ?? null);

        // Chỉ có tệp thông tin mà thiếu APK: chưa có gì để tải.
        File::delete($this->dir.'/'.AppRelease::FILE);
        File::put($this->dir.'/'.AppRelease::INFO, '{"build":40}');
        $this->assertNull(AppRelease::current());
    }

    public function test_owner_is_told_once_for_each_new_build(): void
    {
        $accountant = $this->makeWholesale('accountant');

        // Chưa có APK, hoặc APK chép tay không rõ bản nào: không báo.
        $this->artisan('market:announce-app-release')->assertSuccessful();
        $this->publish(null);
        $this->artisan('market:announce-app-release')->assertSuccessful();
        $this->assertSame(0, DatabaseNotification::query()->count());

        $this->publish(['version' => '0.1.0', 'build' => 38, 'built_at' => '2026-12-18T17:04:44Z']);
        $this->artisan('market:announce-app-release')->assertSuccessful();
        $this->artisan('market:announce-app-release')->assertSuccessful();

        // Một thông báo cho thương lái; nhân viên thương lái và nhân viên vựa không nhận.
        $this->assertSame(1, DatabaseNotification::query()->count());
        $this->assertSame(0, $accountant->notifications()->count());
        $this->assertSame(0, $this->staff->notifications()->count());

        $note = $this->admin->notifications()->firstOrFail();
        $this->assertSame('app.release', $note->data['kind']);
        $this->assertSame('Có bản app vựa mới', $note->data['title']);
        $this->assertSame('Bản 0.1.0 (số 38), dựng lúc 00:04 19/12/2026. Bấm để mở nút tải APK trên CRM.', $note->data['body']);
        $this->assertSame(['build' => 38], $note->data['data']);

        // Bản dựng kế tiếp: báo thêm một lần.
        $this->publish(['version' => '0.1.1', 'build' => 39, 'built_at' => '2026-12-19T02:00:00Z']);
        $this->artisan('market:announce-app-release')->assertSuccessful();
        $this->assertSame(2, $this->admin->notifications()->count());
    }

    public function test_opening_the_notification_lands_on_the_download_panel(): void
    {
        $this->assertSame('/notifications?app_release=1', WebPush::target('app.release', ['build' => 38]));

        $this->publish(['version' => '0.1.0', 'build' => 38]);
        $this->artisan('market:announce-app-release')->assertSuccessful();
        $note = $this->admin->notifications()->firstOrFail();

        // Bấm thông báo đẩy của trình duyệt: đánh dấu đã đọc rồi mở trang có bảng tải app.
        $this->signIn($this->admin)->get("/notifications/{$note->id}/open")->assertRedirect('/notifications?app_release=1');
        $this->assertNotNull($note->fresh()?->read_at);
        $this->get('/notifications?app_release=1')->assertOk();
    }
}
