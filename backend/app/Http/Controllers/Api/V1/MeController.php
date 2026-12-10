<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainException;
use App\Models\PushInstallation;
use App\Rules\PlainPassword;
use App\Services\Activity;
use App\Services\AppContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class MeController extends ApiController
{
    public function __construct(private readonly AppContext $context) {}

    public function show(Request $request): JsonResponse
    {
        $user = $this->user($request);

        return response()->json($this->context->build($user, $this->stall($request), $this->deviceToken($request)));
    }

    public function badges(Request $request): JsonResponse
    {
        return response()->json($this->context->badges($this->user($request), $this->stall($request)));
    }

    /**
     * Đổi mật khẩu. Các máy khác bị đăng xuất; máy này giữ phiên nhưng phải bật lại
     * vân tay hoặc khuôn mặt.
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'max:100', 'confirmed', new PlainPassword, Password::defaults()],
        ]);

        $user = $this->user($request);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw DomainException::invalid('Mật khẩu hiện tại không đúng.', 'CURRENT_PASSWORD_INVALID');
        }

        $user->forceFill(['password' => $data['password']])->save();

        $currentId = $this->deviceToken($request)?->getKey();

        $others = $user->tokens()->when($currentId !== null, fn ($q) => $q->whereKeyNot($currentId));
        PushInstallation::query()->whereIn('token_id', (clone $others)->pluck('id'))->delete();
        $revoked = $others->delete();

        Activity::log($this->stall($request)->id, $user, 'auth.password_changed', null, ['revoked_devices' => $revoked]);

        return response()->json([
            'message' => 'Đã đổi mật khẩu.',
            'revoked_devices' => $revoked,
            'biometric_reset_required' => true,
        ]);
    }

    /** Đăng xuất một máy khác đang đăng nhập bằng tài khoản này. */
    public function destroyDevice(Request $request, int $device): JsonResponse
    {
        $user = $this->user($request);
        $token = $user->tokens()->whereKey($device)->first();

        if ($token === null) {
            throw new DomainException('Không tìm thấy máy này.', 'DEVICE_NOT_FOUND', 404);
        }

        PushInstallation::query()->where('token_id', $token->getKey())->delete();
        $token->delete();

        return response()->json(['message' => 'Đã đăng xuất máy đó.']);
    }
}
