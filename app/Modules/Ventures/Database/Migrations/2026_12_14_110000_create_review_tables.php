<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 4 Team C: due-diligence reviews, checklist items and questions to the reviewer. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venture_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pitch_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('round')->default(1);
            $table->string('status', 20)->default('queued')->index();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->char('risk_grade', 1)->nullable();
            $table->text('thesis')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('due_at')->index();
            $table->timestamp('late_alerted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
        });

        Schema::create('review_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_review_id')->constrained()->cascadeOnDelete();
            $table->string('area', 30);
            $table->string('item_key', 40);
            $table->string('label', 200);
            $table->string('status', 20)->default('pending');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['venture_review_id', 'item_key']);
        });

        Schema::create('review_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('from_staff')->default(false);
            $table->text('body');
            $table->timestamps();
        });

        Schema::table('ventures', fn (Blueprint $table) => $table->timestamp('listed_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('ventures', fn (Blueprint $table) => $table->dropColumn('listed_at'));
        Schema::dropIfExists('review_messages');
        Schema::dropIfExists('review_items');
        Schema::dropIfExists('venture_reviews');
    }
};
