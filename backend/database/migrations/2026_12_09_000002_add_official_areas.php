<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provinces', function (Blueprint $table) {
            $table->char('code', 2)->primary();
            $table->string('name', 120);
        });

        Schema::table('areas', function (Blueprint $table) {
            $table->char('province_code', 2)->nullable();
            $table->char('ward_code', 5)->nullable()->unique();
            $table->foreign('province_code')->references('code')->on('provinces');
        });
    }

    public function down(): void
    {
        Schema::table('areas', function (Blueprint $table) {
            $table->dropForeign(['province_code']);
            $table->dropUnique(['ward_code']);
            $table->dropColumn(['province_code', 'ward_code']);
        });

        Schema::dropIfExists('provinces');
    }
};
