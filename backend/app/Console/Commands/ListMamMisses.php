<?php

namespace App\Console\Commands;

use App\Services\Crm\MamMisses;
use Illuminate\Console\Command;

final class ListMamMisses extends Command
{
    protected $signature = 'mam:misses {--days=7 : Số ngày gần nhất, tối đa 30} {--reason= : Chỉ xem một loại}';

    protected $description = 'Xem các câu Mầm chưa trả lời được. In câu hỏi đã giải mã ra màn hình, không ghi vào log.';

    public function handle(): int
    {
        $reason = $this->option('reason');
        if ($reason !== null && ! isset(MamMisses::REASONS[$reason])) {
            $this->error('Loại hợp lệ: '.implode(', ', array_keys(MamMisses::REASONS)).'.');

            return self::INVALID;
        }
        if (! MamMisses::enabled()) {
            $this->warn('Sổ đang tắt (MARKET_MAM_MISSES=false). Chỉ còn các dòng đã ghi trước đó.');
        }
        $rows = MamMisses::recent(max(1, (int) $this->option('days')), $reason);
        if (! $rows) {
            $this->info('Chưa có câu nào trong khoảng này.');

            return self::SUCCESS;
        }
        $counts = array_count_values(array_column($rows, 'reason'));
        arsort($counts);
        foreach ($counts as $key => $count) {
            $this->line($count.' · '.$key.' · '.MamMisses::REASONS[$key]);
        }
        $this->newLine();
        foreach ($rows as $row) {
            $this->line($row['day'].' · '.$row['reason'].' · '.str_replace(["\r", "\n"], ' ', $row['question']));
        }

        return self::SUCCESS;
    }
}
