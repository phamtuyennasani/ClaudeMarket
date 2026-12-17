<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_receipt_memories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('alias', 200);
            $table->string('context', 200)->default('');
            // So sánh chính xác tiếng Việt trên cả MySQL và SQLite, kể cả tên chỉ khác dấu.
            $table->char('alias_hash', 64);
            $table->char('scope_hash', 64);
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('packaging_id')->nullable()->constrained('product_packagings')->cascadeOnDelete();
            $table->unsignedBigInteger('pack_milli')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['user_id', 'alias_hash', 'scope_hash'], 'assistant_receipt_memory_scope');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_receipt_memories');
    }
};
