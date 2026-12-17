<?php

namespace Tests\Feature\Crm;

use App\Console\Commands\ClearBusinessData;
use App\Models\User;
use App\Services\DatabaseBackup;
use App\Services\ShiftService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Xóa dữ liệu chạy thử trước khi dùng thật: `market:clear-data`. */
class ClearBusinessDataTest extends CrmTestCase
{
    private const QUESTION = 'Gõ XOA để sao lưu rồi xóa, gõ chữ khác để thôi';

    private string $directory = '';

    private string $storage = '';

    protected function setUp(): void
    {
        parent::setUp();

        // Thư mục sao lưu nằm trong chỗ tạm, không ghi vào storage thật của máy phát triển.
        $this->storage = sys_get_temp_dir().'/xoa-du-lieu-'.uniqid();
        $this->app->useStoragePath($this->storage);
    }

    protected function tearDown(): void
    {
        // Chỉ xóa đúng thư mục tạm do bài này tạo. Khi setUp hỏng giữa chừng, storage_path() vẫn là
        // storage thật của máy: ngày 17/12/2026 cách viết cũ đã xóa sạch backend/storage vì thế.
        if ($this->storage !== '') {
            File::deleteDirectory($this->storage);
        }

        parent::tearDown();
    }

    public function test_every_table_is_either_cleared_or_kept_on_purpose(): void
    {
        $known = [...ClearBusinessData::CLEARED, ...ClearBusinessData::STAFF_ONLY, ...ClearBusinessData::KEPT];
        $tables = array_diff(Schema::getTableListing(schemaQualified: false), ['sqlite_sequence']);

        $this->assertSame([], array_values(array_diff($tables, $known)), 'Bảng mới: thêm vào CLEARED hoặc KEPT của ClearBusinessData.');
        $this->assertSame([], array_values(array_diff($known, $tables)));
    }

    public function test_it_clears_trial_data_and_keeps_the_owner_stalls_and_settings(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('products/ca-tim.jpg', 'anh');
        $this->products['Cà tím']->forceFill(['image_disk' => 'local', 'image_path' => 'products/ca-tim.jpg'])->save();
        $this->stall->update(['bank_bin' => '970436', 'bank_account_no' => '123456']);
        DB::table('settings')->insert(['key' => 'thu', 'value' => '1']);
        $this->receivedReceipt($this->stall, [['Cà tím', 'Thùng 20 kg', 5, 'Đà Lạt']]);
        $this->makeWholesale('accountant', [$this->stall]);
        $this->staff->createToken('may-sap');
        $this->admin->createToken('may-chu');
        $this->backupSucceeds();

        $this->artisan('market:clear-data')->expectsQuestion(self::QUESTION, 'XOA')
            ->expectsOutputToContain('Đã xóa dữ liệu chạy thử')->assertSuccessful();

        foreach (ClearBusinessData::CLEARED as $table) {
            $this->assertSame($table === 'activity_logs' ? 1 : 0, DB::table($table)->count(), $table);
        }
        $this->assertSame([$this->admin->id], User::query()->pluck('id')->all());
        $this->assertSame([$this->admin->id], DB::table('personal_access_tokens')->pluck('tokenable_id')->all());
        $this->assertSame(0, DB::table('crm_user_stalls')->count());
        $this->assertSame(2, DB::table('stalls')->count());
        $this->assertSame('123456', $this->stall->refresh()->bank_account_no);
        $this->assertDatabaseHas('settings', ['key' => 'thu']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'system.data_cleared', 'user_id' => $this->admin->id]);

        Storage::disk('local')->assertMissing('products/ca-tim.jpg');
        $this->assertSame('anh', File::get($this->directory.'/tep/local/products/ca-tim.jpg'));

        // Xóa xong vựa vẫn mở ca mới được.
        $this->assertSame($this->stall->id, app(ShiftService::class)->current($this->stall)->stall_id);
    }

    public function test_nothing_is_deleted_without_the_typed_word_or_a_good_backup(): void
    {
        $products = DB::table('products')->count();
        $this->mock(DatabaseBackup::class)->shouldReceive('run')->once()->andThrow(new RuntimeException('hết chỗ trống'));

        $this->artisan('market:clear-data', ['--dry-run' => true])->expectsOutputToContain('chưa xóa gì')->assertSuccessful();
        $this->artisan('market:clear-data')->expectsQuestion(self::QUESTION, 'co')->assertFailed();
        $this->artisan('market:clear-data')->expectsQuestion(self::QUESTION, 'XOA')
            ->expectsOutputToContain('Sao lưu không được nên chưa xóa gì')->assertFailed();

        $this->assertSame($products, DB::table('products')->count());
        $this->assertDatabaseHas('users', ['id' => $this->staff->id]);
    }

    public function test_it_refuses_when_there_is_no_owner_left_to_sign_in(): void
    {
        $this->admin->delete();

        $this->artisan('market:clear-data')->expectsOutputToContain('chưa có tài khoản thương lái')->assertFailed();
        $this->assertGreaterThan(0, DB::table('products')->count());
    }

    private function backupSucceeds(): void
    {
        $this->mock(DatabaseBackup::class)->shouldReceive('run')->once()->andReturnUsing(function (string $directory): string {
            $this->directory = $directory;

            return $directory.'/co-so-du-lieu.sql';
        });
    }
}
