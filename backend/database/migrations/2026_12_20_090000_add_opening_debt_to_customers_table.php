<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nợ ban đầu của khách sỉ: số khách đã nợ vựa trước khi có CRM, nhập lúc thêm khách (bỏ trống là 0).
     * Số nợ thật vẫn theo sổ nợ: nợ ban đầu là một dòng sổ loại `opening` không thuộc ca nào,
     * cột này giữ lại số đã nhập để hiện ở hộp sửa khách.
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedBigInteger('opening_debt')->default(0)->after('debt_balance');
        });

        // Khách đã có dòng nợ ban đầu trong sổ từ trước: chép số đó sang cột mới.
        DB::table('customers')->update([
            'opening_debt' => DB::raw("(SELECT COALESCE(SUM(amount), 0) FROM debt_entries WHERE debt_entries.customer_id = customers.id AND debt_entries.type = 'opening')"),
        ]);
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('opening_debt');
        });
    }
};
