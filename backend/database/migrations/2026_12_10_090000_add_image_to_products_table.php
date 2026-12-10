<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ảnh sản phẩm: Admin tải lên ở CRM, app sạp hiện trên thẻ ở màn Bán hàng.
     * Mỗi sản phẩm một ảnh, đã thu nhỏ lúc tải lên. Chưa có ảnh thì hai cột trống.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('image_disk', 20)->nullable()->after('note');
            $table->string('image_path')->nullable()->after('image_disk');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['image_disk', 'image_path']);
        });
    }
};
