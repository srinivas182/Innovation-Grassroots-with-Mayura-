<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('funding_programmes', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('provider');
            $table->string('type', 20)->index();
            $table->string('summary', 300);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('amount_min')->nullable();
            $table->unsignedBigInteger('amount_max')->nullable();
            $table->unsignedTinyInteger('min_age')->nullable();
            $table->unsignedTinyInteger('max_age')->nullable();
            $table->json('provinces')->nullable();
            $table->json('sectors')->nullable();
            $table->json('stages')->nullable();
            $table->string('ownership', 20)->nullable();
            $table->date('deadline')->nullable()->index();
            $table->boolean('always_open')->default(false);
            $table->string('url');
            $table->json('checklist')->nullable();
            $table->boolean('published')->default(true);
            $table->date('last_checked_on')->nullable();
            $table->timestamps();
        });

        Schema::create('funding_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('funding_programme_id')->constrained()->cascadeOnDelete();
            $table->foreignId('venture_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('planning');
            $table->json('checklist_done')->nullable();
            $table->text('notes')->nullable();
            $table->date('submitted_on')->nullable();
            $table->timestamp('deadline_alert_sent_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'funding_programme_id']);
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->longText('body');
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 170)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('path');
            $table->string('original_name');
            $table->string('alt')->nullable();
            $table->string('mime_type', 60);
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('media');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('funding_applications');
        Schema::dropIfExists('funding_programmes');
    }
};
