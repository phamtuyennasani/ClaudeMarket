<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Jobs\SendPushNotification;
use App\Models\PushInstallation;
use App\Models\User;
use App\Support\Push\FcmClient;
use App\Support\Push\PushOutcome;
use App\Support\VietText;
use Illuminate\Console\Command;

/**
 * Thử thông báo đẩy sau khi cài Firebase: gửi một thông báo tới các máy của một nhân viên sạp
 * và in kết quả từng máy. Không ghi vào hộp thư của app.
 */
class PushTest extends Command
{
    protected $signature = 'market:push-test
        {phone : Số điện thoại đăng nhập app của nhân viên sạp}
        {--title=Thử thông báo đẩy : Tiêu đề}
        {--body=Máy này đã nhận được thông báo từ ClaudeMarket. : Nội dung}';

    protected $description = 'Gửi thử thông báo đẩy tới các máy của một nhân viên sạp';

    public function handle(FcmClient $fcm): int
    {
        if (! $fcm->configured()) {
            $this->error('Máy chủ chưa cấu hình Firebase: đặt FCM_CREDENTIALS trong .env trỏ tới tệp khóa service account.');

            return self::FAILURE;
        }

        $user = User::query()
            ->where('role', UserRole::StallStaff)
            ->where('phone', VietText::phone((string) $this->argument('phone')))
            ->first();

        if ($user === null) {
            $this->error('Không có nhân viên sạp nào dùng số '.$this->argument('phone').'.');

            return self::FAILURE;
        }

        $devices = PushInstallation::query()->where('user_id', $user->id)->get();

        if ($devices->isEmpty()) {
            $this->error($user->name.' chưa đăng nhập app trên máy nào có bật thông báo.');

            return self::FAILURE;
        }

        $this->line('Dự án Firebase: '.$fcm->projectId());

        $outcomes = (new SendPushNotification(
            $user->id,
            (string) $this->option('title'),
            (string) $this->option('body'),
            ['kind' => 'test'],
        ))->handle($fcm);

        $rows = $devices->map(fn (PushInstallation $device): array => [
            $device->platform,
            $device->permission_status,
            optional($device->last_seen_at)->format('d/m/Y H:i') ?? '–',
            match ($outcomes[$device->id] ?? null) {
                PushOutcome::Sent => 'Đã gửi',
                PushOutcome::InvalidToken => 'Mã máy hết hiệu lực, đã xóa máy này',
                PushOutcome::Failed => 'Gửi lỗi, xem storage/logs',
                null => $device->fid === null ? 'Máy chưa có mã nhận thông báo' : 'Bỏ qua: máy chưa cho phép thông báo',
            },
        ]);

        $this->table(['Nền tảng', 'Quyền thông báo', 'Lần cuối', 'Kết quả'], $rows->all());

        return in_array(PushOutcome::Sent, $outcomes, true) ? self::SUCCESS : self::FAILURE;
    }
}
