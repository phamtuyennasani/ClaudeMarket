<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Chuyển khoản bằng mã QR:
     * - Vựa có tài khoản nhận tiền (ngân hàng theo mã BIN, số tài khoản, tên chủ tài khoản), thương lái nhập ở CRM.
     * - Mỗi lần thu nợ có mã theo ca như mã đơn, ví dụ TN-A1-111226-001, để làm nội dung chuyển khoản.
     *   Lần thu cũ được đánh mã theo thứ tự ghi trong từng ca.
     */
    public function up(): void
    {
        Schema::table('stalls', function (Blueprint $table) {
            $table->string('bank_bin', 10)->nullable()->after('note');
            $table->string('bank_account_no', 30)->nullable()->after('bank_bin');
            $table->string('bank_account_name', 100)->nullable()->after('bank_account_no');
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->unsignedInteger('collection_seq')->default(0)->after('order_seq');
        });

        Schema::table('debt_collections', function (Blueprint $table) {
            $table->string('code', 40)->nullable()->after('id');
            $table->unsignedInteger('seq')->nullable()->after('code');
            $table->unique('code');
        });

        $shifts = DB::table('shifts')
            ->join('stalls', 'stalls.id', '=', 'shifts.stall_id')
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('debt_collections')->whereColumn('debt_collections.shift_id', 'shifts.id'))
            ->orderBy('shifts.id')
            ->get(['shifts.id', 'shifts.work_date', 'stalls.code as stall_code']);

        foreach ($shifts as $shift) {
            $day = date('dmy', strtotime((string) $shift->work_date));
            $seq = 0;
            foreach (DB::table('debt_collections')->where('shift_id', $shift->id)->orderBy('id')->pluck('id') as $id) {
                $seq++;
                DB::table('debt_collections')->where('id', $id)->update([
                    'seq' => $seq,
                    'code' => sprintf('TN-%s-%s-%03d', $shift->stall_code, $day, $seq),
                ]);
            }
            DB::table('shifts')->where('id', $shift->id)->update(['collection_seq' => $seq]);
        }
    }

    public function down(): void
    {
        Schema::table('debt_collections', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn(['code', 'seq']);
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn('collection_seq');
        });

        Schema::table('stalls', function (Blueprint $table) {
            $table->dropColumn(['bank_bin', 'bank_account_no', 'bank_account_name']);
        });
    }
};
