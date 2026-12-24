<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ảnh chứng minh thanh toán (24/12/2026): vựa chụp màn hình chuyển khoản, biên nhận... sau khi bán hoặc thu nợ,
 * để thương lái và vựa đối chiếu về sau. Mỗi ảnh thuộc đúng một đơn (`sale_id`) hoặc một lần thu nợ
 * (`debt_collection_id`). `shift_id` là ca đang mở lúc thêm ảnh: ca đó còn mở thì vựa còn xóa được ảnh chọn nhầm.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_proofs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stall_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('debt_collection_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 40);
            $table->string('path', 255);
            $table->unsignedInteger('size')->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_proofs');
    }
};
