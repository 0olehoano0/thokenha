<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('worker_identity_details', function (Blueprint $table) {
            $table->foreignId('worker_id')->primary()->constrained('worker_profiles', 'user_id')->cascadeOnDelete();
            $table->text('permanent_address');
        });

        Schema::create('worker_identity_images', function (Blueprint $table) {
            $table->foreignId('worker_id')->constrained('worker_profiles', 'user_id')->cascadeOnDelete();
            $table->string('side', 5);
            $table->string('mime_type', 80);
            $table->longText('encrypted_content');
            $table->primary(['worker_id', 'side']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('worker_identity_images');
        Schema::dropIfExists('worker_identity_details');
    }
};
