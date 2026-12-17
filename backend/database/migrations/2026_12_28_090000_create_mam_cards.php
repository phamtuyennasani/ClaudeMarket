<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Thẻ hiểu biết về từng mặt hàng, khách, nhà cung cấp. CRM tự tính lại mỗi đêm từ lịch sử, AI không viết vào đây.
        Schema::create('mam_cards', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->unsignedBigInteger('subject_id');
            // Khách thuộc một vựa. Mặt hàng và nhà cung cấp dùng chung, phần riêng từng vựa nằm trong facts.
            $table->unsignedBigInteger('stall_id')->nullable()->index();
            $table->string('title', 160);
            // Các cụm tên đã bỏ dấu, cách nhau bằng dấu |. Cụm bắt đầu bằng ~ chỉ dùng để so từ.
            $table->text('keys');
            // Danh sách {need, stall, text}. Mỗi ý chỉ hiện cho người có đủ quyền và đúng phạm vi vựa.
            $table->json('facts');
            $table->date('as_of');
            $table->timestamps();

            $table->unique(['kind', 'subject_id']);
        });

        // Cách gọi người dùng đã dùng và Mầm đã dò ra đúng đối tượng. Cùng một cách gọi thì lần dò mới nhất thay lần cũ.
        Schema::create('mam_aliases', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->unsignedBigInteger('subject_id');
            $table->string('alias', 120);
            $table->string('alias_key', 120);
            $table->unsignedInteger('hits')->default(1);
            $table->timestamp('last_used_at');
            $table->timestamps();

            $table->unique(['kind', 'alias_key', 'subject_id']);
            $table->index(['kind', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mam_aliases');
        Schema::dropIfExists('mam_cards');
    }
};
