<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Các khoản sạp chi trong ca (bốc xếp, cước xe, lương, khoản khác), sạp ghi lúc chốt ca.
     * Tổng chi chụp vào ca: tiền sạp nộp về đầu mối là tiền đã thu trừ tổng chi.
     */
    public function up(): void
    {
        Schema::create('shift_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('name', 100);
            $table->unsignedBigInteger('amount');
            $table->string('note', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['shift_id', 'sort_order']);
        });

        Schema::table('shifts', function (Blueprint $table) {
            $table->bigInteger('expenses_total')->default(0)->after('collected');
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn('expenses_total');
        });

        Schema::dropIfExists('shift_expenses');
    }
};
