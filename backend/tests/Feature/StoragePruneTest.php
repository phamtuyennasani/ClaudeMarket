<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Cache\FileStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Dọn phiên và cache theo lịch, để thư mục storage (mỗi tệp một inode của hosting) và các bảng
 * tương ứng không phình: market:prune-sessions, market:prune-cache.
 */
class StoragePruneTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/prune-'.bin2hex(random_bytes(6)));
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    /** Đặt giờ sửa của tệp hay thư mục lùi về trước [$minutes] phút. */
    private function age(string $path, int $minutes): void
    {
        touch($path, now()->getTimestamp() - $minutes * 60);
        clearstatcache();
    }

    /** @return array<int, string> */
    private function names(string $dir): array
    {
        $names = array_values(array_diff((array) scandir($dir), ['.', '..']));
        sort($names);

        return $names;
    }

    public function test_session_files_of_guests_go_early_and_signed_in_ones_stay_until_they_expire(): void
    {
        config(['session.driver' => 'file', 'session.files' => $this->dir, 'session.lifetime' => 120]);
        file_put_contents($this->dir.'/.gitignore', "*\n!.gitignore\n");

        // Trên máy chủ mỗi lệnh là một tiến trình mới: bỏ phiên đang giữ để lệnh sau mở phiên khác.
        $newVisitor = function (): void {
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
            app('auth')->forgetGuards();
        };

        // Một khách mở trang đăng nhập, một người đăng nhập thật: hai tệp phiên do chính Laravel ghi.
        $this->get('/login')->assertOk();
        $guest = $this->dir.'/'.collect($this->names($this->dir))->reject(fn ($n) => $n === '.gitignore')->sole();

        $admin = User::factory()->create(['password' => 'matkhau-thu-1']);
        $admin->forceFill(['role' => UserRole::Admin, 'phone' => '0901555001'])->save();
        $newVisitor();
        $this->post('/login', ['phone' => '0901555001', 'password' => 'matkhau-thu-1'])->assertRedirect('/');
        $signedIn = $this->dir.'/'.collect($this->names($this->dir))
            ->reject(fn ($n) => $n === '.gitignore' || $n === basename($guest))->sole();

        // Chưa tới 30 phút: giữ cả hai.
        $this->age($guest, 29);
        $this->age($signedIn, 29);
        $this->artisan('market:prune-sessions')->assertSuccessful();
        $this->assertFileExists($guest);
        $this->assertFileExists($signedIn);

        // Quá 30 phút không dùng: phiên của khách bị xóa, phiên đã đăng nhập còn.
        $this->age($guest, 31);
        $this->age($signedIn, 119);
        $this->age($this->dir.'/.gitignore', 9999);
        $this->artisan('market:prune-sessions')->assertSuccessful();
        $this->assertFileDoesNotExist($guest);
        $this->assertFileExists($signedIn);

        // Quá hạn của phiên (120 phút): xóa nốt. Tệp .gitignore luôn được chừa.
        $this->age($signedIn, 121);
        $this->artisan('market:prune-sessions')->assertSuccessful();
        $this->assertSame(['.gitignore'], $this->names($this->dir));
    }

    public function test_guest_session_files_live_as_long_as_others_when_the_early_limit_is_off(): void
    {
        config(['session.driver' => 'file', 'session.files' => $this->dir, 'session.lifetime' => 120, 'market.guest_session_minutes' => 0]);

        file_put_contents($this->dir.'/khach', '{"_token":"abc"}');
        $this->age($this->dir.'/khach', 90);
        $this->artisan('market:prune-sessions')->assertSuccessful();
        $this->assertFileExists($this->dir.'/khach');

        $this->age($this->dir.'/khach', 121);
        $this->artisan('market:prune-sessions')->assertSuccessful();
        $this->assertFileDoesNotExist($this->dir.'/khach');
    }

    public function test_session_rows_are_pruned_the_same_way_when_sessions_live_in_the_database(): void
    {
        config(['session.driver' => 'database', 'session.lifetime' => 120]);
        $user = User::factory()->create();
        $row = fn (string $id, ?int $userId, int $minutes) => [
            'id' => $id,
            'user_id' => $userId,
            'payload' => '',
            'last_activity' => now()->getTimestamp() - $minutes * 60,
        ];

        DB::table('sessions')->insert([
            $row('khach-moi', null, 29),
            $row('khach-cu', null, 31),
            $row('da-dang-nhap', $user->id, 119),
            $row('da-dang-nhap-het-han', $user->id, 121),
        ]);

        $this->artisan('market:prune-sessions')->assertSuccessful();

        $this->assertEqualsCanonicalizing(['khach-moi', 'da-dang-nhap'], DB::table('sessions')->pluck('id')->all());
    }

    public function test_expired_cache_files_and_their_empty_folders_are_removed(): void
    {
        config([
            'cache.default' => 'file',
            'cache.stores.file.path' => $this->dir.'/data',
            'cache.stores.file.lock_path' => $this->dir.'/locks',
        ]);
        File::ensureDirectoryExists($this->dir.'/data');
        file_put_contents($this->dir.'/data/.gitignore', "*\n!.gitignore\n");
        file_put_contents($this->dir.'/data/ghi-chu.txt', 'không phải tệp cache');

        // Tệp do chính Laravel ghi: một khóa sắp hết hạn, một còn hạn, một giữ mãi.
        $cache = Cache::store('file');
        $cache->put('het-han', 1, 5);
        $cache->put('con-han', 2, 3600);
        $cache->forever('giu-mai', 3);

        /** @var FileStore $store */
        $store = $cache->getStore();
        $expired = $store->path('het-han');
        $leaf = dirname($expired);
        $parent = dirname($leaf);

        $this->travel(10)->seconds();
        $this->artisan('market:prune-cache')->assertSuccessful();

        $this->assertFileDoesNotExist($expired);
        $this->assertSame(2, $cache->get('con-han'));
        $this->assertSame(3, $cache->get('giu-mai'));
        $this->assertFileExists($this->dir.'/data/.gitignore');
        $this->assertFileExists($this->dir.'/data/ghi-chu.txt');
        // Thư mục vừa rỗng chưa gỡ ngay, phòng một lệnh khác sắp ghi vào đó.
        $this->assertDirectoryExists($leaf);

        // Lần chạy sau, khi thư mục đã rỗng đủ lâu: gỡ từ trong ra ngoài, mỗi lần một tầng.
        $this->age($leaf, 11);
        $this->artisan('market:prune-cache')->assertSuccessful();
        $this->assertDirectoryDoesNotExist($leaf);
        $this->assertDirectoryExists($parent);

        $this->age($parent, 11);
        $this->artisan('market:prune-cache')->assertSuccessful();
        $this->assertDirectoryDoesNotExist($parent);
        $this->assertDirectoryExists($this->dir.'/data');
        $this->assertSame(2, $cache->get('con-han'));
    }

    public function test_a_form_sent_after_its_session_was_pruned_goes_back_with_a_notice(): void
    {
        // Bộ test bỏ qua bước kiểm mã chống giả mạo, nên dựng một trang ném đúng lỗi đó.
        Route::middleware('web')->post('/_test/het-han', fn () => throw new TokenMismatchException('CSRF token mismatch.'));

        $this->from('/login')->post('/_test/het-han')
            ->assertStatus(303)
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Trang để lâu nên đã hết hạn. Hãy thử lại.');

        // Lệnh chờ JSON vẫn nhận mã 419 để tự xử lý.
        $this->postJson('/_test/het-han')->assertStatus(419);
    }
}
