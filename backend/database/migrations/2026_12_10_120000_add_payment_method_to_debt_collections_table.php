<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hình thức khách trả nợ (cash, transfer), để chốt ca tách tiền mặt và chuyển khoản.
     * Lần thu cũ đều là tiền mặt vì trước giờ sạp chỉ nhận tiền mặt.
     */
    public function up(): void
    {
        Schema::table('debt_collections', function (Blueprint $table) {
            $table->string('payment_method', 16)->default('cash')->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('debt_collections', function (Blueprint $table) {
            $table->dropColumn('payment_method');
        });
    }
};
