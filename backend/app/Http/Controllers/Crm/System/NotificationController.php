<?php

namespace App\Http\Controllers\Crm\System;

use App\Enums\UserRole;
use App\Http\Controllers\Crm\CrmController;
use App\Http\Presenters\CrmPresent;
use App\Http\Presenters\Present;
use App\Jobs\SendPushNotification;
use App\Models\Announcement;
use App\Models\PushInstallation;
use App\Models\Stall;
use App\Models\User;
use App\Services\Activity;
use App\Services\Crm\CrmAccess;
use App\Services\Notifier;
use App\Support\MarketTime;
use App\Support\Push\FcmClient;
use App\Support\Push\WebPush;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * T23 Thông báo. Hộp thư của chính mình thì ai dùng CRM cũng xem được;
 * thẻ Thông báo chung đã gửi cần quyền xem Thông báo, H12 soạn và gửi cần quyền thao tác.
 */
class NotificationController extends CrmController
{
    public function index(Request $request, FcmClient $fcm): Response
    {
        $user = $this->user($request);
        $canViewSent = CrmAccess::canView($user, 'notifications');
        $canSend = CrmAccess::canAct($user, 'notifications');
        $tab = $request->string('tab')->toString() === 'sent' && $canViewSent ? 'sent' : 'inbox';

        $page = $user->notifications()
            ->when($request->boolean('unread'), fn ($b) => $b->whereNull('read_at'))
            ->paginate($this->perPage($request), ['*'], 'page')
            ->withQueryString();

        return Inertia::render('crm/notifications/Index', [
            'tab' => $tab,
            'notifications' => $this->paged($page, fn (DatabaseNotification $n): array => Present::notification($n)),
            'unread_count' => $user->unreadNotifications()->count(),
            'announcements' => $canViewSent && $tab === 'sent' ? $this->sent($user) : null,
            // Số trên thẻ Thông báo chung đã gửi, cần cả khi đang đứng ở thẻ hộp thư.
            'sent_count' => $canViewSent ? $this->visibleAnnouncements($user)->count() : 0,
            'can_view_sent' => $canViewSent,
            'can_send' => $canSend,
            // Số nhân viên sẽ nhận ở từng sạp, hiện trong hộp X14 trước khi gửi.
            'staff_counts' => $canSend ? $this->staffCounts($user) : null,
            // Máy chủ đã cài Firebase chưa, và số máy sẽ hiện thông báo đẩy ở từng sạp.
            'push_enabled' => $canSend && $fcm->configured(),
            'push_devices' => $canSend && $fcm->configured() ? $this->pushDevices($user) : null,
            'filters' => ['unread' => $request->boolean('unread')],
        ]);
    }

    /**
     * Số nhân viên đang hoạt động của từng sạp đang hoạt động trong phạm vi, đúng nhóm người mà Notifier::stall gửi tới.
     *
     * @return array<int, int>
     */
    private function staffCounts(User $user): array
    {
        $stallIds = CrmAccess::scope(Stall::query(), $user, 'id')->where('is_active', true)->pluck('id');

        return User::query()
            ->where('role', UserRole::StallStaff)
            ->where('is_active', true)
            ->whereIn('stall_id', $stallIds)
            ->groupBy('stall_id')
            ->selectRaw('stall_id, COUNT(*) as c')
            ->pluck('c', 'stall_id')
            ->map(fn ($count): int => (int) $count)
            ->all();
    }

    /**
     * Số máy đã cho phép thông báo của nhân viên đang hoạt động ở từng sạp trong phạm vi.
     *
     * @return array<int, int>
     */
    private function pushDevices(User $user): array
    {
        $stallIds = CrmAccess::scope(Stall::query(), $user, 'id')->where('is_active', true)->pluck('id');

        return PushInstallation::query()
            ->join('users', 'users.id', '=', 'push_installations.user_id')
            ->where('users.role', UserRole::StallStaff)
            ->where('users.is_active', true)
            ->whereIn('users.stall_id', $stallIds)
            ->whereNotNull('push_installations.fid')
            ->whereIn('push_installations.permission_status', SendPushNotification::ALLOWED)
            ->groupBy('users.stall_id')
            ->selectRaw('users.stall_id, COUNT(*) as c')
            ->pluck('c', 'stall_id')
            ->map(fn ($count): int => (int) $count)
            ->all();
    }

    /** Bảng thả xuống trên thanh trên: vài thông báo chưa đọc mới nhất. */
    public function recent(Request $request): JsonResponse
    {
        $user = $this->user($request);

        return response()->json([
            'unread_count' => $user->unreadNotifications()->count(),
            'data' => $user->unreadNotifications()->limit(5)->get()
                ->map(fn (DatabaseNotification $n): array => Present::notification($n))->all(),
        ]);
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        /** @var DatabaseNotification $model */
        $model = $this->user($request)->notifications()->whereKey($notification)->firstOrFail();
        $model->markAsRead();

        return back();
    }

    /**
     * Bấm vào thông báo đẩy của trình duyệt: đánh dấu đã đọc rồi mở chứng từ của thông báo, như bấm ở chuông.
     * Thông báo không còn hoặc của người khác (đổi tài khoản trên cùng trình duyệt) thì về trang Thông báo.
     */
    public function open(Request $request, string $notification): RedirectResponse
    {
        /** @var DatabaseNotification|null $model */
        $model = Str::isUuid($notification)
            ? $this->user($request)->notifications()->whereKey($notification)->first()
            : null;

        if ($model === null) {
            return redirect('/notifications');
        }

        $model->markAsRead();

        /** @var array<string, mixed> $payload */
        $payload = $model->data;

        return redirect(WebPush::target(
            (string) ($payload['kind'] ?? ''),
            is_array($payload['data'] ?? null) ? $payload['data'] : [],
        ));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'Đã đánh dấu đã đọc hết.');
    }

    /** H12 Soạn thông báo chung gửi tới nhân viên của mọi sạp trong phạm vi hoặc các sạp được chọn. */
    public function announce(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        /** @var array{title: string, body: string, all_stalls: bool, stall_ids?: array<int, int>|null} $data */
        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:150'],
            'body' => ['required', 'string', 'min:2', 'max:2000'],
            'all_stalls' => ['required', 'boolean'],
            'stall_ids' => ['exclude_if:all_stalls,true', 'required', 'array', 'min:1', 'max:500'],
            'stall_ids.*' => ['integer', 'distinct'],
        ]);

        $all = (bool) $data['all_stalls'];
        $stalls = CrmAccess::scope(Stall::query(), $user, 'id')
            ->where('is_active', true)
            ->when(! $all, fn ($b) => $b->whereIn('id', $data['stall_ids'] ?? []))
            ->orderBy('code')
            ->get();

        // Sạp ngoài phạm vi hoặc đã ngừng bị loại ở truy vấn trên; thiếu sạp nào thì báo lại thay vì lặng lẽ bỏ qua.
        if ($stalls->isEmpty() || (! $all && $stalls->count() !== count($data['stall_ids'] ?? []))) {
            throw ValidationException::withMessages(['stall_ids' => 'Chọn sạp đang hoạt động trong phạm vi của bạn.']);
        }

        $announcement = DB::transaction(function () use ($data, $stalls, $all, $user): Announcement {
            // "Tất cả" của người bị giới hạn sạp là mọi sạp trong phạm vi, nên vẫn ghi rõ từng sạp.
            $everyStall = $all && CrmAccess::stallIds($user) === null;

            $announcement = Announcement::create([
                'title' => trim($data['title']),
                'body' => trim($data['body']),
                'all_stalls' => $everyStall,
                'stall_ids' => $everyStall ? null : $stalls->modelKeys(),
                'sent_by' => $user->id,
            ]);

            $recipients = 0;
            foreach ($stalls as $stall) {
                $recipients += Notifier::stall($stall->id, 'announcement', $announcement->title, $announcement->body, ['announcement_id' => $announcement->id]);
            }
            $announcement->forceFill(['recipients_count' => $recipients])->save();

            Activity::log($stalls->count() === 1 ? $stalls->first()->id : null, $user, 'announcement.sent', $announcement, [
                'stall_ids' => $stalls->modelKeys(), 'recipients' => $recipients,
            ], $announcement->title, null, $everyStall ? 'Tất cả sạp' : $stalls->pluck('name')->implode(', '));

            return $announcement;
        });

        return redirect()->route('crm.notifications.index', ['tab' => 'sent'])
            ->with('success', sprintf('Đã gửi thông báo tới %d nhân viên của %d sạp.', $announcement->recipients_count, $stalls->count()));
    }

    /**
     * Thông báo chung người này được xem: mọi thông báo khi phạm vi là tất cả sạp,
     * còn không thì thông báo do chính họ gửi hoặc chỉ gửi tới các sạp trong phạm vi.
     *
     * @return Collection<int, Announcement>
     */
    private function visibleAnnouncements(User $user): Collection
    {
        $scope = CrmAccess::stallIds($user);

        return Announcement::query()->with('sender')->orderByDesc('id')->limit(200)->get()
            ->filter(fn (Announcement $a): bool => $scope === null
                || $a->sent_by === $user->id
                || (! $a->all_stalls && array_diff($a->stall_ids ?? [], $scope) === []))
            ->values();
    }

    /**
     * Thông báo chung đã gửi kèm số người đã xem. Người bị giới hạn sạp chỉ thấy thông báo do mình gửi
     * hoặc gửi riêng cho các sạp nằm trọn trong phạm vi của mình.
     *
     * @return array<int, array<string, mixed>>
     */
    private function sent(User $user): array
    {
        $items = $this->visibleAnnouncements($user);

        $read = [];
        if ($items->isNotEmpty()) {
            $rows = DatabaseNotification::query()
                ->whereNotNull('read_at')
                ->whereIn('data->data->announcement_id', $items->modelKeys())
                ->get(['id', 'data']);
            foreach ($rows as $row) {
                $id = (int) ($row->data['data']['announcement_id'] ?? 0);
                $read[$id] = ($read[$id] ?? 0) + 1;
            }
        }

        $stalls = Stall::query()->get()->keyBy('id');

        return $items->map(fn (Announcement $a): array => [
            'id' => $a->id,
            'title' => $a->title,
            'body' => $a->body,
            'all_stalls' => $a->all_stalls,
            'stalls' => collect($a->stall_ids ?? [])->map(fn ($id): ?array => CrmPresent::stallRef($stalls->get((int) $id)))->filter()->values()->all(),
            'recipients_count' => $a->recipients_count,
            'read_count' => $read[$a->id] ?? 0,
            'sent_by' => $a->sender?->name,
            'created_at' => MarketTime::iso($a->created_at),
        ])->all();
    }
}
