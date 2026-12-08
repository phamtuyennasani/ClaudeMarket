<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('stall_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->constrained();
            $table->unsignedInteger('seq');
            // Để trống là khách lẻ.
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('seller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('total_amount');
            // Tiền mặt tính cho đơn này, không gồm phần dư trả nợ cũ hay trả lại.
            $table->bigInteger('paid_amount');
            $table->bigInteger('debt_amount')->default(0);
            $table->bigInteger('cash_given')->default(0);
            $table->bigInteger('change_amount')->default(0);
            $table->string('payment_status', 20);
            $table->bigInteger('returned_amount')->default(0);
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();

            $table->index(['stall_id', 'shift_id', 'id']);
            $table->index(['customer_id', 'id']);
        });

        Schema::create('sale_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lot_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('packaging_id')->nullable()->constrained('product_packagings')->nullOnDelete();
            $table->string('packaging_label', 60);
            $table->string('unit_name', 20);
            $table->decimal('unit_base_qty', 12, 3);
            $table->decimal('quantity', 14, 3);
            $table->decimal('base_qty', 14, 3);
            $table->bigInteger('unit_price');
            $table->bigInteger('amount');
            $table->decimal('returned_quantity', 14, 3)->default(0);
            $table->decimal('returned_base_qty', 14, 3)->default(0);
            $table->bigInteger('returned_amount')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['lot_id']);
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stall_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->constrained();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('total_amount');
            $table->bigInteger('debt_offset_amount')->default(0);
            $table->bigInteger('cash_refund_amount')->default(0);
            $table->bigInteger('debt_before')->nullable();
            $table->bigInteger('debt_after')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['stall_id', 'shift_id']);
        });

        Schema::create('sale_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_line_id')->constrained();
            $table->foreignId('lot_id')->constrained();
            $table->decimal('quantity', 14, 3);
            $table->decimal('base_qty', 14, 3);
            $table->bigInteger('amount');
            $table->timestamps();
        });

        Schema::create('debt_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stall_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->constrained();
            // Có giá trị khi lần thu sinh ra từ tiền dư lúc thanh toán đơn.
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('amount');
            $table->foreignId('collected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reversal_shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['stall_id', 'shift_id']);
            $table->index(['customer_id', 'id']);
        });

        Schema::create('debt_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stall_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);
            // Số dương làm tăng nợ, số âm làm giảm nợ.
            $table->bigInteger('amount');
            $table->bigInteger('balance_after');
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('collection_id')->nullable()->constrained('debt_collections')->nullOnDelete();
            $table->foreignId('sale_return_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['customer_id', 'occurred_at', 'id']);
            $table->index(['stall_id', 'shift_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('debt_entries');
        Schema::dropIfExists('debt_collections');
        Schema::dropIfExists('sale_return_lines');
        Schema::dropIfExists('sale_returns');
        Schema::dropIfExists('sale_lines');
        Schema::dropIfExists('sales');
    }
};
