<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Vựa nhận nhiều hơn số trên phiếu: kho chỉ tăng đúng số phiếu, phần dư giữ ở `over_qty` chờ thương lái xử lý.
     * Xử lý bằng cách lập phiếu mới cho phần dư (`over_receipt_id`, phiếu đó trỏ về phiếu gốc bằng `parent_id`)
     * hoặc bỏ qua (có `over_resolved_at` mà không có `over_receipt_id`).
     */
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->constrained('receipts')->nullOnDelete();
        });

        Schema::table('receipt_lines', function (Blueprint $table) {
            $table->decimal('over_qty', 14, 3)->default(0);
            $table->timestamp('over_resolved_at')->nullable();
            $table->foreignId('over_resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('over_receipt_id')->nullable()->constrained('receipts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('receipt_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('over_receipt_id');
            $table->dropConstrainedForeignId('over_resolved_by');
            $table->dropColumn(['over_qty', 'over_resolved_at']);
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
