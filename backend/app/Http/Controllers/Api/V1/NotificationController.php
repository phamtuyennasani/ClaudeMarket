<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DomainException;
use App\Http\Presenters\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends ApiController
{
    /**
     * Hộp thư, mới nhất trước. `unread=1` chỉ lấy thông báo chưa xem, `read=1` chỉ lấy thông báo
     * đã xem (hai thẻ của màn Thông báo trên app). Luôn kèm số chưa xem và số đã xem.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);

        $page = $user->notifications()
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->when($request->boolean('read'), fn ($q) => $q->whereNotNull('read_at'))
            ->paginate($this->perPage($request));

        return response()->json([
            'unread_count' => $user->unreadNotifications()->count(),
            'read_count' => $user->readNotifications()->count(),
            'data' => collect($page->items())->map(fn (DatabaseNotification $n): array => Present::notification($n))->all(),
            'meta' => Present::meta($page),
        ]);
    }

    public function show(Request $request, string $notification): JsonResponse
    {
        return response()->json(['data' => Present::notification($this->find($request, $notification))]);
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $item = $this->find($request, $notification);
        $item->markAsRead();

        return response()->json([
            'data' => Present::notification($item),
            'unread_count' => $this->user($request)->unreadNotifications()->count(),
        ]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['unread_count' => 0]);
    }

    private function find(Request $request, string $id): DatabaseNotification
    {
        $item = $this->user($request)->notifications()->whereKey($id)->first();

        if ($item === null) {
            throw new DomainException('Không tìm thấy thông báo này.', 'NOTIFICATION_NOT_FOUND', 404);
        }

        return $item;
    }
}
