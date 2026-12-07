<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S5-D: pilot briefs, pilots with milestones and results, and supplier-readiness documents. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pilot_briefs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->string('slug', 180)->unique();
            $table->text('problem');
            $table->text('success');
            $table->unsignedBigInteger('budget')->nullable();
            $table->unsignedSmallInteger('duration_weeks');
            $table->string('sector', 40)->nullable();
            $table->string('province', 40)->nullable();
            $table->timestamp('closes_at');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        // One row per application or invitation; it becomes the pilot once selected.
        Schema::create('pilots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pilot_brief_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('venture_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('challenge_submission_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->string('status', 20)->index();
            $table->text('proposal')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('outcome', 20)->nullable();
            $table->text('summary')->nullable();
            $table->json('measures')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->unique(['pilot_brief_id', 'venture_id']);
        });

        Schema::create('pilot_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pilot_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->date('due_on')->nullable();
            $table->text('evidence')->nullable();
            $table->foreignId('evidence_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('signed_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_off_at')->nullable();
            $table->string('sign_off_note', 500)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('supplier_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('reference', 60)->nullable();
            $table->unsignedTinyInteger('bbbee_level')->nullable();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable()->index();
            $table->timestamp('reminded_30_at')->nullable();
            $table->timestamp('reminded_7_at')->nullable();
            $table->timestamps();

            $table->unique(['venture_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_documents');
        Schema::dropIfExists('pilot_milestones');
        Schema::dropIfExists('pilots');
        Schema::dropIfExists('pilot_briefs');
    }
};
