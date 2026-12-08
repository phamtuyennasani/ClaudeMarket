<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Một loại nhắc chỉ gửi một lần cho mỗi ca hoặc phiếu, kể cả khi chạy đồng thời.
        Schema::create('market_notification_dispatches', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 80);
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            $table->timestamp('sent_at');
            $table->unique(['kind', 'subject_type', 'subject_id'], 'market_dispatch_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_notification_dispatches');
    }
};
