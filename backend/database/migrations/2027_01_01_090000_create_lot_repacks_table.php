<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_packagings', function (Blueprint $table) {
            // Quy cách riêng của một lô, vựa tạo khi phân lại hàng. Để trống là quy cách chung của sản phẩm.
            $table->foreignId('lot_id')->nullable()->after('product_id')->constrained()->cascadeOnDelete();
            // Giá bán một quy cách, chỉ dùng cho quy cách riêng của lô.
            $table->bigInteger('sale_price')->nullable()->after('base_qty');
            // Phần còn lại của lô đã phân hết sang quy cách này: tồn và màn bán hàng hiện theo nó.
            $table->boolean('is_lot_default')->default(false)->after('sale_price');
        });

        Schema::create('lot_repacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stall_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Theo đơn vị gốc của sản phẩm.
            $table->decimal('before_qty', 14, 3);
            $table->decimal('spoiled_qty', 14, 3)->default(0);
            $table->decimal('after_qty', 14, 3);
            // Quy cách mới, chụp lại lúc phân. Chỉ ghi hàng hư thì để trống.
            $table->foreignId('packaging_id')->nullable()->constrained('product_packagings')->nullOnDelete();
            $table->string('packaging_label', 60)->nullable();
            $table->string('unit_name', 20)->nullable();
            $table->decimal('unit_base_qty', 12, 3)->nullable();
            $table->bigInteger('sale_price')->nullable();
            $table->boolean('is_whole')->default(false);
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['shift_id', 'lot_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lot_repacks');

        // Quy cách riêng của lô không có chỗ trong bảng cũ: bỏ đi để không lẫn thành quy cách chung của sản phẩm.
        DB::table('product_packagings')->whereNotNull('lot_id')->delete();
        Schema::table('product_packagings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lot_id');
            $table->dropColumn(['sale_price', 'is_lot_default']);
        });
    }
};
