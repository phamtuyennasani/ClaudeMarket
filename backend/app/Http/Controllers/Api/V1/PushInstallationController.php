<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\PushInstallations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * App đăng ký mã nhận thông báo đẩy của máy (`fid`: Firebase Installation ID). Thông báo vào hộp thư của
 * nhân viên sạp thì được đẩy tới các máy này, xem App\Notifications\Channels\PushChannel.
 */
class PushInstallationController extends ApiController
{
    /** Số máy nhận thông báo tối đa của một tài khoản. */
    public const MAX_PER_USER = PushInstallations::MAX_PER_USER;

    public function update(Request $request, string $installation): JsonResponse
    {
        $request->merge(['installation_id' => $installation]);

        $request->validate([
            'installation_id' => ['required', 'uuid'],
            'platform' => ['required', 'in:android,ios,ipados'],
            'fid' => ['nullable', 'string', 'max:4096'],
            'permission_status' => ['required', 'in:authorized,provisional,denied,not_determined'],
        ]);

        $record = PushInstallations::register(
            $this->user($request),
            $installation,
            $request->string('platform')->toString(),
            $request->filled('fid') ? $request->string('fid')->toString() : null,
            $request->string('permission_status')->toString(),
            $this->deviceToken($request)?->getKey(),
        );

        return response()->json([
            'installation_id' => $record->installation_id,
            'platform' => $record->platform,
            'permission_status' => $record->permission_status,
        ]);
    }

    public function destroy(Request $request, string $installation): JsonResponse
    {
        PushInstallations::remove($this->user($request), $installation);

        return response()->json(['message' => 'Đã gỡ đăng ký nhận thông báo của máy này.']);
    }
}
