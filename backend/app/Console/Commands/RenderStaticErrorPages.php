<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Dựng trang 502 tĩnh cho nginx. Khi PHP-FPM ngừng hay quá tải thì Laravel không chạy được,
 * nginx trả public_html/errors/502.html (error_page 502 504 /errors/502.html;).
 * Sửa resources/views/errors/502.blade.php hay layout.blade.php thì chạy lại lệnh này.
 */
class RenderStaticErrorPages extends Command
{
    /** Tên hiển thị trên trang tĩnh, cố định để bản dựng không đổi theo APP_NAME của từng máy. */
    public const BRAND = 'Nông Sản Số';

    /** Đường dẫn của trang trong public_html. */
    public const PATH = 'errors/502.html';

    protected $signature = 'market:error-pages';

    protected $description = 'Dựng trang lỗi 502 tĩnh vào public_html/errors cho nginx';

    public static function render(): string
    {
        return view('errors.502', ['brand' => self::BRAND, 'isStatic' => true])->render();
    }

    public function handle(): int
    {
        $target = public_path(self::PATH);
        File::ensureDirectoryExists(dirname($target));
        File::put($target, self::render());
        $this->info('Đã ghi '.self::PATH);

        return self::SUCCESS;
    }
}
