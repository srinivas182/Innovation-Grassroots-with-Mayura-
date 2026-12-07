<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organisations', function (Blueprint $table) {
            $table->string('tagline', 160)->nullable()->after('name');
            $table->text('about')->nullable()->after('tagline');
            $table->string('logo_path')->nullable()->after('about');
            $table->string('contact_email')->nullable()->after('website');
            $table->string('licence', 20)->default('starter')->after('contact_email');
            $table->string('licence_status', 20)->default('pending_payment')->after('licence');
            $table->foreignId('created_by')->nullable()->after('licence_status')->constrained('users')->nullOnDelete();
        });

        Schema::create('programmes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->boolean('published')->default(false);
            $table->timestamps();

            $table->unique(['organisation_id', 'slug']);
        });

        Schema::create('cohorts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('programme_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('invite_code', 8)->unique();
            $table->timestamps();
        });

        Schema::create('cohort_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cohort_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('status', 20)->default('invited');
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();

            $table->unique(['cohort_id', 'user_id']);
        });

        Schema::create('cohort_teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cohort_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['cohort_id', 'team_id']);
        });

        Schema::create('team_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('metric', 20);
            $table->decimal('target', 14, 2);
            $table->decimal('current', 14, 2)->default(0);
            $table->date('due_on')->nullable();
            $table->timestamps();
        });

        Schema::create('cohort_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cohort_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('metric', 20);
            $table->decimal('target', 14, 2);
            $table->date('due_on')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cohort_goals');
        Schema::dropIfExists('team_goals');
        Schema::dropIfExists('cohort_teams');
        Schema::dropIfExists('cohort_participants');
        Schema::dropIfExists('cohorts');
        Schema::dropIfExists('programmes');
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['tagline', 'about', 'logo_path', 'contact_email', 'licence', 'licence_status']);
        });
    }
};
