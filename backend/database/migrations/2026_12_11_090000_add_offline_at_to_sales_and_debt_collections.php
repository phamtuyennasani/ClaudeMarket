<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Giờ app tạo đơn hoặc lần thu lúc mất mạng (giờ của máy). Đơn và lần thu vẫn ghi vào ca
     * đang mở lúc máy chủ nhận được; cột này để đầu mối và sạp biết giao dịch được gửi bù.
     * Null là gửi ngay lúc bán.
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->timestamp('offline_at')->nullable()->after('payment_method');
        });

        Schema::table('debt_collections', function (Blueprint $table) {
            $table->timestamp('offline_at')->nullable()->after('payment_method');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('offline_at');
        });

        Schema::table('debt_collections', function (Blueprint $table) {
            $table->dropColumn('offline_at');
        });
    }
};
