<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\MarketNotification;
use App\Support\AppRelease;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Báo thương lái khi máy chủ có bản APK app vựa mới (GitHub Actions vừa chép lên): một thông báo trong chuông CRM,
 * kèm thông báo đẩy trên trình duyệt đã bật. Mỗi số bản dựng chỉ báo một lần. Chạy theo lịch, xem routes/console.php.
 */
class AnnounceAppRelease extends Command
{
    protected $signature = 'market:announce-app-release';

    protected $description = 'Báo thương lái khi có bản APK app vựa mới trên máy chủ';

    public function handle(): int
    {
        $release = AppRelease::current();
        $build = $release['build'] ?? null;

        // APK chép tay, không có tệp thông tin: không biết là bản nào nên không báo.
        if ($release === null || $build === null) {
            return self::SUCCESS;
        }

        // Đánh dấu và gửi trong cùng giao dịch: gửi lỗi thì lần chạy sau thử lại.
        DB::transaction(function () use ($release, $build): void {
            $inserted = DB::table('market_notification_dispatches')->insertOrIgnore([
                'kind' => 'app.release',
                'subject_type' => 'app_release',
                'subject_id' => $build,
                'sent_at' => now(),
            ]);

            if ($inserted === 0) {
                return;
            }

            $owners = User::query()->where('role', UserRole::Admin)->where('is_active', true)->get();
            $name = $release['version'] === null ? 'số '.$build : $release['version'].' (số '.$build.')';
            $at = $release['built_at'] === null ? '' : ', dựng lúc '.CarbonImmutable::parse($release['built_at'])->format('H:i d/m/Y');

            Notification::send($owners, new MarketNotification(
                'app.release',
                'Có bản app vựa mới',
                'Bản '.$name.$at.'. Bấm để mở nút tải APK trên CRM.',
                ['build' => $build],
            ));

            $this->info('Đã báo bản app vựa số '.$build.' tới '.$owners->count().' người.');
        });

        return self::SUCCESS;
    }
}
