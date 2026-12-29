<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Thương lái xác nhận vựa đã trả tiền lấy hàng của phiếu. Chỉ là dấu xác nhận, không kèm số tiền
     * và không nối với sổ nào. Null là chưa xác nhận.
     */
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->timestamp('stall_paid_at')->nullable();
            $table->foreignId('stall_paid_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stall_paid_by');
            $table->dropColumn('stall_paid_at');
        });
    }
};
