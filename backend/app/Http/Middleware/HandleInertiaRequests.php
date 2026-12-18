<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Crm\AssistantAgentTools;
use App\Services\Crm\AssistantHistory;
use App\Services\Crm\AssistantKnowledge;
use App\Services\Crm\AssistantSchedule;
use App\Services\Crm\AssistantVoice;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\ReportAiSettings;
use App\Services\Crm\TodoService;
use App\Support\AppRelease;
use App\Support\Push\WebPush;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Dữ liệu khung dùng chung cho mọi trang CRM. Trang đăng nhập nhận các mục này là null.
     * Giao diện chỉ dựa vào đây để ẩn hiện; quyền thật vẫn kiểm trên máy chủ ở từng route.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $this->crmUser($request);

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user === null ? null : [
                    'id' => $user->id,
                    'name' => $user->name,
                    'phone' => $user->phone,
                    'role' => $user->role->value,
                    'role_label' => $this->roleLabel($user),
                    'is_owner' => $user->isOwner(),
                ],
                // Mức quyền từng chức năng: 0 không, 1 xem, 2 thao tác.
                'can' => fn (): ?array => $user === null ? null : CrmAccess::levels($user),
                'sees_cost' => $user !== null && CrmAccess::seesCost($user),
                // Các vựa trong phạm vi, dùng cho ô lọc và ô chọn vựa.
                'stalls' => fn (): ?array => $user === null ? null : CrmAccess::stalls($user),
                // Chức năng bật, tắt theo .env: tắt thì thanh bên, ô tìm và phím tắt ẩn mục tương ứng.
                'features' => [
                    'wholesale_staff' => CrmAccess::staffEnabled(),
                    'assistant_name' => AssistantVoice::NAME,
                    'report_assistant' => (bool) config('market.report_assistant'),
                    'mam_v2' => (bool) config('market.report_assistant') && (bool) config('market.mam_v2'),
                    'mam_v21' => AssistantAgentTools::enabled(),
                    'mam_brief' => AssistantAgentTools::enabled() && (config('market.mam_brief') || config('market.mam_reason')),
                    'mam_v4' => AssistantAgentTools::copilot(),
                    'mam_schedules' => AssistantSchedule::enabled(),
                    'mam_knowledge' => AssistantKnowledge::enabled(),
                    'mam_history' => AssistantHistory::enabled(),
                    'mam_v3' => (bool) config('market.report_assistant'),
                    'report_ai_ready' => fn (): bool => $user !== null && config('market.report_assistant')
                        && CrmAccess::canView($user, 'reports_stall') && app(ReportAiSettings::class)->status()['configured'],
                ],
            ],
            'nav' => [
                // Số việc đang chờ hiện bên phải các mục của thanh bên.
                'todo' => fn (): ?array => $user === null ? null : app(TodoService::class)->counts($user),
                'unread_notifications' => fn (): ?int => $user?->unreadNotifications()->count(),
            ],
            // Hướng dẫn từng bước: các hướng dẫn đã xem và có tự mở ở trang mới không (components/crm/shell/TourHost.vue).
            'tour' => fn (): ?array => $user === null ? null : [
                'seen' => $user->tours_seen ?? [],
                'auto' => $user->tours_auto !== false,
            ],
            // Bản APK app vựa mới nhất trên máy chủ, cho nút tải trên thanh trên; null khi chưa có bản nào.
            'app_release' => fn (): ?array => $user === null ? null : AppRelease::current(),
            // Cấu hình Firebase để trình duyệt đăng ký nhận thông báo đẩy; null khi máy chủ chưa cài (lib/push.ts).
            'push' => fn (): ?array => $user === null ? null : WebPush::config(),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** Người đang đăng nhập, nếu còn dùng được CRM. */
    private function crmUser(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User && $user->is_active && $user->usesCrm() ? $user : null;
    }

    private function roleLabel(User $user): string
    {
        if ($user->isOwner()) {
            return 'Thương lái';
        }

        return CrmAccess::TEMPLATES[$user->permission_template ?? '']['label'] ?? 'Nhân viên thương lái';
    }
}
