<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bán 2 ca mỗi ngày, bật theo từng vựa:
     * - Ca có loại: full (cả ngày, vựa 1 ca), morning (ca sáng), night (ca tối). Ca cũ đều là full.
     * - Vựa có số ca mỗi ngày và ngày bắt đầu áp dụng; trước ngày đó vựa vẫn chạy theo chế độ kia.
     */
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->string('slot', 10)->default('full')->after('work_date');
        });

        // Thêm khóa mới trước rồi mới bỏ khóa cũ, để khóa ngoại stall_id lúc nào cũng có chỉ mục.
        Schema::table('shifts', function (Blueprint $table) {
            $table->unique(['stall_id', 'work_date', 'slot']);
        });
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropUnique(['stall_id', 'work_date']);
        });

        Schema::table('stalls', function (Blueprint $table) {
            $table->string('shift_mode', 10)->default('one')->after('note');
            $table->date('shift_mode_from')->nullable()->after('shift_mode');
        });
    }

    /** Chỉ lùi được khi chưa có ngày nào hai ca: khóa duy nhất cũ không chứa được hai ca cùng ngày. */
    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->unique(['stall_id', 'work_date']);
        });
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropUnique(['stall_id', 'work_date', 'slot']);
        });
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn('slot');
        });

        Schema::table('stalls', function (Blueprint $table) {
            $table->dropColumn(['shift_mode', 'shift_mode_from']);
        });
    }
};
