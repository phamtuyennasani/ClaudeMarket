<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Activity;
use App\Services\DatabaseBackup;
use App\Support\MarketTime;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Xóa sạch dữ liệu chạy thử trước khi dùng thật: danh mục, phiếu nhập, ca, đơn, khách, công nợ, tài khoản
 * nhân viên. Giữ tài khoản thương lái, các vựa (cả tài khoản ngân hàng), Cài đặt và khóa webhook SePay.
 *
 * Lệnh in ra những gì sắp xóa, bắt gõ xác nhận, sao lưu cơ sở dữ liệu rồi mới xóa; sao lưu lỗi thì không
 * xóa gì. Ảnh và video được chuyển vào thư mục sao lưu, không xóa hẳn. Số id không quay về 1: app đang giữ
 * id cũ trong bộ nhớ, dùng lại id sẽ lẫn bản ghi mới với bản ghi đã xóa.
 */
class ClearBusinessData extends Command
{
    /** Bảng xóa hết, bảng con đứng trước bảng cha. */
    public const CLEARED = [
        'bank_transfers', 'payment_proofs', 'debt_entries', 'sale_return_lines', 'sale_returns', 'debt_collections', 'sale_lines', 'sales',
        'shift_counts', 'shift_expenses', 'stock_movements', 'stock_adjustments', 'lot_repacks', 'lots',
        'receipt_line_media', 'receipt_expenses', 'supplier_payments', 'receipt_lines', 'receipts',
        'expense_voucher_images', 'expense_vouchers', 'expense_kinds',
        'customers', 'shifts', 'assistant_receipt_memories', 'assistant_business_memories', 'mam_conversations', 'mam_documents', 'mam_schedules', 'mam_usage', 'mam_decisions', 'mam_misses', 'mam_cards', 'mam_aliases', 'mam_examples', 'mam_vectors', 'product_packagings', 'products', 'suppliers',
        'notifications', 'announcements', 'market_notification_dispatches', 'activity_logs', 'idempotency_keys',
    ];

    /** Bảng chỉ xóa phần của tài khoản nhân viên. */
    public const STAFF_ONLY = ['users', 'personal_access_tokens', 'sessions', 'push_installations', 'crm_user_stalls'];

    /** Bảng không đụng tới. */
    public const KEPT = [
        'stalls', 'settings', 'migrations', 'password_reset_tokens',
        'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
    ];

    private const CONFIRM = 'XOA';

    protected $signature = 'market:clear-data {--dry-run : Chỉ in những gì sẽ xóa, không xóa}';

    protected $description = 'Xóa dữ liệu chạy thử (danh mục, phiếu, ca, đơn, khách, công nợ, tài khoản nhân viên), có sao lưu trước';

    public function handle(DatabaseBackup $backup): int
    {
        $owners = User::query()->where('role', UserRole::Admin)->orderBy('id')->get();
        if ($owners->isEmpty()) {
            $this->error('Hệ thống chưa có tài khoản thương lái. Không xóa gì, vì xóa xong sẽ không ai đăng nhập được.');

            return self::FAILURE;
        }

        $this->preview($owners);
        if ($this->option('dry-run')) {
            $this->info('Chỉ xem trước, chưa xóa gì.');

            return self::SUCCESS;
        }

        if ($this->ask('Gõ '.self::CONFIRM.' để sao lưu rồi xóa, gõ chữ khác để thôi') !== self::CONFIRM) {
            $this->warn('Đã thôi, chưa xóa gì.');

            return self::FAILURE;
        }

        $directory = storage_path('backups/truoc-khi-xoa-'.MarketTime::now()->format('Ymd-His'));
        try {
            $file = $backup->run($directory);
        } catch (Throwable $e) {
            $this->error('Sao lưu không được nên chưa xóa gì. '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info('Đã sao lưu cơ sở dữ liệu vào '.$file);

        $media = $this->media();
        DB::transaction(function () use ($owners): void {
            foreach (self::CLEARED as $table) {
                DB::table($table)->delete();
            }
            $staff = User::query()->where('role', '!=', UserRole::Admin)->pluck('id');
            DB::table('personal_access_tokens')->where('tokenable_type', (new User)->getMorphClass())->whereIn('tokenable_id', $staff)->delete();
            foreach (['sessions', 'push_installations', 'crm_user_stalls'] as $table) {
                DB::table($table)->whereIn('user_id', $staff)->delete();
            }
            DB::table('users')->whereIn('id', $staff)->delete();
            Activity::log(null, $owners->first(), 'system.data_cleared', null, ['text' => 'Chạy bằng lệnh trên máy chủ']);
        });
        $this->info('Đã xóa dữ liệu chạy thử.');

        $stuck = $this->moveMedia($media, $directory.'/tep');
        if ($stuck > 0) {
            $this->warn('Còn '.$stuck.' tệp ảnh, video chưa chuyển được vào thư mục sao lưu, vẫn nằm ở chỗ cũ.');
        }
        $this->line('Bản sao lưu nằm ở '.$directory.'. Xóa thư mục này khi chắc chắn không cần nữa.');

        return self::SUCCESS;
    }

    /** @param  Collection<int, User>  $owners */
    private function preview(Collection $owners): void
    {
        $this->line('Cơ sở dữ liệu: '.DB::connection()->getDatabaseName());
        $this->newLine();
        $this->warn('SẼ XÓA');
        $rows = [
            ['Sản phẩm', DB::table('products')->count(), $this->names(DB::table('products')->orderBy('id')->pluck('name'))],
            ['Nhà cung cấp', DB::table('suppliers')->count(), $this->names(DB::table('suppliers')->orderBy('id')->pluck('name'))],
            ['Cách gọi Mầm đã ghi nhớ', DB::table('assistant_receipt_memories')->count(), ''],
            ['Lịch báo cáo Mầm', DB::table('mam_schedules')->count(), ''],
            ['Thống kê lượt dùng Mầm', DB::table('mam_usage')->count(), ''],
            ['Câu Mầm chưa trả lời được', DB::table('mam_misses')->count(), ''],
            ['Thẻ hiểu biết và cách gọi Mầm đã học', DB::table('mam_cards')->count() + DB::table('mam_aliases')->count(), ''],
            ['Câu hỏi mẫu và vector ngữ nghĩa của Mầm', DB::table('mam_examples')->count() + DB::table('mam_vectors')->count(), ''],
            ['Tài liệu nội bộ của Mầm', DB::table('mam_documents')->count(), ''],
            ['Lịch sử trò chuyện với Mầm', DB::table('mam_conversations')->count(), ''],
            ['Trí nhớ nghiệp vụ của Mầm', DB::table('assistant_business_memories')->count(), ''],
            ['Phiếu nhập', DB::table('receipts')->count(), $this->latest('receipts')],
            ['Phiếu chi', DB::table('expense_vouchers')->count(), $this->latest('expense_vouchers')],
            ['Ca bán', DB::table('shifts')->count(), $this->latest('shifts')],
            ['Đơn bán', DB::table('sales')->count(), $this->latest('sales')],
            ['Khách hàng', DB::table('customers')->count(), $this->names(DB::table('customers')->orderBy('id')->pluck('name'))],
            ['Lần thu nợ', DB::table('debt_collections')->count(), $this->latest('debt_collections')],
            ['Giao dịch SePay đã ghi', DB::table('bank_transfers')->count(), $this->latest('bank_transfers')],
            ['Tài khoản nhân viên', DB::table('users')->where('role', '!=', UserRole::Admin->value)->count(),
                $this->names(DB::table('users')->where('role', '!=', UserRole::Admin->value)->orderBy('id')->get(['name', 'phone'])->map(fn (object $u): string => $u->name.' '.$u->phone))],
            ['Ảnh và video', count($this->media()), 'chuyển vào thư mục sao lưu'],
        ];
        // Từng dòng thay vì bảng: cửa sổ dòng lệnh trên trang của nhà cung cấp VPS thường hẹp.
        foreach ($rows as [$label, $count, $detail]) {
            $this->line('  '.$label.': '.$count.($count > 0 && $detail !== '' ? ' ('.$detail.')' : ''));
        }
        $this->line('  Kèm theo: lô hàng, tồn kho, điều chỉnh tồn, khoản chi, tiền trả nhà cung cấp, thông báo, nhật ký hoạt động.');
        $this->newLine();
        $this->info('GIỮ LẠI');
        $this->line('  Thương lái: '.$owners->map(fn (User $u): string => $u->name.' '.$u->phone)->implode(', '));
        $this->line('  Vựa: '.DB::table('stalls')->orderBy('id')->pluck('name')->implode(', ').' (cả tài khoản ngân hàng)');
        $this->line('  Cài đặt và khóa webhook SePay');
        $this->newLine();
    }

    /** @param  Collection<int, mixed>  $names */
    private function names(Collection $names): string
    {
        $rest = $names->count() - 8;

        return $names->take(8)->implode(', ').($rest > 0 ? ' và '.$rest.' mục nữa' : '');
    }

    private function latest(string $table): string
    {
        $at = DB::table($table)->max('created_at');

        return $at === null ? '' : 'mới nhất '.CarbonImmutable::parse((string) $at, (string) config('app.timezone'))->setTimezone(MarketTime::tz())->format('H:i d/m/Y');
    }

    /** @return array<int, array{disk: string, path: string}> */
    private function media(): array
    {
        return DB::table('receipt_line_media')->get(['disk', 'path'])
            ->concat(DB::table('expense_voucher_images')->get(['disk', 'path']))
            ->concat(DB::table('payment_proofs')->get(['disk', 'path']))
            ->concat(DB::table('products')->whereNotNull('image_path')->get(['image_disk as disk', 'image_path as path']))
            ->concat(DB::table('customers')->whereNotNull('image_path')->get(['image_disk as disk', 'image_path as path']))
            ->map(fn (object $m): array => ['disk' => (string) $m->disk, 'path' => (string) $m->path])
            ->all();
    }

    /**
     * @param  array<int, array{disk: string, path: string}>  $media
     * @return int Số tệp không chuyển được.
     */
    private function moveMedia(array $media, string $directory): int
    {
        $stuck = 0;
        foreach ($media as ['disk' => $name, 'path' => $path]) {
            try {
                $disk = Storage::disk($name);
                if (! $disk->exists($path)) {
                    continue;
                }
                $target = $directory.'/'.$name.'/'.$path;
                File::ensureDirectoryExists(dirname($target), 0700);
                // Chép theo luồng vì video tới 200 MB; chép đủ rồi mới xóa tệp gốc.
                $copied = File::put($target, '') !== false && ($in = $disk->readStream($path)) !== null
                    ? file_put_contents($target, $in) : false;
                if ($copied !== $disk->size($path) || ! $disk->delete($path)) {
                    $stuck++;
                }
            } catch (Throwable $e) {
                report($e);
                $stuck++;
            }
        }

        return $stuck;
    }
}
