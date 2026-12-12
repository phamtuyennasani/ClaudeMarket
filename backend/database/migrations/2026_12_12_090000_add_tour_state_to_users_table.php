<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hướng dẫn từng bước của CRM (components/crm/shell/TourHost.vue). Lưu trên máy chủ để người mới
     * đăng nhập ở máy nào cũng chỉ thấy mỗi hướng dẫn một lần.
     * - tours_seen: các hướng dẫn đã xem hoặc đã đóng: "main" là phần giới thiệu, còn lại là tên trang (crm/receipts/Index).
     * - tours_auto: tự mở hướng dẫn khi vào một trang lần đầu; tắt thì chỉ mở khi bấm ở menu Trợ giúp.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('tours_seen')->nullable()->after('password_changed_at');
            $table->boolean('tours_auto')->default(true)->after('tours_seen');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['tours_seen', 'tours_auto']);
        });
    }
};
