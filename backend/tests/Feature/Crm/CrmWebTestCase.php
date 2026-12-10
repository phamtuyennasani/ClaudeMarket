<?php

namespace Tests\Feature\Crm;

use App\Models\Sale;
use App\Models\User;
use App\Services\SaleService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nền cho test trang web của CRM. MarketTestCase đăng nhập sẵn nhân viên sạp bằng Sanctum và đổi guard mặc định;
 * ở đây trả về guard "web" như khi chạy thật, và bắt đầu ở trạng thái chưa đăng nhập.
 */
abstract class CrmWebTestCase extends CrmTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Auth::forgetGuards();
        Auth::shouldUse('web');
    }

    /** Đăng nhập CRM bằng phiên web. */
    protected function signIn(User $user): static
    {
        // Đổi người giữa một bài test: bỏ dấu mật khẩu của người trước, như phiên mới sau khi đăng nhập thật.
        // Không bỏ thì AuthenticateSession thấy dấu không khớp và đăng xuất.
        $this->app['session']->forget('password_hash_web');

        return $this->actingAs($user, 'web');
    }

    /**
     * Gửi một thao tác ghi như trình duyệt đang chạy Inertia: thành công hay lỗi nghiệp vụ đều quay về
     * trang trước kèm thông báo trong phiên, thay vì trả JSON.
     *
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    protected function act(string $method, string $uri, array $data = []): TestResponse
    {
        $response = $this->from('/')->withHeader('X-Inertia', 'true')->{$method}($uri, $data);
        $this->withoutHeader('X-Inertia');

        return $response;
    }

    /** Nhân viên Sạp A1 bán đơn mẫu trong thiết kế: 1.515.000đ, khách đưa 1.000.000đ, ghi nợ 515.000đ. */
    protected function sell(int $cash = 1000000): Sale
    {
        return app(SaleService::class)->create($this->stall, $this->staff, $this->designOrder($cash));
    }
}
