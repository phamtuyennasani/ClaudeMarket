<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\PushInstallation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * App đăng ký mã nhận thông báo đẩy của máy (`fid`: Firebase Installation ID). Thông báo vào hộp thư của
 * nhân viên sạp thì được đẩy tới các máy này, xem App\Notifications\Channels\PushChannel.
 */
class PushInstallationController extends ApiController
{
    public function update(Request $request, string $installation): JsonResponse
    {
        $request->merge(['installation_id' => $installation]);

        $data = $request->validate([
            'installation_id' => ['required', 'uuid'],
            'platform' => ['required', 'in:android,ios,ipados'],
            'fid' => ['nullable', 'string', 'max:4096'],
            'permission_status' => ['required', 'in:authorized,provisional,denied,not_determined'],
        ]);

        $user = $this->user($request);

        $record = PushInstallation::query()->updateOrCreate(
            ['installation_id' => $data['installation_id']],
            [
                'user_id' => $user->id,
                'token_id' => $this->deviceToken($request)?->getKey(),
                'platform' => $data['platform'],
                'fid' => $data['fid'] ?? null,
                'permission_status' => $data['permission_status'],
                'last_seen_at' => now(),
            ],
        );

        return response()->json([
            'installation_id' => $record->installation_id,
            'platform' => $record->platform,
            'permission_status' => $record->permission_status,
        ]);
    }

    public function destroy(Request $request, string $installation): JsonResponse
    {
        PushInstallation::query()
            ->where('installation_id', $installation)
            ->where('user_id', $this->user($request)->id)
            ->delete();

        return response()->json(['message' => 'Đã gỡ đăng ký nhận thông báo của máy này.']);
    }
}
