<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lịch sử đầu mối điều chỉnh tồn của một lô. Số lượng theo đơn vị gốc.
        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stall_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lot_id')->constrained()->cascadeOnDelete();
            $table->decimal('before_qty', 14, 3);
            $table->decimal('delta_qty', 14, 3);
            $table->decimal('after_qty', 14, 3);
            $table->string('note', 500);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['stall_id', 'created_at']);
        });

        // Một dòng là một khoản phải trả đã đánh dấu trả: toàn bộ hàng của một nhà cung cấp trên một phiếu.
        // Khoản chưa trả không có dòng ở đây; bỏ đánh dấu thì xóa dòng và ghi nhật ký.
        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            // Số tiền chụp lại tại lúc đánh dấu.
            $table->bigInteger('amount');
            $table->date('paid_on');
            $table->string('note', 500)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['receipt_id', 'supplier_id']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('body', 2000);
            $table->boolean('all_stalls')->default(true);
            $table->json('stall_ids')->nullable();
            $table->unsignedInteger('recipients_count')->default(0);
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->string('value', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('stock_adjustments');
    }
};
