<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S15.2 Evidence, approval and staged release: each milestone's review (evidence, mentor
 * recommendation, staff decision, one appeal), the plan a payment was made under, and one row per
 * part of a payment released to the venture (or, from S15.3, refunded).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('milestones', function (Blueprint $table) {
            $table->text('evidence_text')->nullable();
            $table->foreignId('evidence_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->json('evidence_summary')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('mentor_recommends')->nullable();
            $table->text('mentor_note')->nullable();
            $table->timestamp('recommended_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->text('appeal_reason')->nullable();
            $table->timestamp('appealed_at')->nullable();
            $table->foreignId('appeal_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('overdue_alerted_at')->nullable();
            $table->timestamp('at_risk_alerted_at')->nullable();
        });

        Schema::table('escrow_payments', function (Blueprint $table) {
            $table->foreignId('milestone_plan_id')->nullable()->constrained('milestone_plans')->nullOnDelete();
        });

        Schema::create('escrow_releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('milestone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 12)->default('release'); // release, refund (S15.3)
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('success_fee')->default(0);
            $table->foreignId('success_fee_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->string('status', 12)->default('due'); // due, done
            $table->string('note', 900)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->unique(['escrow_payment_id', 'milestone_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('escrow_releases');
        Schema::table('escrow_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('milestone_plan_id');
        });
        Schema::table('milestones', function (Blueprint $table) {
            foreach (['evidence_document_id', 'submitted_by', 'mentor_id', 'decided_by', 'appeal_decided_by'] as $fk) {
                $table->dropConstrainedForeignId($fk);
            }
            $table->dropColumn(['evidence_text', 'evidence_summary', 'submitted_at', 'mentor_recommends', 'mentor_note', 'recommended_at', 'decided_at',
                'decision_note', 'appeal_reason', 'appealed_at', 'released_at', 'overdue_alerted_at', 'at_risk_alerted_at']);
        });
    }
};
