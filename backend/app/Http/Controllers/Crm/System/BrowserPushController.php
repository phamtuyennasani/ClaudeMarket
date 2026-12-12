<?php

namespace App\Http\Controllers\Crm\System;

use App\Http\Controllers\Crm\CrmController;
use App\Services\PushInstallations;
use App\Support\Push\WebPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Trình duyệt của người dùng CRM đăng ký nhận thông báo đẩy (nút Bật thông báo ở chuông trên thanh trên).
 * Cùng bảng và cùng cách gửi với app sạp, nền tảng ghi là `web`; xem App\Notifications\Channels\PushChannel.
 */
class BrowserPushController extends CrmController
{
    public function update(Request $request, string $installation): JsonResponse
    {
        abort_unless(WebPush::enabled(), 404);

        $request->merge(['installation_id' => $installation]);

        $request->validate([
            'installation_id' => ['required', 'uuid'],
            'fid' => ['nullable', 'string', 'max:4096'],
            'permission_status' => ['required', 'in:authorized,denied,not_determined'],
        ]);

        $record = PushInstallations::register(
            $this->user($request),
            $installation,
            WebPush::PLATFORM,
            $request->filled('fid') ? $request->string('fid')->toString() : null,
            $request->string('permission_status')->toString(),
        );

        // Cookie để máy chủ biết trình duyệt này là máy nào lúc đăng xuất hay đổi tài khoản.
        return response()
            ->json(['installation_id' => $record->installation_id, 'permission_status' => $record->permission_status])
            ->withCookie(cookie(WebPush::COOKIE, $record->installation_id, WebPush::COOKIE_MINUTES));
    }

    public function destroy(Request $request, string $installation): JsonResponse
    {
        PushInstallations::remove($this->user($request), $installation);

        return response()
            ->json(['message' => 'Đã tắt thông báo đẩy trên trình duyệt này.'])
            ->withoutCookie(WebPush::COOKIE);
    }
}
