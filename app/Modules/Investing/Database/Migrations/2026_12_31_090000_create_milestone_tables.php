<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S15 Staged release: a venture's milestone plan, its milestones (evidence, review, release or
 * refund), the investors' votes on a missed milestone, and each payment's escrow slices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('milestone_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 300)->nullable();
            $table->timestamps();
            $table->index(['venture_id', 'status']);
        });

        Schema::create('milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('milestone_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->string('title', 160);
            $table->text('evidence_required');
            $table->decimal('percent', 5, 2);
            $table->date('due_on')->nullable();
            $table->string('status', 12)->default('pending');
            $table->boolean('extended')->default(false);
            $table->timestamps();
            $table->unique(['milestone_plan_id', 'position']);
        });

        // TradeSafe: one allocation per milestone in the escrow transaction (milestone id => allocation id).
        Schema::table('escrow_payments', function (Blueprint $table) {
            $table->json('allocation_ids')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('escrow_payments', function (Blueprint $table) {
            $table->dropColumn('allocation_ids');
        });
        Schema::dropIfExists('milestones');
        Schema::dropIfExists('milestone_plans');
    }
};
