<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Đầu mối xác nhận ca sau khi sạp chốt: nhận tiền sạp nộp, đối chiếu với số của ca rồi xác nhận.
     * Ca đã chốt mà confirmed_at còn trống là ca đang chờ xác nhận.
     */
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->timestamp('confirmed_at')->nullable()->after('shrink_qty');
            $table->foreignId('confirmed_by')->nullable()->after('confirmed_at')->constrained('users')->nullOnDelete();
            // Tiền đầu mối thực nhận. Tiền phải nộp là cột collected chụp lúc chốt ca.
            $table->bigInteger('received_amount')->nullable()->after('confirmed_by');
            $table->string('confirm_note', 500)->nullable()->after('received_amount');

            $table->index(['status', 'confirmed_at']);
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropIndex(['status', 'confirmed_at']);
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropColumn(['confirmed_at', 'received_amount', 'confirm_note']);
        });
    }
};
