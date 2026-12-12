<?php

namespace App\Http\Controllers\Crm\System;

use App\Http\Controllers\Crm\CrmController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Hướng dẫn từng bước của CRM (components/crm/shell/TourHost.vue, nội dung ở lib/tours.ts).
 * Mỗi người tự ghi hướng dẫn mình đã xem và tự bật, tắt việc tự mở; không cần quyền riêng.
 */
class TourController extends CrmController
{
    /** Số hướng dẫn ghi tối đa cho một người: dư cho mọi trang của CRM, không để danh sách phình. */
    public const MAX_SEEN = 100;

    /** Ghi một hướng dẫn đã xem hoặc đã đóng: "main" là phần giới thiệu, còn lại là tên trang như crm/receipts/Index. */
    public function seen(Request $request): JsonResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9][A-Za-z0-9\/_-]*$/'],
        ]);

        $user = $this->user($request);
        $seen = $user->tours_seen ?? [];

        if (! in_array($data['key'], $seen, true)) {
            $seen = array_slice([...$seen, $data['key']], -self::MAX_SEEN);
            $user->forceFill(['tours_seen' => $seen])->save();
        }

        return response()->json(['seen' => $seen]);
    }

    /** Bật hoặc tắt tự mở hướng dẫn khi vào một trang lần đầu. */
    public function auto(Request $request): JsonResponse
    {
        $data = $request->validate(['auto' => ['required', 'boolean']]);

        $user = $this->user($request);
        $user->forceFill(['tours_auto' => (bool) $data['auto']])->save();

        return response()->json(['auto' => $user->tours_auto]);
    }
}
