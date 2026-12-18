<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Loại chi của phiếu chi (18/12/2026): danh sách thương lái tự thêm bằng nút Thêm loại chi trên trang Phiếu chi, để
 * loại vừa thêm còn đó dù chưa có phiếu nào dùng. Phiếu chi vẫn lưu chữ của loại chi ở `expense_vouchers.kind`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_kinds', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_kinds');
    }
};
