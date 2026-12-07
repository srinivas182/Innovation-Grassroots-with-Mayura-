<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 5 Team B: the mentor's approval of a pitch, and outcomes mentors report themselves. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pitches', function (Blueprint $table) {
            $table->foreignId('mentor_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('mentor_approved_at')->nullable();
            $table->text('mentor_note')->nullable();
            $table->timestamp('approval_requested_at')->nullable();
        });

        Schema::create('mentor_outcomes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('link', 300)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentor_outcomes');
        Schema::table('pitches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('mentor_approved_by');
            $table->dropColumn(['mentor_approved_at', 'mentor_note', 'approval_requested_at']);
        });
    }
};
