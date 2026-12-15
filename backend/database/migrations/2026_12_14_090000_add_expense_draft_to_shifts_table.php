<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Khoản chi vựa lưu nháp cho ca đang mở (nút "Lưu nháp" ở màn chốt ca): ghi chi trong ngày, máy nào
     * mở màn chốt ca cũng điền sẵn. Chưa phải khoản chi của ca: lúc chốt mới ghi vào shift_expenses, và
     * chốt xong thì bỏ nháp.
     */
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->json('expense_draft')->nullable()->after('expenses_total');
            $table->timestamp('expense_draft_at')->nullable()->after('expense_draft');
            $table->foreignId('expense_draft_by')->nullable()->after('expense_draft_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('expense_draft_by');
            $table->dropColumn(['expense_draft', 'expense_draft_at']);
        });
    }
};
