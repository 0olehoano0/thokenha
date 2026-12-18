<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_welcome_images', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('mime', 32);
            $table->longText('content');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_welcome_images');
    }
};
