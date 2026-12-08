<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stall_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->string('status', 20)->default('open');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('order_seq')->default(0);
            // Số liệu chụp lại lúc chốt ca, không đổi về sau.
            $table->unsignedInteger('orders_count')->nullable();
            $table->bigInteger('revenue')->nullable();
            $table->bigInteger('collected')->nullable();
            $table->decimal('shrink_qty', 14, 3)->nullable();
            $table->timestamps();

            $table->unique(['stall_id', 'work_date']);
            $table->index(['stall_id', 'status']);
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('stall_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('draft');
            // Ngày nhập hàng dự kiến, theo lịch nghiệp vụ. Mã phiếu đặt theo ngày này.
            $table->date('receipt_date');
            $table->string('note', 500)->nullable();
            // Tăng mỗi lần đầu mối sửa phiếu đang chờ nhận, để app biết phiếu đã đổi từ lúc sạp mở.
            $table->unsignedInteger('revision')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            // Đầu mối nhận hàng thay sạp trên CRM.
            $table->boolean('received_on_behalf')->default(false);
            $table->string('receive_note', 500)->nullable();
            $table->timestamp('short_confirmed_at')->nullable();
            $table->foreignId('short_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('bao_price_due_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->string('status_before_cancel', 20)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['stall_id', 'status']);
            $table->index('receipt_date');
        });

        Schema::create('receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('packaging_id')->nullable()->constrained('product_packagings')->nullOnDelete();
            $table->string('packaging_label', 60);
            $table->string('unit_name', 20);
            $table->decimal('unit_base_qty', 12, 3);
            // Số lượng theo quy cách nhập, ví dụ 30 thùng.
            $table->decimal('expected_qty', 14, 3);
            $table->decimal('received_qty', 14, 3)->nullable();
            // Ba giá của dòng, đều tính cho một quy cách nhập. Giá vốn chỉ đầu mối thấy.
            $table->bigInteger('default_sale_price')->nullable();
            $table->bigInteger('bao_price')->nullable();
            $table->bigInteger('cost_price')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('stall_note', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            // Mỗi cặp sản phẩm và nhà cung cấp chỉ có một dòng trên phiếu.
            $table->unique(['receipt_id', 'product_id', 'supplier_id']);
        });

        Schema::create('receipt_line_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_line_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('disk', 40);
            $table->string('path');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->string('original_name')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('lots', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->nullable()->unique();
            $table->foreignId('stall_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('receipt_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('receipt_line_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('packaging_id')->nullable()->constrained('product_packagings')->nullOnDelete();
            $table->string('packaging_label', 60);
            $table->string('unit_name', 20);
            $table->decimal('unit_base_qty', 12, 3);
            $table->timestamp('received_at');
            // Tồn giữ theo đơn vị gốc của sản phẩm.
            $table->decimal('received_qty', 14, 3);
            // Tổng các lần đầu mối điều chỉnh tồn. Số thực nhận dùng tính lợi nhuận đầu mối là received_qty + adjusted_qty.
            $table->decimal('adjusted_qty', 14, 3)->default(0);
            $table->decimal('remaining_qty', 14, 3);
            // Các giá dưới đây tính cho một quy cách nhập của lô.
            $table->bigInteger('default_sale_price')->nullable();
            $table->bigInteger('bao_price')->nullable();
            $table->timestamp('bao_price_set_at')->nullable();
            $table->foreignId('bao_price_set_by')->nullable()->constrained('users')->nullOnDelete();
            // Giá vốn của đầu mối. Khi đã có giá vốn thì sạp không sửa được giá báo đã nhập.
            $table->bigInteger('cost_price')->nullable();
            $table->timestamp('bao_price_locked_at')->nullable();
            $table->timestamps();

            $table->index(['stall_id', 'product_id', 'received_at']);
            $table->index(['stall_id', 'remaining_qty']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stall_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lot_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->decimal('qty', 14, 3);
            $table->decimal('balance_after', 14, 3);
            $table->string('ref_type', 30)->nullable();
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['lot_id', 'id']);
            $table->index(['ref_type', 'ref_id']);
        });

        Schema::create('shift_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lot_id')->constrained()->cascadeOnDelete();
            $table->decimal('book_qty', 14, 3);
            $table->decimal('counted_qty', 14, 3);
            $table->decimal('shrink_qty', 14, 3);
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->unique(['shift_id', 'lot_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_counts');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('lots');
        Schema::dropIfExists('receipt_line_media');
        Schema::dropIfExists('receipt_lines');
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('shifts');
    }
};
