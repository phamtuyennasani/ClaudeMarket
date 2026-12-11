<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Cache lưu trong cơ sở dữ liệu không tự xóa dòng hết hạn: Laravel chỉ xóa khi đúng khóa đó được
 * đọc lại. Bộ đếm giới hạn tần suất tạo khóa theo từng địa chỉ mạng và từng số điện thoại thử
 * đăng nhập, nên ai gọi dồn dập với địa chỉ hay số luôn đổi thì bảng cache phình mãi.
 */
class PruneExpiredCache extends Command
{
    protected $signature = 'market:prune-cache';

    protected $description = 'Xóa các dòng cache đã hết hạn khi cache lưu trong cơ sở dữ liệu';

    public function handle(): int
    {
        $store = (string) config('cache.default');

        if (config("cache.stores.$store.driver") !== 'database') {
            $this->info('Cache không lưu trong cơ sở dữ liệu, không có gì để dọn.');

            return self::SUCCESS;
        }

        // Các mục để trống trong config/cache.php thì dùng kết nối và tên bảng mặc định của Laravel.
        $connection = config("cache.stores.$store.connection");
        $lockConnection = config("cache.stores.$store.lock_connection") ?: $connection;
        $table = (string) (config("cache.stores.$store.table") ?: 'cache');
        $lockTable = (string) (config("cache.stores.$store.lock_table") ?: 'cache_locks');
        $now = now()->getTimestamp();

        $rows = DB::connection($connection)->table($table)->where('expiration', '<=', $now)->delete();
        $locks = DB::connection($lockConnection)->table($lockTable)->where('expiration', '<=', $now)->delete();

        $this->info(sprintf('Đã xóa %d dòng cache và %d khóa hết hạn.', $rows, $locks));

        return self::SUCCESS;
    }
}
