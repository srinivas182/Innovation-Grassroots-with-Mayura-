<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->string('invite_code', 6)->nullable()->unique()->after('slug');
            $table->text('description')->nullable()->after('invite_code');
            $table->string('sector', 40)->nullable()->after('description');
            $table->string('province', 40)->nullable()->after('sector');
            $table->string('stage', 20)->nullable()->after('province');
            $table->json('languages')->nullable()->after('stage');
        });

        Schema::table('mentor_profiles', function (Blueprint $table) {
            $table->json('stages')->nullable()->after('sectors');
        });

        Schema::create('mentorship_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('venture_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('submitted_by')->constrained('users');
            $table->string('status', 20)->default('open')->index();
            $table->text('pitch');
            $table->string('video_url')->nullable();
            $table->unsignedTinyInteger('match_score')->default(0);
            $table->text('question')->nullable();
            $table->text('answer')->nullable();
            $table->string('decline_reason', 30)->nullable();
            $table->text('decline_note')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('expires_at')->index();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mentorships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('mentorship_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentorships');
        Schema::dropIfExists('mentorship_requests');
        Schema::table('mentor_profiles', fn (Blueprint $table) => $table->dropColumn('stages'));
        Schema::table('teams', function (Blueprint $table) {
            $table->dropUnique(['invite_code']);
            $table->dropColumn(['invite_code', 'description', 'sector', 'province', 'stage', 'languages']);
        });
    }
};
