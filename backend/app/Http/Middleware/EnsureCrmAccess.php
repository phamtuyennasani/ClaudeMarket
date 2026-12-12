<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Crm\CrmAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kiểm quyền theo chức năng: crm.can:receipts (xem), crm.can:receipts,act (thao tác),
 * crm.can:owner (chỉ chủ đầu mối).
 *
 * Không đủ quyền thì dừng với 403 kèm lý do. Mở trang (gõ đường dẫn, tải lại) thì hiện trang 403
 * (resources/views/errors/403.blade.php); bấm chuyển trang hay gửi form trong CRM thì bootstrap/app.php
 * xử lý tiếp; lệnh JSON nhận lý do ở `message`.
 */
class EnsureCrmAccess
{
    public function handle(Request $request, Closure $next, string $feature, string $need = 'view'): Response
    {
        /** @var User $user */
        $user = $request->user();

        $allowed = $feature === 'owner'
            ? $user->isOwner()
            : CrmAccess::level($user, $feature) >= ($need === 'act' ? CrmAccess::ACT : CrmAccess::VIEW);

        if ($allowed) {
            return $next($request);
        }

        abort(403, self::reason($user, $feature, $need));
    }

    /** Lý do bị chặn, hiện trên trang 403 và trong câu báo. */
    public static function reason(User $user, string $feature, string $need = 'view'): string
    {
        $def = CrmAccess::FEATURES[$feature] ?? null;
        $ask = ' Nếu cần dùng, báo chủ đầu mối cấp thêm quyền.';

        return match (true) {
            $feature === 'owner' => 'Mục này chỉ chủ đầu mối dùng được.',
            $def === null => 'Tài khoản của bạn chưa được cấp quyền ở mục này.'.$ask,
            ($def['cost'] ?? false) && ! CrmAccess::seesCost($user) => $def['label'].' cần quyền xem giá vốn và lợi nhuận đầu mối.'.$ask,
            $need === 'act' && CrmAccess::canView($user, $feature) => 'Tài khoản của bạn chỉ được xem ở mục '.$def['label'].', chưa được thao tác.'.$ask,
            default => 'Tài khoản của bạn chưa được cấp quyền ở mục '.$def['label'].'.'.$ask,
        };
    }
}
