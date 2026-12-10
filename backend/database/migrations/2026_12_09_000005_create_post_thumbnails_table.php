<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_thumbnails', function (Blueprint $table) {
            $table->foreignId('post_id')->primary()->constrained()->cascadeOnDelete();
            $table->uuid('version');
            $table->string('mime', 32);
            $table->longText('content');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_thumbnails');
    }
};
