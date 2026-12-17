<?php

namespace App\Services\Crm;

use App\Ai\MamUnavailable;
use App\Support\MarketTime;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Sổ các câu Mầm chưa trả lời được, để biết cần dạy thêm gì. Không ghi ai hỏi, không ghi kết quả.
 * Câu hỏi được mã hóa bằng APP_KEY và tự xóa sau 30 ngày. Lượt đọc ảnh và lập phiếu không được ghi.
 */
final class MamMisses
{
    public const DAYS = 30;

    public const REASONS = [
        'bad_plan' => 'AI gọi sai công cụ hoặc tham số',
        'ai_error' => 'Dịch vụ AI lỗi hoặc quá hạn',
        'no_answer' => 'Đã tra được bảng nhưng AI không viết được lời đáp',
        'asked' => 'CRM phải hỏi lại, thường do không tìm thấy tên hoặc vựa',
        'clarify' => 'Mầm hỏi lại vì chưa rõ ý',
        'outside' => 'Mầm coi là ngoài phạm vi CRM',
    ];

    public static function enabled(): bool
    {
        return AssistantAgentTools::enabled() && (bool) config('market.mam_misses');
    }

    /**
     * @param  Closure():array<string,mixed>  $work
     * @return array<string,mixed>
     */
    public static function watch(string $question, Closure $work): array
    {
        try {
            $result = $work();
        } catch (ValidationException $error) {
            $errors = $error->errors();
            $message = $errors['question'][0] ?? '';
            // Hết hạn ngữ cảnh là việc của phiên, không phải câu hỏi khó.
            $expired = str_starts_with($message, 'Cuộc trò chuyện') || str_starts_with($message, 'Lịch sử trò chuyện');
            self::record(isset($errors['tool']) ? 'bad_plan' : ($message !== '' && ! $expired ? 'asked' : null), $question);
            throw $error;
        } catch (MamUnavailable $error) {
            self::record('ai_error', $question);
            throw $error;
        }
        $reason = $result['miss'] ?? null;
        // Dấu nội bộ, không trả về trình duyệt.
        unset($result['miss']);
        self::record(is_string($reason) ? $reason : null, $question);

        return $result;
    }

    private static function record(?string $reason, string $question): void
    {
        if ($reason === null || ! isset(self::REASONS[$reason]) || ! self::enabled()) {
            return;
        }
        try {
            DB::table('mam_misses')->insert([
                'day' => MarketTime::today()->toDateString(), 'reason' => $reason,
                'question' => Crypt::encryptString(mb_substr($question, 0, 600)), 'created_at' => now(),
            ]);
            if (random_int(1, 20) === 1) {
                DB::table('mam_misses')->where('day', '<', MarketTime::today()->subDays(self::DAYS)->toDateString())->delete();
            }
        } catch (Throwable $error) {
            // Sổ này không được làm hỏng câu trả lời.
            logger()->warning('mam.misses.unavailable', ['type' => $error::class]);
        }
    }

    /**
     * @return list<array{day:string,reason:string,question:string}>
     */
    public static function recent(int $days, ?string $reason = null, int $limit = 200): array
    {
        $rows = DB::table('mam_misses')
            ->where('day', '>=', MarketTime::today()->subDays(max(0, min($days, self::DAYS) - 1))->toDateString())
            ->when($reason, static fn ($builder, $value) => $builder->where('reason', $value))
            ->latest('id')->limit($limit)->get();
        $list = [];
        foreach ($rows as $row) {
            try {
                $question = Crypt::decryptString($row->question);
            } catch (DecryptException) {
                $question = '(không giải mã được, APP_KEY đã đổi)';
            }
            $list[] = ['day' => (string) $row->day, 'reason' => (string) $row->reason, 'question' => $question];
        }

        return $list;
    }
}
