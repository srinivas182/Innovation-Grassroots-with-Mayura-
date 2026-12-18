<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S22.5 Verifiable certificates for process outputs beyond courses: mentor accreditation, pilots, challenges, programmes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('achievements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30)->index();
            $table->string('code', 20)->unique();
            $table->string('title', 200);
            $table->string('subject_name', 160)->nullable();
            $table->string('issuer', 160);
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->timestamp('issued_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'type', 'subject_type', 'subject_id']);
        });
        Schema::table('cohort_participants', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('joined_at');
        });
    }

    public function down(): void
    {
        Schema::table('cohort_participants', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });
        Schema::dropIfExists('achievements');
    }
};
