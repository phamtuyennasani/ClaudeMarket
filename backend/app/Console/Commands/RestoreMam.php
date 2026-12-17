<?php

namespace App\Console\Commands;

use App\Services\Crm\ReportAiSettings;
use Illuminate\Console\Command;
use Throwable;

final class RestoreMam extends Command
{
    protected $signature = 'mam:restore {file : Đường dẫn bản sao assistant.enc trên máy chủ}';

    protected $description = 'Khôi phục tệp AI đã mã hóa khi chuyển VPS, giữ cấu hình hiện có và kiểm tra kết nối đọc';

    public function handle(ReportAiSettings $settings): int
    {
        if (! config('market.report_assistant') || ! config('market.mam_v2')) {
            $this->error('Bật MARKET_REPORT_ASSISTANT và MARKET_MAM_V2, sau đó dựng lại config:cache.');

            return self::FAILURE;
        }

        try {
            $restored = $settings->restore((string) $this->argument('file'));
        } catch (Throwable) {
            $restored = false;
        }
        if (! $restored) {
            $this->error('Chưa khôi phục. Kiểm tra tệp sao lưu, APP_KEY gốc và quyền storage. Không ghi đè assistant.enc khác đang dùng.');

            return self::FAILURE;
        }
        $this->info('Đã có tệp AI khớp bản sao. Đang kiểm tra CRM trên máy này.');

        return $this->call('mam:check');
    }
}
