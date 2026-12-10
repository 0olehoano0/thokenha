<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 30)->nullable();
            $table->boolean('is_admin')->default(false);
            $table->timestamp('suspended_at')->nullable();
            $table->string('active_role', 16)->default('customer');
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique();
            $table->boolean('active')->default(true);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique();
            $table->string('kind', 16);
            $table->boolean('active')->default(true);
        });

        Schema::create('worker_profiles', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users');
            $table->string('display_name', 120);
            $table->text('bio')->nullable();
            $table->boolean('is_team')->default(false);
            $table->boolean('available')->default(true);
            $table->string('status', 16)->default('pending');
            $table->text('review_note')->nullable();
            $table->timestamps();
        });

        Schema::create('worker_areas', function (Blueprint $table) {
            $table->foreignId('worker_id')->constrained('worker_profiles', 'user_id');
            $table->foreignId('area_id')->constrained();
            $table->primary(['worker_id', 'area_id']);
        });

        Schema::create('worker_categories', function (Blueprint $table) {
            $table->foreignId('worker_id')->constrained('worker_profiles', 'user_id');
            $table->foreignId('category_id')->constrained();
            $table->primary(['worker_id', 'category_id']);
        });

        Schema::create('service_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users');
            $table->foreignId('category_id')->nullable()->constrained();
            $table->foreignId('area_id')->constrained();
            $table->foreignId('worker_id')->nullable()->constrained('users');
            $table->foreignId('coordinator_id')->nullable()->constrained('users');
            $table->unsignedBigInteger('active_appointment_id')->nullable();
            $table->unsignedBigInteger('selected_proposal_id')->nullable();
            $table->unsignedInteger('round')->default(1);
            $table->string('kind', 16)->nullable();
            $table->string('status', 32);
            $table->string('title', 150);
            $table->text('description');
            $table->text('address');
            $table->timestamp('preferred_from')->nullable();
            $table->timestamp('preferred_to')->nullable();
            $table->decimal('square_meters', 8, 2)->nullable();
            $table->unsignedBigInteger('budget')->nullable();
            $table->date('desired_start')->nullable();
            $table->timestamps();
            $table->index(['status', 'area_id', 'category_id']);
        });

        Schema::create('request_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('service_requests');
            $table->string('path');
            $table->string('mime_type', 80);
            $table->timestamps();
        });

        Schema::create('proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('service_requests');
            $table->foreignId('worker_id')->constrained('users');
            $table->unsignedInteger('round');
            $table->string('kind', 16);
            $table->string('status', 16)->default('pending');
            $table->timestamp('scheduled_at')->nullable();
            $table->unsignedBigInteger('estimated_price')->nullable();
            $table->unsignedBigInteger('survey_fee')->nullable();
            $table->json('items')->nullable();
            $table->unsignedInteger('duration_days')->nullable();
            $table->string('warranty', 500)->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['request_id', 'round', 'worker_id', 'kind']);
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('service_requests');
            $table->foreignId('proposal_id')->unique()->constrained();
            $table->foreignId('worker_id')->constrained('users');
            $table->string('kind', 16);
            $table->string('status', 16);
            $table->timestamp('scheduled_at');
            $table->timestamp('customer_confirmed_at')->nullable();
            $table->timestamp('worker_confirmed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('service_requests');
            $table->foreignId('actor_id')->constrained('users');
            $table->string('type', 32);
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->json('details')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('service_requests');
            $table->foreignId('worker_id')->constrained('users');
            $table->foreignId('sender_id')->constrained('users');
            $table->text('body');
            $table->timestamp('created_at');
            $table->index(['request_id', 'worker_id', 'id']);
        });

        Schema::create('cost_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('service_requests');
            $table->foreignId('worker_id')->constrained('users');
            $table->unsignedInteger('round');
            $table->unsignedBigInteger('amount');
            $table->text('reason');
            $table->string('status', 16)->default('pending');
            $table->timestamps();
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->unique()->constrained('service_requests');
            $table->foreignId('customer_id')->constrained('users');
            $table->foreignId('worker_id')->constrained('users');
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->timestamps();
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('service_requests');
            $table->foreignId('reporter_id')->constrained('users');
            $table->foreignId('handled_by')->nullable()->constrained('users');
            $table->string('kind', 16);
            $table->string('status', 16)->default('open');
            $table->text('description');
            $table->text('resolution')->nullable();
            $table->timestamps();
        });

        Schema::create('connection_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('service_requests');
            $table->foreignId('appointment_id')->unique()->constrained();
            $table->foreignId('worker_id')->constrained('users');
            $table->string('kind', 16);
            $table->string('status', 16)->default('eligible');
            $table->unsignedBigInteger('amount')->nullable();
            $table->timestamp('collected_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->text('refund_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->constrained('users');
            $table->string('title', 150);
            $table->string('slug', 150)->unique();
            $table->text('summary')->nullable();
            $table->longText('body');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('push_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('access_token_id')->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->string('token', 150)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'push_devices', 'notifications', 'posts', 'connection_fees', 'support_tickets', 'reviews',
            'cost_changes', 'messages', 'request_events', 'appointments', 'proposals', 'request_photos',
            'service_requests', 'worker_categories', 'worker_areas', 'worker_profiles', 'categories', 'areas',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'is_admin', 'suspended_at', 'active_role']);
        });
    }
};
