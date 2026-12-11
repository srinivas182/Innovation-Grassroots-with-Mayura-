<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S19.3 Support organisations run their own mentor community: mentors join by invitation or code,
 * keep one home organisation, and teams rate their mentoring so organisations can see how it goes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisation_mentors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20);
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->unique(['organisation_id', 'mentor_id']);
        });

        Schema::table('organisations', function (Blueprint $table) {
            $table->string('mentor_code', 12)->nullable()->unique();
        });

        Schema::table('mentor_profiles', function (Blueprint $table) {
            $table->foreignId('home_organisation_id')->nullable()->constrained('organisations')->nullOnDelete();
        });

        Schema::create('mentor_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentorship_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->string('comment', 500)->nullable();
            $table->timestamps();
            $table->index(['mentorship_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentor_ratings');
        Schema::table('mentor_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('home_organisation_id');
        });
        Schema::table('organisations', function (Blueprint $table) {
            $table->dropUnique(['mentor_code']);
            $table->dropColumn('mentor_code');
        });
        Schema::dropIfExists('organisation_mentors');
    }
};
