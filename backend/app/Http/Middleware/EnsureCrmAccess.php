<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Crm\CrmAccess;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kiểm quyền theo chức năng: crm.can:receipts (xem), crm.can:receipts,act (thao tác),
 * crm.can:owner (chỉ chủ đầu mối).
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

        if ($request->isMethod('GET') && ! $request->expectsJson()) {
            $def = CrmAccess::FEATURES[$feature] ?? null;

            return Inertia::render('crm/Forbidden', [
                'title' => match (true) {
                    $feature === 'owner' => 'Chỉ chủ đầu mối dùng mục này',
                    default => $def['label'] ?? 'Mục này',
                },
                'needsCost' => (bool) ($def['cost'] ?? false) && ! CrmAccess::seesCost($user),
            ])->toResponse($request)->setStatusCode(403);
        }

        abort(403, 'Tài khoản của bạn chưa được cấp quyền thao tác ở mục này.');
    }
}
