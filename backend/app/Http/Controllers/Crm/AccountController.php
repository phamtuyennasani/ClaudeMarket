<?php

namespace App\Http\Controllers\Crm;

use App\Http\Presenters\CrmPresent;
use App\Rules\PlainPassword;
use App\Services\Activity;
use App\Services\Crm\AccountService;
use App\Services\PushInstallations;
use App\Support\Push\WebPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tài khoản của tôi: người đang đăng nhập CRM tự sửa họ tên, số điện thoại đăng nhập và đổi mật khẩu của chính mình.
 * Ai dùng CRM cũng mở được, không cần quyền riêng. Quyền và phạm vi sạp vẫn do chủ đầu mối cấp ở T27.
 */
class AccountController extends CrmController
{
    public function __construct(private readonly AccountService $accounts) {}

    public function show(Request $request): Response
    {
        return Inertia::render('crm/account/Index', [
            'account' => CrmPresent::account($this->user($request)),
        ]);
    }

    /** Sửa họ tên và số điện thoại đăng nhập. Số điện thoại là tên đăng nhập nên đổi số phải nhập mật khẩu hiện tại. */
    public function update(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
        ]);

        $name = trim((string) preg_replace('/\s+/u', ' ', $data['name']));
        // Số đã có người dùng thì dừng ở đây; chỉ chủ đầu mối được biết số đó của tài khoản nào.
        $phone = $this->accounts->phone($data['phone'], $user->id, $user->isOwner());

        if ($name === $user->name && $phone === $user->phone) {
            return back()->with('success', 'Thông tin tài khoản không có gì thay đổi.');
        }

        if ($phone !== $user->phone) {
            $request->validate([
                'current_password' => ['required', 'string', 'current_password:web'],
            ], [
                'current_password.required' => 'Nhập mật khẩu hiện tại để đổi số điện thoại đăng nhập.',
            ]);
        }

        $before = $user->name.', '.$user->phone;
        $user->forceFill(['name' => $name, 'phone' => $phone])->save();

        Activity::log(null, $user, 'auth.profile_updated', $user, [], $user->name, $before, $user->name.', '.$user->phone);

        return back()->with('success', 'Đã lưu thông tin tài khoản.');
    }

    /**
     * Kiểm một số điện thoại trước khi lưu: đúng độ dài và chưa gắn với tài khoản nào khác.
     * Giao diện gọi lúc đang gõ để báo ngay; lúc lưu máy chủ vẫn kiểm lại.
     */
    public function checkPhone(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['phone' => ['required', 'string', 'max:30']]);

        try {
            $phone = $this->accounts->phone($data['phone'], $user->id, $user->isOwner());
        } catch (ValidationException $e) {
            return response()->json(['available' => false, 'message' => $e->validator->errors()->first('phone')]);
        }

        return response()->json(['available' => true, 'phone' => $phone, 'unchanged' => $phone === $user->phone]);
    }

    /** H17 Đổi mật khẩu của chính mình. Phiên đang dùng được giữ lại, các máy khác phải đăng nhập lại. */
    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'max:100', 'confirmed', 'different:current_password', new PlainPassword, Password::defaults()],
        ], [
            'password.different' => 'Mật khẩu mới phải khác mật khẩu hiện tại.',
        ]);

        $user = $this->user($request);
        $user->forceFill(['password' => $data['password'], 'password_changed_at' => now(), 'remember_token' => null])->save();

        // Giữ phiên hiện tại hợp lệ sau khi mật khẩu đổi.
        $request->session()->put('password_hash_web', $user->getAuthPassword());
        // Phiên ở trình duyệt khác bị đăng xuất thì trình duyệt đó cũng thôi nhận thông báo đẩy.
        $current = $request->cookie(WebPush::COOKIE);
        PushInstallations::removeOtherBrowsers($user, is_string($current) && $current !== '' ? $current : null);
        Activity::log(null, $user, 'auth.password_changed', $user, [], $user->name);

        return back()->with('success', 'Đã đổi mật khẩu.');
    }
}
