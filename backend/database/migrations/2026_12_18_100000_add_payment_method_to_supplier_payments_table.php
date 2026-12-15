<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hình thức trả nhà cung cấp (18/12/2026): tiền mặt hay chuyển khoản, chọn lúc đánh dấu đã trả.
 * Các lần trả đã ghi trước đó coi là tiền mặt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_payments', function (Blueprint $table) {
            $table->string('payment_method', 10)->default('cash')->after('paid_on');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_payments', function (Blueprint $table) {
            $table->dropColumn('payment_method');
        });
    }
};
