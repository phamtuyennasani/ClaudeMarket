<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bỏ phần mã hai lớp và passkey của bộ khởi tạo: CRM chỉ đăng nhập bằng số điện thoại và mật khẩu,
     * hai tính năng này chưa từng bật nên bảng và các cột đều trống.
     *
     * Hai migration gốc (create_passkeys_table, add_two_factor_columns_to_users_table) đã bị xóa khỏi mã.
     * Cơ sở dữ liệu dựng mới không có bảng và cột này nên mọi bước đều kiểm trước khi bỏ.
     */
    public function up(): void
    {
        Schema::dropIfExists('passkeys');

        $columns = array_values(array_filter(
            ['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'],
            fn (string $column): bool => Schema::hasColumn('users', $column),
        ));

        if ($columns !== []) {
            Schema::table('users', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }

    public function down(): void
    {
        // Không dựng lại: mã không còn dùng tới bảng và các cột này.
    }
};
