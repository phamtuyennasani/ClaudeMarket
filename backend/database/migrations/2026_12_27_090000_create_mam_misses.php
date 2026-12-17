<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Câu hỏi Mầm chưa trả lời được. Không gắn tài khoản, câu hỏi được mã hóa bằng APP_KEY.
        Schema::create('mam_misses', function (Blueprint $table) {
            $table->id();
            $table->date('day')->index();
            $table->string('reason', 24);
            $table->text('question');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mam_misses');
    }
};
