<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 4 Team D: corporate and municipal challenges, submissions, judging and winners. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->string('slug')->unique();
            $table->string('summary', 300);
            $table->text('brief');
            $table->string('sector', 40)->nullable();
            $table->string('prize_description', 300);
            $table->unsignedBigInteger('prize_value')->nullable();
            $table->json('criteria');
            $table->json('pathways');
            $table->boolean('nda_required')->default(false);
            $table->text('nda_text')->nullable();
            $table->timestamp('opens_at');
            $table->timestamp('closes_at')->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('winners_announced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('challenge_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 160);
            $table->string('summary', 500);
            $table->text('details');
            $table->string('link', 300)->nullable();
            $table->char('fingerprint', 64);
            $table->timestamp('submitted_at');
            $table->string('status', 20)->default('submitted')->index();
            $table->string('pathway', 20)->nullable();
            $table->text('pathway_note')->nullable();
            $table->timestamps();

            $table->unique(['challenge_id', 'user_id']);
        });

        Schema::create('challenge_judges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['challenge_id', 'user_id']);
        });

        Schema::create('challenge_nda_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('accepted_at');
            $table->string('ip_address', 45)->nullable();

            $table->unique(['challenge_id', 'user_id']);
        });

        Schema::create('challenge_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('judge_id')->constrained('users')->cascadeOnDelete();
            $table->json('scores');
            $table->decimal('total', 4, 2);
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->unique(['challenge_submission_id', 'judge_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('challenge_scores');
        Schema::dropIfExists('challenge_nda_acceptances');
        Schema::dropIfExists('challenge_judges');
        Schema::dropIfExists('challenge_submissions');
        Schema::dropIfExists('challenges');
    }
};
