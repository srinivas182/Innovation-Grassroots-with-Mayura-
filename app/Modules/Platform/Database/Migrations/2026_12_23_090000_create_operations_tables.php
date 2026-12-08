<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S7-A: content reports for moderation, and POPIA deadline alerts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_reports', function (Blueprint $table) {
            $table->id();
            $table->string('content_type', 30);
            $table->unsignedBigInteger('content_id');
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 30);
            $table->string('details', 1000)->nullable();
            $table->string('status', 12)->default('open')->index();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();

            $table->index(['content_type', 'content_id']);
        });

        Schema::table('safeguarding_cases', function (Blueprint $table) {
            $table->timestamp('deadline_alerted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('safeguarding_cases', fn (Blueprint $table) => $table->dropColumn('deadline_alerted_at'));
        Schema::dropIfExists('content_reports');
    }
};
