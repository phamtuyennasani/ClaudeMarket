<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Câu hỏi mà chính người dùng đã bấm "Hữu ích", kèm cách Mầm đã tra. Chỉ dùng lại cho đúng người đó.
        // Câu hỏi và tham số được mã hóa bằng APP_KEY. keys là câu hỏi đã bỏ dấu để so từ.
        Schema::create('mam_examples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('key_hash', 40);
            $table->string('keys', 600);
            $table->text('payload');
            $table->unsignedInteger('hits')->default(1);
            $table->timestamps();

            $table->unique(['user_id', 'key_hash']);
        });

        // Vector ngữ nghĩa của thẻ hiểu biết, câu hỏi mẫu và đoạn sổ tay. Chỉ có dữ liệu khi đặt MAM_EMBED_MODEL.
        Schema::create('mam_vectors', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->string('ref', 80);
            $table->string('model', 120);
            $table->char('text_hash', 40);
            // Vector đã chuẩn hóa độ dài, số thực 32 bit, mã hóa base64.
            $table->mediumText('vector');
            $table->timestamps();

            $table->unique(['kind', 'ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mam_vectors');
        Schema::dropIfExists('mam_examples');
    }
};
