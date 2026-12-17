<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mam_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('nonce');
            $table->string('tool', 60);
            $table->string('signature', 64);
            $table->string('status', 15);
            $table->timestamp('created_at')->index();
            $table->timestamp('decided_at')->nullable();
            $table->unique(['user_id', 'nonce']);
        });
        Schema::table('mam_usage', function (Blueprint $table) {
            $table->uuid('trace')->nullable()->unique();
            $table->string('steps', 600)->nullable();
            $table->string('rating', 24)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mam_usage', function (Blueprint $t) {
            $t->dropUnique(['trace']);
            $t->dropColumn(['trace', 'steps', 'rating']);
        });
        Schema::dropIfExists('mam_decisions');
    }
};
