<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_adjustments', function (Blueprint $table) {
            // supplier: sửa số thực nhận, tiền nhà cung cấp và lợi nhuận thương lái tính lại. stock: chỉ đổi tồn.
            // Các lần điều chỉnh trước bản này đều là sửa số thực nhận.
            $table->string('mode', 20)->default('supplier')->after('after_qty');
        });

        Schema::table('lots', function (Blueprint $table) {
            // Tổng các lần điều chỉnh chỉ đổi tồn: không nằm trong số thực nhận, tách riêng để không bị coi là hao hụt.
            $table->decimal('stock_only_qty', 14, 3)->default(0)->after('adjusted_qty');
        });
    }

    public function down(): void
    {
        Schema::table('lots', fn (Blueprint $table) => $table->dropColumn('stock_only_qty'));
        Schema::table('stock_adjustments', fn (Blueprint $table) => $table->dropColumn('mode'));
    }
};
