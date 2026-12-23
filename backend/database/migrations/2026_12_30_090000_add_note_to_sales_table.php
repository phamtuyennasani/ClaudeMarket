<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Ghi chú vựa nhập lúc tạo đơn ("giao trước 6 giờ"), hiện ở app và CRM. Null là không ghi. */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('note', 500)->nullable()->after('offline_at');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};
