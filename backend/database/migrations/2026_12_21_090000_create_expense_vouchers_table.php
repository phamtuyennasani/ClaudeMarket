<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phiếu chi (18/12/2026): các khoản thương lái đã chi, ghi trên CRM ở mục Công nợ. Không thuộc vựa hay phiếu nhập
 * nào (chi phí của riêng một phiếu nhập vẫn ghi ở `receipt_expenses`). Mã chi tự sinh theo ngày làm phiếu, loại chi
 * chọn từ các loại đã dùng hoặc gõ loại mới, ảnh chứng từ không bắt buộc. Tổng quan thương lái cộng theo ngày tạo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('kind', 100);
            $table->unsignedBigInteger('amount');
            $table->string('note', 500)->nullable();
            // Loại chi và ghi chú bỏ dấu, viết thường, cho ô tìm trên trang Phiếu chi.
            $table->string('search_text', 700)->default('');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            // created_at là ngày tạo của phiếu (thời điểm làm phiếu), không sửa được.
            $table->timestamps();

            $table->index('created_at');
            $table->index('kind');
        });

        Schema::create('expense_voucher_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_voucher_id')->constrained()->cascadeOnDelete();
            $table->string('disk', 40);
            $table->string('path', 255);
            $table->string('original_name', 150)->nullable();
            $table->unsignedInteger('size')->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_voucher_images');
        Schema::dropIfExists('expense_vouchers');
    }
};
