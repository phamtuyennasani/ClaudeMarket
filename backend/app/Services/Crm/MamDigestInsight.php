<?php

namespace App\Services\Crm;

use App\Models\MamSchedule;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Nhận định AI viết thêm cho bản tin định kỳ. CRM vẫn tự tính mọi dòng số và cảnh báo như cũ.
 * AI chỉ đọc đúng bản tin đã dựng rồi viết vài câu, không tra thêm, không có công cụ nào khác.
 * Chạy sau khi bản tin đã lưu và giao dịch đã đóng. Hỏng ở bước nào thì bản tin vẫn như cũ.
 */
final class MamDigestInsight
{
    public const TEXT = 600;

    private const SECONDS = 20;

    private const QUESTION = 'Viết nhận định ngắn cho bản tin định kỳ này.';

    public function __construct(private readonly OpenAiToolClient $ai, private readonly ReportAiSettings $settings) {}

    public static function enabled(): bool
    {
        return AssistantReasoning::enabled() && AssistantSchedule::enabled() && (bool) config('market.mam_digest_ai');
    }

    public static function attach(int $scheduleId, int $ownerId): void
    {
        if (! self::enabled()) {
            return;
        }
        try {
            $item = MamSchedule::query()->where('user_id', $ownerId)->find($scheduleId);
            $summary = $item?->latest;
            if (! $item || ! $summary || (! $summary['lines'] && ! $summary['alerts'])) {
                return;
            }
            $text = app(self::class)->write($summary, $item->options, $ownerId);
            if ($text === null) {
                return;
            }
            DB::transaction(static function () use ($item, $summary, $text): void {
                $fresh = MamSchedule::query()->where('user_id', $item->user_id)->lockForUpdate()->find($item->id);
                // Lịch đã bị sửa, xóa hoặc chạy lại trong lúc chờ AI thì bỏ lời nhận định này.
                if (! $fresh || $fresh->version !== $item->version || ($fresh->latest['as_of'] ?? null) !== $summary['as_of']
                    || $fresh->latest['lines'] !== $summary['lines'] || $fresh->latest['alerts'] !== $summary['alerts']) {
                    return;
                }
                $fresh->latest = $fresh->latest + ['insight' => $text];
                // Không đổi updated_at: mốc này quyết định lịch vừa sửa có chạy trong ngày hay không.
                $fresh->timestamps = false;
                $fresh->save();
            });
        } catch (Throwable $error) {
            // Không ghi bản tin, lời nhắc hay phản hồi vào log.
            logger()->notice('mam.digest.insight', ['schedule' => $scheduleId, 'type' => $error::class]);
        }
    }

    /**
     * @param  array<string,mixed>  $summary
     * @param  array<string,mixed>  $options
     */
    public function write(array $summary, array $options, int $ownerId): ?string
    {
        $config = $this->settings->current();
        if ($config['key'] === '' || $config['model'] === '') {
            return null;
        }
        $mind = new AssistantReasoning;
        $mind->source('crm_digest', [
            'title' => $summary['title'], 'as_of' => $summary['as_of'],
            'period' => $options['frequency'] === 'daily' ? 'ngày bán hôm qua' : '7 ngày bán đến hết hôm qua',
            'sections' => array_values(array_intersect_key(AssistantSchedule::SECTIONS, array_flip($options['sections']))),
            'lines' => array_values($summary['lines']), 'alerts' => array_values($summary['alerts']),
        ]);
        $payload = $mind->payload(self::QUESTION, 0);
        // Lượt gọi tự động cũng được tính vào thống kê sử dụng của Mầm.
        $reply = MamUsage::measure(fn (): array => $this->ai->comment($config, $payload, self::SECONDS), $ownerId);
        $text = AssistantReasoning::clean($reply['text'] ?? null);
        // Bản tin gửi đi không có người duyệt, nên lời nhận định có số ngoài bản tin thì bỏ cả đoạn.
        if ($text === null || $mind->derived($text)) {
            return null;
        }
        if (mb_strlen($text) > self::TEXT) {
            // Cắt ở cuối câu gần nhất. Dấu chấm ngăn nghìn không tính là hết câu.
            if (! preg_match('/^.*[.!?](?=\s|$)/su', mb_substr($text, 0, self::TEXT), $match)) {
                return null;
            }
            $text = $match[0];
        }

        return $text;
    }
}
