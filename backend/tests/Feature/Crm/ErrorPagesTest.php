<?php

namespace Tests\Feature\Crm;

use App\Console\Commands\RenderStaticErrorPages;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use RuntimeException;

/**
 * Trang lỗi 403, 404, 429, 500, 502, 503 (resources/views/errors): tự đứng một mình, tiếng Việt,
 * và bấm chuyển trang trong CRM thì tải lại cả trang để hiện đúng trang lỗi.
 */
class ErrorPagesTest extends CrmWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->prefix('_loi')->group(function () {
            Route::get('500', fn () => throw new RuntimeException('Lỗi bí mật trong mã'));
            Route::get('503', fn () => abort(503, '', ['Retry-After' => 15]));
            Route::get('429', fn () => abort(429, '', ['Retry-After' => 42]));
            Route::get('410', fn () => abort(410));
        });
    }

    public function test_unknown_address_shows_the_404_page(): void
    {
        $this->get('/khong-co-trang-nay')
            ->assertNotFound()
            ->assertSee('Không tìm thấy trang này')
            ->assertSee('Mã lỗi 404')
            ->assertSee('href="/"', false)
            ->assertDontSee('Not Found');
    }

    public function test_typing_the_address_of_a_page_without_permission_shows_the_403_page(): void
    {
        $this->signIn($this->makeWholesale('warehouse', levels: ['adjustments' => 0]));

        $this->get('/adjustments')
            ->assertForbidden()
            ->assertSee('Bạn chưa được cấp quyền vào trang này')
            ->assertSee('Tài khoản của bạn chưa được cấp quyền ở mục Điều chỉnh tồn.')
            ->assertSee('Về Tổng quan')
            ->assertDontSee('crm/Forbidden');
    }

    public function test_view_only_user_opening_a_create_page_is_told_they_can_only_view(): void
    {
        $this->signIn($this->makeWholesale('viewer'));

        $this->get('/receipts/create')
            ->assertForbidden()
            ->assertSee('Tài khoản của bạn chỉ được xem ở mục Phiếu nhập hàng, chưa được thao tác.');
    }

    public function test_navigating_inside_the_crm_to_a_forbidden_page_reloads_the_whole_page(): void
    {
        $this->signIn($this->makeWholesale('warehouse', levels: ['adjustments' => 0]));
        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/')),
        ];

        // Trang được phép vẫn trả trang Inertia như thường (đúng phiên bản giao diện).
        $this->get('/stock', $headers)->assertOk()->assertHeader('X-Inertia', 'true');

        // Trang không có quyền: Inertia được báo tải lại cả trang, lần tải đó nhận trang 403.
        $this->get('/adjustments', $headers)
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/adjustments'));
    }

    public function test_server_error_page_hides_the_details_when_debug_is_off(): void
    {
        config(['app.debug' => false]);

        $this->get('/_loi/500')
            ->assertStatus(500)
            ->assertSee('Hệ thống gặp lỗi khi mở trang này')
            ->assertSee('Mã lỗi 500')
            ->assertDontSee('Lỗi bí mật trong mã');
    }

    public function test_maintenance_page_reloads_itself_after_the_retry_time(): void
    {
        $this->get('/_loi/503')
            ->assertStatus(503)
            ->assertSee('Hệ thống đang cài bản mới')
            ->assertSee('data-retry="15"', false);
    }

    public function test_too_many_requests_page_waits_for_the_retry_time(): void
    {
        $this->get('/_loi/429')
            ->assertStatus(429)
            ->assertSee('Bạn đang thao tác hơi nhanh')
            ->assertSee('data-retry="42"', false);
    }

    public function test_other_client_errors_use_the_shared_page_with_their_own_code(): void
    {
        $this->get('/_loi/410')
            ->assertStatus(410)
            ->assertSee('Không mở được trang này')
            ->assertSee('Mã lỗi 410');
    }

    public function test_api_errors_stay_json(): void
    {
        $this->get('/api/v1/khong-co')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertDontSee('<html', false);
    }

    public function test_error_pages_follow_the_dark_appearance(): void
    {
        $this->withUnencryptedCookie('appearance', 'dark')
            ->get('/khong-co-trang-nay')
            ->assertSee('<html lang="vi" class="dark">', false);
    }

    public function test_static_502_page_for_nginx_matches_the_blade_view(): void
    {
        $this->assertSame(
            RenderStaticErrorPages::render(),
            file_get_contents(public_path(RenderStaticErrorPages::PATH)),
            'public_html/errors/502.html cũ so với resources/views/errors: chạy `php artisan market:error-pages`.',
        );
    }
}
