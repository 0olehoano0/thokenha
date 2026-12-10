<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('worker_profiles', function (Blueprint $table) {
            $table->unsignedTinyInteger('experience_years')->nullable();
        });
        Schema::table('worker_identity_details', function (Blueprint $table) {
            $table->text('permanent_address')->nullable()->change();
            $table->text('current_address')->nullable();
        });
    }

    public function down(): void
    {
        DB::table('worker_identity_details')->whereNull('permanent_address')->delete();
        Schema::table('worker_identity_details', function (Blueprint $table) {
            $table->dropColumn('current_address');
            $table->text('permanent_address')->nullable(false)->change();
        });
        Schema::table('worker_profiles', function (Blueprint $table) {
            $table->dropColumn('experience_years');
        });
    }
};
