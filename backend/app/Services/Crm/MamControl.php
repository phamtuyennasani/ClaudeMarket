<?php

namespace App\Services\Crm;

use App\Models\User;
use App\Support\MarketTime;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class MamControl
{
    public const RATINGS = ['helpful' => 'Hữu ích', 'wrong_data' => 'Sai số liệu', 'wrong_tool' => 'Hiểu sai yêu cầu', 'incomplete' => 'Thiếu thông tin'];

    public static function authorize(User $actor): void
    {
        abort_unless(AssistantAgentTools::copilot() && $actor->isOwner() && CrmAccess::canView($actor, 'reports_stall'), 403);
    }

    public static function register(User $user, string $tool, string $nonce, string $token): void
    {
        if (! $user->isOwner()) {
            return;
        }
        DB::transaction(static function () use ($user, $tool, $nonce, $token) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $keys = ['nonce' => $nonce, 'user_id' => $user->id];
            $old = DB::table('mam_decisions')->where($keys)->lockForUpdate()->first();
            if ($old && $old->status !== 'pending') {
                AssistantOperations::invalid('Yêu cầu này đã được xử lý. Bạn mở bản soạn mới nhé.');
            }
            DB::table('mam_decisions')->updateOrInsert($keys, ['tool' => $tool, 'signature' => hash('sha256', $token), 'status' => 'pending', 'created_at' => now()]);
        });
    }

    /** Chạy trong chính giao dịch xác nhận. Nếu lưu lỗi, trạng thái duyệt cũng được hoàn tác. */
    public static function accept(User $actor, string $nonce, string $token): void
    {
        $ok = DB::table('mam_decisions')->where(['user_id' => $actor->id, 'nonce' => $nonce, 'status' => 'pending', 'signature' => hash('sha256', $token)])
            ->update(['status' => 'approved', 'decided_at' => now()]);
        if (! $ok) {
            AssistantOperations::invalid('Bản duyệt đã bị thay thế, hủy hoặc đã được xử lý. Vui lòng xem lại.');
        }
    }

    /** @return array{message:string} */
    public static function reject(User $actor, int $id, string $signature): array
    {
        self::authorize($actor);
        $ok = DB::table('mam_decisions')->where(['id' => $id, 'user_id' => $actor->id, 'signature' => $signature, 'status' => 'pending'])->where('created_at', '>', now()->subMinutes(10))
            ->update(['status' => 'cancelled', 'decided_at' => now()]);
        if (! $ok) {
            AssistantOperations::invalid('Bản duyệt đã thay đổi hoặc hết hạn.');
        }

        return ['message' => 'Đã hủy yêu cầu.'];
    }

    public static function ratingTicket(string $id, int $actor): string
    {
        return Crypt::encryptString($id.'|'.$actor.'|'.now()->addHour()->timestamp);
    }

    /** @return array{message:string} */
    public static function rate(User $actor, string $token, string $rating): array
    {
        abort_unless(config('market.mam_usage') && AssistantAgentTools::copilot() && CrmAccess::canView($actor, 'reports_stall'), 403);
        try {
            $parts = explode('|', Crypt::decryptString($token));
        } catch (DecryptException) {
            $parts = [];
        }
        if (count($parts) !== 3 || (int) $parts[1] !== $actor->id || (int) $parts[2] <= now()->timestamp || ! isset(self::RATINGS[$rating])) {
            AssistantOperations::invalid('Phản hồi đã hết hạn hoặc không hợp lệ.');
        }
        if (! DB::table('mam_usage')->where('trace', $parts[0])->whereNull('rating')->update(['rating' => $rating])) {
            AssistantOperations::invalid('Lượt này đã nhận phản hồi.');
        }
        // "Hữu ích" giữ câu hỏi làm mẫu cho chính người này. Đánh giá sai thì bỏ cách gọi Mầm vừa học ở lượt đó.
        MamExamples::rated($parts[0], $actor, $rating);

        return ['message' => 'Cảm ơn bạn đã góp ý cho Mầm.'];
    }

    /** @return array<string,mixed> */
    public static function dashboard(User $actor): array
    {
        self::authorize($actor);
        $labels = ['product_create' => 'Thêm sản phẩm', 'supplier_create' => 'Thêm nhà cung cấp', 'customer_create' => 'Thêm khách', 'announcement_send' => 'Gửi thông báo', 'receipt_create' => 'Lập phiếu', 'mam_schedule' => 'Lịch bản tin', 'mam_document' => 'Tài liệu', 'business_memory' => 'Trí nhớ'];
        $log = [];
        foreach (DB::table('mam_decisions')->where('user_id', $actor->id)->latest('id')->limit(100)->get() as $item) {
            $when = CarbonImmutable::parse($item->created_at);
            $state = $item->status === 'pending' && $when->addMinutes(10)->lte(now()) ? 'expired' : $item->status;
            $log[] = ['id' => $item->id, 'title' => AssistantOperations::TASKS[$item->tool][0] ?? $labels[$item->tool] ?? $item->tool, 'state' => $state,
                'time' => MarketTime::local($when)->format('H:i d/m/Y'), 'nonce' => $item->nonce, 'signature' => $item->signature];
        }
        $recent = config('market.mam_usage') ? DB::table('mam_usage')->latest('id')->limit(100)->get(['day', 'trace', 'tool', 'steps', 'elapsed_ms', 'calls', 'failed', 'rating']) : [];

        return [
            'decisions' => $log, 'ratings' => self::RATINGS, 'usage' => MamUsage::stats(), 'recent' => $recent];
    }
}
