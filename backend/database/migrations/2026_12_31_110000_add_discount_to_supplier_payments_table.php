<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phần nhà cung cấp bớt lúc trả tiền: phải trả 10.281.600đ, trả 10.000.000đ thì bớt 281.600đ. `amount` là số thực
     * trả, cộng phần bớt là đúng tiền hàng theo giá vốn lúc đánh dấu. Các lần trả cũ không có bớt.
     */
    public function up(): void
    {
        Schema::table('supplier_payments', function (Blueprint $table) {
            $table->bigInteger('discount_amount')->default(0)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_payments', function (Blueprint $table) {
            $table->dropColumn('discount_amount');
        });
    }
};
