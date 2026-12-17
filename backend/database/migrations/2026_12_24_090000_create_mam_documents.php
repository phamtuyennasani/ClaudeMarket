<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mam_documents', function (Blueprint $table) {
            $table->id();
            $table->string('audience', 40)->index();
            $table->unsignedInteger('version');
            $table->mediumText('payload');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mam_documents');
    }
};
