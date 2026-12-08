<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Stall;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

abstract class ApiController extends Controller
{
    protected function stall(Request $request): Stall
    {
        /** @var Stall $stall */
        $stall = $request->attributes->get('stall');

        return $stall;
    }

    protected function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /** Token của máy đang gọi, null khi yêu cầu không đi kèm token (ví dụ trong test). */
    protected function deviceToken(Request $request): ?PersonalAccessToken
    {
        $bearer = $request->bearerToken();

        return $bearer === null ? null : PersonalAccessToken::findToken($bearer);
    }

    protected function perPage(Request $request, int $default = 30): int
    {
        return min(max((int) $request->integer('per_page', $default), 1), 100);
    }
}
