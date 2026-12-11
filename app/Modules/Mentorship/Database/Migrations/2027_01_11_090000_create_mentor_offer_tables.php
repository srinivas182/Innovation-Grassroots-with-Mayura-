<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S19.2 Mentor Offer cards (what a mentor puts in and asks in return, published before teams apply),
 * the mentor's investment ledger per team, the team's consent to show it to investors, and the
 * terms each application accepted (with a guardian's approval for under-18s).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentor_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentor_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->unsignedSmallInteger('hours_per_month');
            $table->unsignedInteger('cash_min')->nullable();
            $table->unsignedInteger('cash_max')->nullable();
            $table->json('services')->nullable();
            $table->string('ask', 20);
            $table->decimal('equity_percent', 5, 2)->nullable();
            $table->decimal('revenue_share_percent', 5, 2)->nullable();
            $table->unsignedBigInteger('revenue_share_cap')->nullable();
            $table->unsignedSmallInteger('vesting_months')->nullable();
            $table->string('notes', 600)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mentor_investments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('category', 20);
            $table->unsignedBigInteger('amount');
            $table->date('spent_on');
            $table->string('description', 300);
            $table->string('receipt_path', 300)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['team_id', 'mentor_id']);
        });

        Schema::table('teams', function (Blueprint $table) {
            $table->timestamp('mentor_investment_shared_at')->nullable();
        });

        Schema::table('mentorship_requests', function (Blueprint $table) {
            $table->json('offer_terms')->nullable();
            $table->boolean('guardian_required')->default(false);
            $table->timestamp('guardian_approved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mentorship_requests', function (Blueprint $table) {
            $table->dropColumn(['offer_terms', 'guardian_required', 'guardian_approved_at']);
        });
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn('mentor_investment_shared_at');
        });
        Schema::dropIfExists('mentor_investments');
        Schema::dropIfExists('mentor_offers');
    }
};
