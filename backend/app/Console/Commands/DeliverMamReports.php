<?php

namespace App\Console\Commands;

use App\Models\MamSchedule;
use App\Services\Crm\AssistantSchedule;
use Illuminate\Console\Command;
use Throwable;

final class DeliverMamReports extends Command
{
    protected $signature = 'mam:deliver {--dry-run : Chỉ kiểm tra số lịch đến hạn, không lưu và không gửi}';

    protected $description = 'Chạy lịch báo cáo đã được chủ CRM phê duyệt';

    public function handle(): int
    {
        if (! AssistantSchedule::enabled()) {
            return self::SUCCESS;
        }
        $due = $sent = $errors = 0;
        foreach (MamSchedule::query()->where('enabled', true)->lazyById(50) as $job) {
            try {
                if (! AssistantSchedule::due($job)) {
                    continue;
                }
                $due++;
                if (! $this->option('dry-run') && AssistantSchedule::dispatch($job)) {
                    $sent++;
                }
            } catch (Throwable $e) {
                $errors++;
                logger()->error('mam.delivery.failed', ['schedule' => $job->id, 'type' => $e::class]);
            }
        }
        if (! $this->option('dry-run') && ! $errors) {
            cache()->put(AssistantSchedule::HEARTBEAT, true, now()->addMinutes(5));
        }
        $this->info("Đến hạn $due · Đã gửi $sent · Lỗi $errors");

        return $errors ? self::FAILURE : self::SUCCESS;
    }
}
