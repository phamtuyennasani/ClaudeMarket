<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ảnh khách sỉ: vựa chụp hoặc chọn ở hộp Thêm khách, Sửa thông tin khách của app, để nhận mặt khách
     * trong danh sách và lúc chọn khách cho đơn. Mỗi khách một ảnh, đã thu nhỏ lúc tải lên.
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('image_disk', 20)->nullable()->after('note');
            $table->string('image_path')->nullable()->after('image_disk');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['image_disk', 'image_path']);
        });
    }
};
