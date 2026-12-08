<?php

namespace App\Services;

use App\Enums\ReceiptStatus;
use App\Http\Presenters\Present;
use App\Models\Receipt;
use App\Models\Stall;
use App\Models\User;
use App\Support\MarketTime;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Ngữ cảnh app cần sau khi đăng nhập và mỗi lần mở lại: tài khoản, sạp, ca đang mở,
 * máy đang dùng và các con số trên thanh nút dưới cùng.
 */
class AppContext
{
    public function __construct(
        private readonly ShiftService $shifts,
        private readonly MetricsService $metrics,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, Stall $stall, ?PersonalAccessToken $currentToken = null): array
    {
        $shift = $this->shifts->current($stall);
        $stats = $this->metrics->forShift($shift);
        $currentId = $currentToken?->getKey();

        $devices = $user->tokens()
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByDesc('id')
            ->get()
            ->map(fn (PersonalAccessToken $t): array => [
                'id' => $t->getKey(),
                'name' => $t->name,
                'device_type' => $t->getAttribute('device_type') ?? 'phone',
                'platform' => $t->getAttribute('platform'),
                'logged_in_at' => MarketTime::iso($t->created_at),
                'last_used_at' => MarketTime::iso($t->last_used_at),
                'is_current' => $t->getKey() === $currentId,
            ]);

        return [
            'user' => Present::user($user),
            'stall' => Present::stall($stall),
            'shift' => [
                ...Present::shift($shift),
                'revenue' => $stats['revenue'],
                'collected' => $stats['collected'],
            ],
            'device' => $devices->firstWhere('is_current', true),
            'other_devices' => $devices->where('is_current', false)->values()->all(),
            'badges' => $this->badges($user, $stall),
            'server_time' => MarketTime::iso(now()),
        ];
    }

    /**
     * @return array{receipts_todo: int, notifications_unread: int}
     */
    public function badges(User $user, Stall $stall): array
    {
        return [
            'receipts_todo' => self::todoReceipts($stall)->count(),
            'notifications_unread' => $user->unreadNotifications()->count(),
        ];
    }

    /**
     * Phiếu sạp còn việc phải làm: chờ nhận hàng, hoặc đã nhận mà còn dòng chưa có giá báo.
     *
     * @return Builder<Receipt>
     */
    public static function todoReceipts(Stall $stall): Builder
    {
        return Receipt::query()
            ->where('stall_id', $stall->id)
            ->where(function ($q) {
                $q->where('status', ReceiptStatus::Waiting)
                    ->orWhere(function ($q) {
                        $q->whereIn('status', [ReceiptStatus::Short, ReceiptStatus::Received])
                            ->whereHas('lots', fn ($l) => $l->whereNull('bao_price'));
                    });
            });
    }
}
