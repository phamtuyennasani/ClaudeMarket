<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mam_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('enabled');
            $table->unsignedInteger('version');
            $table->mediumText('options');
            $table->string('fingerprint', 64);
            $table->string('last_period', 10)->nullable();
            $table->timestamp('last_run')->nullable();
            $table->mediumText('latest')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'fingerprint']);
        });
        Schema::create('mam_usage', function (Blueprint $table) {
            $table->id();
            $table->date('day')->index();
            $table->string('tool', 60);
            $table->boolean('failed');
            $table->unsignedInteger('elapsed_ms');
            $table->unsignedSmallInteger('calls');
            $table->unsignedSmallInteger('metered');
            $table->unsignedBigInteger('input_tokens');
            $table->unsignedBigInteger('output_tokens');
            $table->decimal('estimate', 16, 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mam_usage');
        Schema::dropIfExists('mam_schedules');
    }
};
