<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ghi chú vựa nhập lúc chốt ca ("thiếu 200.000đ, khách hẹn mai trả"), hiện ở CRM để thương lái đối chiếu.
     * Ca còn mở thì đây là ghi chú đã lưu nháp cùng khoản chi. Null là không ghi.
     */
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->string('close_note', 500)->nullable()->after('expense_draft_by');
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn('close_note');
        });
    }
};
