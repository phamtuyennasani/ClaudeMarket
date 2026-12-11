<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Http\Middleware\GuestFloodGuard;
use App\Models\IdempotencyKey;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\LoginThrottle;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Lớp chặn tấn công chung: giới hạn tần suất, header bảo vệ trình duyệt, địa chỉ mạng thật
 * sau proxy và dọn bảng phình theo thời gian.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_and_api_answers_carry_browser_protection_headers(): void
    {
        foreach ([$this->get('/login'), $this->postJson('/api/v1/auth/login', [])] as $response) {
            $response->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $this->assertStringContainsString("frame-ancestors 'self'", (string) $response->headers->get('Content-Security-Policy'));
            // Máy phát triển chạy http: không ép https.
            $response->assertHeaderMissing('Strict-Transport-Security');
        }
    }

    public function test_one_address_flooding_the_app_api_without_signing_in_gets_429(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->postJson('/api/v1/auth/login', [])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', [])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS')
            ->assertJsonPath('meta.retry_after', fn ($s) => $s >= 1 && $s <= 60);

        // Máy khác (địa chỉ khác) vẫn gọi được.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'])
            ->postJson('/api/v1/auth/login', [])
            ->assertStatus(422);
    }

    public function test_crm_pages_are_limited_per_account_and_per_address_for_guests(): void
    {
        $this->get('/login')->assertOk()->assertHeader('X-RateLimit-Limit', '120');

        $admin = User::factory()->create();
        $admin->forceFill(['role' => UserRole::Admin, 'phone' => '0901555001'])->save();

        $this->actingAs($admin->refresh())->get('/')->assertOk()->assertHeader('X-RateLimit-Limit', '1000');
    }

    public function test_client_address_comes_from_the_proxy_header_only_when_the_proxy_is_trusted(): void
    {
        Route::get('/_test/ip', fn (Request $request) => $request->ip());
        $viaProxy = fn () => $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
            ->withHeader('X-Forwarded-For', '203.0.113.9')
            ->get('/_test/ip');

        try {
            // Chưa khai proxy: header X-Forwarded-For do ai cũng tự gửi được nên bị bỏ qua.
            config(['trustedproxy.proxies' => null]);
            $this->assertSame('10.0.0.5', $viaProxy()->getContent());

            config(['trustedproxy.proxies' => '10.0.0.5']);
            $this->assertSame('203.0.113.9', $viaProxy()->getContent());
        } finally {
            Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
        }
    }

    public function test_requests_without_any_login_are_cut_off_per_address_before_a_session_is_opened(): void
    {
        // Phiên lưu trong cơ sở dữ liệu như máy chủ thật, để đếm được số phiên đã mở. Trên máy
        // chủ mỗi lệnh là một tiến trình mới; bộ test dùng chung một ứng dụng nên phải bỏ phiên
        // đang giữ trước mỗi lệnh, không thì các lệnh dùng lại cùng một phiên.
        config(['session.driver' => 'database']);
        $newProcess = function (): void {
            app('session')->forgetDrivers();
            app('auth')->forgetGuards();
        };

        // Trang CRM, không cookie: mỗi lệnh đều bị chuyển về /login cho tới ngưỡng.
        for ($i = 0; $i < GuestFloodGuard::MAX_PER_MINUTE; $i++) {
            $newProcess();
            $this->get('/')->assertRedirect('/login');
        }

        $newProcess();
        $blocked = $this->get('/');
        $blocked->assertStatus(429)->assertHeader('Retry-After')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringContainsString('Gửi quá nhiều yêu cầu', (string) $blocked->getContent());
        // Bị chặn trước khi mở phiên: không có cookie phiên nào được cấp, bảng sessions không thêm dòng.
        $this->assertNull($blocked->getCookie((string) config('session.cookie'), false));
        $this->assertSame(GuestFloodGuard::MAX_PER_MINUTE, DB::table('sessions')->count());

        // API không token cùng chung bộ đếm, trả đúng dạng lỗi của API.
        $this->getJson('/api/v1/me')
            ->assertStatus(429)
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS')
            ->assertJsonPath('meta.retry_after', fn ($s) => $s >= 1 && $s <= 60);

        // Cookie phiên tự bịa không giải mã được nên vẫn bị đếm.
        $this->disableCookieEncryption()->withCookie((string) config('session.cookie'), 'cookie-tu-bia')
            ->get('/')->assertStatus(429);

        // Lệnh có kèm token đi tiếp (token sai thì Sanctum từ chối), địa chỉ khác không bị ảnh hưởng.
        $this->withToken('1|token-khong-co-that')->getJson('/api/v1/me')->assertStatus(401);
        $newProcess();
        $this->flushHeaders()->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'])
            ->get('/')->assertRedirect('/login');

        // Cả loạt lệnh bị chặn ở trên chỉ thêm đúng một phiên, của địa chỉ khác vừa gọi.
        $this->assertSame(GuestFloodGuard::MAX_PER_MINUTE + 1, DB::table('sessions')->count());
    }

    public function test_guests_holding_a_real_session_cookie_are_limited_before_the_login_check(): void
    {
        // Cookie do máy chủ cấp (bộ test tự mã hóa như máy chủ): qua lớp chặn ở trên, nhưng
        // giới hạn "web" giờ chạy trước bước kiểm đăng nhập nên vẫn dừng ở 120 lệnh một phút.
        $visit = fn () => $this->withCookie((string) config('session.cookie'), str_repeat('a', 40))->get('/');

        for ($i = 0; $i < 120; $i++) {
            $visit()->assertRedirect('/login');
        }

        $visit()->assertStatus(429)->assertHeader('X-RateLimit-Limit', '120');
    }

    public function test_one_address_trying_many_phone_numbers_is_blocked_at_both_logins(): void
    {
        $try = fn (int $i) => $this->postJson('/api/v1/auth/login', [
            'phone' => '09000'.str_pad((string) $i, 5, '0', STR_PAD_LEFT),
            'password' => 'sai-mat-khau',
        ]);

        for ($i = 0; $i < LoginThrottle::MAX_ATTEMPTS_PER_IP; $i++) {
            $try($i)->assertStatus(422)->assertJsonPath('code', 'INVALID_CREDENTIALS');
        }

        $try(99999)->assertStatus(429)->assertJsonPath('code', 'TOO_MANY_ATTEMPTS');

        // Cửa đăng nhập CRM dùng chung bộ đếm.
        $crm = $this->postJson('/login', ['phone' => '0900099998', 'password' => 'sai-mat-khau'])->assertStatus(429);
        $this->assertStringContainsString('Mạng này', (string) $crm->json('errors.phone.0'));

        // Địa chỉ khác vẫn thử được.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20']);
        $try(99997)->assertStatus(422);
    }

    public function test_business_errors_are_not_written_to_the_log_but_real_errors_are(): void
    {
        $handler = app(ExceptionHandler::class);

        $this->assertFalse($handler->shouldReport(DomainException::invalid('Số điện thoại hoặc mật khẩu không đúng.', 'INVALID_CREDENTIALS')));
        $this->assertTrue($handler->shouldReport(new RuntimeException('lỗi thật')));
    }

    public function test_heavy_endpoints_have_their_own_tighter_limit(): void
    {
        foreach (['api.v1.offline.snapshot', 'api.v1.reports.summary', 'crm.reports.hub-profit', 'crm.reports.stall-revenue', 'crm.reports.lot-profit', 'crm.reports.shrinkage'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertContains('throttle:heavy', $route->gatherMiddleware(), $name);
        }

        $user = User::factory()->create();
        $limit = RateLimiter::limiter('heavy')(Request::create('/reports/hub-profit')->setUserResolver(fn () => $user));

        $this->assertSame(60, $limit->maxAttempts);
        $this->assertSame('heavy:'.$user->id, $limit->key);
    }

    public function test_expired_rows_of_the_database_cache_are_pruned(): void
    {
        config(['cache.default' => 'database']);
        $row = fn (string $key, int $offset) => ['key' => $key, 'value' => 'i:1;', 'expiration' => now()->getTimestamp() + $offset];

        DB::table('cache')->insert([$row('het-han', -10), $row('con-han', 600)]);
        DB::table('cache_locks')->insert([
            ['key' => 'khoa-het-han', 'owner' => 'a', 'expiration' => now()->getTimestamp() - 10],
            ['key' => 'khoa-con-han', 'owner' => 'b', 'expiration' => now()->getTimestamp() + 600],
        ]);

        $this->artisan('market:prune-cache')->assertSuccessful();

        $this->assertSame(['con-han'], DB::table('cache')->pluck('key')->all());
        $this->assertSame(['khoa-con-han'], DB::table('cache_locks')->pluck('key')->all());
    }

    public function test_debug_pages_are_forced_off_in_production(): void
    {
        config(['app.debug' => true]);
        $this->app->detectEnvironment(fn () => 'production');

        (new AppServiceProvider($this->app))->boot();

        $this->assertFalse(config('app.debug'));
    }

    public function test_old_idempotency_records_are_pruned(): void
    {
        $user = User::factory()->create();
        $make = fn (string $key, int $daysAgo) => IdempotencyKey::create([
            'user_id' => $user->id,
            'key' => $key,
            'method' => 'POST',
            'path' => 'api/v1/sales',
            'request_hash' => str_repeat('a', 64),
            'response_status' => 201,
            'response_body' => '{}',
        ])->forceFill(['created_at' => now()->subDays($daysAgo)])->save();

        $make('cu', IdempotencyKey::KEEP_DAYS + 1);
        $make('moi', IdempotencyKey::KEEP_DAYS - 1);

        $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]])->assertSuccessful();

        $this->assertSame(['moi'], IdempotencyKey::query()->pluck('key')->all());
    }
}
