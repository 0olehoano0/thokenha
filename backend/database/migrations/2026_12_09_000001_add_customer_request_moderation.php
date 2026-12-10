<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->string('contact_phone', 30)->nullable();
            $table->string('moderation_status', 16)->default('approved');
            $table->softDeletes();
            $table->index(['moderation_status', 'deleted_at'], 'service_requests_moderation_index');
        });
    }

    public function down(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropIndex('service_requests_moderation_index');
            $table->dropColumn(['contact_phone', 'moderation_status', 'deleted_at']);
        });
    }
};
