<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S6-D: the service-provider marketplace, and events and demo days. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('business_name', 120);
            $table->string('slug', 140)->unique();
            $table->text('summary');
            $table->json('services');
            $table->json('specialisms');
            $table->json('provinces')->nullable();
            $table->boolean('remote')->default(true);
            $table->string('price_guide', 160);
            $table->string('perk', 255)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('professional_body', 80)->nullable();
            $table->string('membership_number', 60)->nullable();
            $table->foreignId('proof_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('quote_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('venture_id')->nullable()->constrained()->nullOnDelete();
            $table->text('need');
            $table->string('status', 12)->default('requested');
            $table->unsignedBigInteger('amount')->nullable();
            $table->text('quote_note')->nullable();
            $table->date('valid_until')->nullable();
            $table->timestamp('quoted_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('provider_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_request_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('provider_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('body')->nullable();
            $table->timestamps();
        });

        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->string('slug', 180)->unique();
            $table->string('kind', 20);
            $table->text('description');
            $table->timestamp('starts_at')->index();
            $table->timestamp('ends_at');
            $table->string('location', 255)->nullable();
            $table->boolean('online')->default(false);
            $table->string('stream_url', 255)->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->string('recording_url', 255)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('event_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('registered');
            $table->timestamp('attended_at')->nullable();
            $table->timestamp('reminded_day_at')->nullable();
            $table->timestamp('reminded_hour_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'user_id']);
        });

        Schema::create('event_pitches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);

            $table->unique(['event_id', 'venture_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_pitches');
        Schema::dropIfExists('event_registrations');
        Schema::dropIfExists('events');
        Schema::dropIfExists('provider_reviews');
        Schema::dropIfExists('quote_requests');
        Schema::dropIfExists('provider_profiles');
    }
};
