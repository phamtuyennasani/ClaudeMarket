<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Thương lái thu nợ trực tiếp trên CRM: tiền về thẳng thương lái nên lần thu không thuộc ca nào,
     * không cộng vào tiền vựa phải nộp. Lần thu của vựa vẫn luôn có ca.
     */
    public function up(): void
    {
        Schema::table('debt_collections', function (Blueprint $table) {
            $table->unsignedBigInteger('shift_id')->nullable()->change();
        });
    }

    /** Đã có lần thu không thuộc ca thì cơ sở dữ liệu từ chối, không tự gán ca cho các lần thu đó. */
    public function down(): void
    {
        Schema::table('debt_collections', function (Blueprint $table) {
            $table->unsignedBigInteger('shift_id')->nullable(false)->change();
        });
    }
};
