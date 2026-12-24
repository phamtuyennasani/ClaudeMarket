<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * revision: tăng mỗi lần sửa đơn, để máy đang mở bản cũ không ghi đè lần sửa của máy khác (app của vựa và CRM).
     * cash_refund_amount: tiền mặt đã trả lại khách khi sửa giảm đơn trả bằng chuyển khoản. Tiền chuyển khoản
     * ngân hàng đã nhận không giảm theo, nên phải nhớ riêng để tách đúng tiền mặt và chuyển khoản của ca.
     */
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(0)->after('edited_at');
            $table->bigInteger('cash_refund_amount')->default(0)->after('change_amount');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['revision', 'cash_refund_amount']);
        });
    }
};
