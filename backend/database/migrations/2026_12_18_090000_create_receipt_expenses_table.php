<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chi phí phát sinh của phiếu nhập (18/12/2026): xe, bốc xếp, bao bì… thương lái ghi trên CRM.
 * Loại chi gõ tự do; Tổng quan thương lái cộng theo ngày phiếu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 100);
            $table->unsignedBigInteger('amount');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['receipt_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_expenses');
    }
};
