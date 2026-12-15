<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Giao dịch ngân hàng SePay báo về qua webhook (17/12/2026). Mỗi giao dịch ghi một dòng, kể cả
 * giao dịch không khớp mã nào, để thương lái đối soát trên CRM. Giao dịch tiền vào có mã đơn
 * hoặc mã thu nợ trong nội dung thì gắn vào đơn hoặc lần thu đó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20)->default('sepay');
            // `id` của giao dịch trên SePay: không đổi qua các lần gửi lại, dùng để chống ghi trùng.
            $table->unsignedBigInteger('provider_id');
            $table->string('gateway', 60)->nullable();
            $table->string('account_number', 40)->nullable();
            $table->string('sub_account', 60)->nullable();
            // in: tiền vào, out: tiền ra.
            $table->string('transfer_type', 5);
            $table->unsignedBigInteger('amount');
            $table->text('content')->nullable();
            $table->text('description')->nullable();
            $table->string('reference_code', 100)->nullable();
            $table->dateTime('transacted_at')->nullable();
            $table->foreignId('stall_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('debt_collection_id')->nullable()->constrained('debt_collections')->nullOnDelete();
            // Mã đơn hoặc mã thu nợ tìm thấy trong nội dung.
            $table->string('matched_code', 40)->nullable();
            // matched: gắn được vào đơn hoặc lần thu; unmatched: tiền vào không thấy mã; outgoing: tiền ra.
            $table->string('status', 20);
            $table->json('payload');
            $table->timestamps();

            $table->unique(['provider', 'provider_id']);
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_transfers');
    }
};
