<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 4 Team B: the team workspace (meetings, session logs, actions, Q&A, feedback, weekly updates). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mentor_profiles', fn (Blueprint $table) => $table->string('meeting_link', 300)->nullable());
        Schema::table('team_goals', fn (Blueprint $table) => $table->timestamp('at_risk_notified_at')->nullable());

        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mentorship_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('starts_at')->index();
            $table->unsignedSmallInteger('minutes');
            $table->string('join_url', 300);
            $table->string('provider', 20);
            $table->text('agenda')->nullable();
            $table->string('status', 20)->default('scheduled')->index();
            $table->timestamp('reminded_day_at')->nullable();
            $table->timestamp('reminded_hour_at')->nullable();
            $table->timestamps();
        });

        Schema::create('session_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $table->text('notes')->nullable();
            $table->text('summary')->nullable();
            $table->timestamps();
        });

        Schema::create('session_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('meeting_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('team_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('asked_by')->constrained('users')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->text('answer')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('workspace_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('team_goal_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('weekly_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->date('week_of');
            $table->text('wins');
            $table->text('blockers')->nullable();
            $table->text('asks')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->text('mentor_note')->nullable();
            $table->timestamps();

            $table->unique(['team_id', 'week_of']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_updates');
        Schema::dropIfExists('workspace_feedback');
        Schema::dropIfExists('team_questions');
        Schema::dropIfExists('session_actions');
        Schema::dropIfExists('session_logs');
        Schema::dropIfExists('meetings');
        Schema::table('team_goals', fn (Blueprint $table) => $table->dropColumn('at_risk_notified_at'));
        Schema::table('mentor_profiles', fn (Blueprint $table) => $table->dropColumn('meeting_link'));
    }
};
