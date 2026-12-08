<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S9-C1 Investment clubs (pledges, proposals and votes; no money moves) and syndicate set-up for Phase 2. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investment_clubs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->text('description')->nullable();
            $table->string('invite_code', 12)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('investment_club_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_club_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('member');
            $table->timestamp('joined_at');
            $table->timestamp('left_at')->nullable();
            $table->unique(['investment_club_id', 'user_id']);
        });

        Schema::create('investment_club_pledges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_club_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('note', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('investment_club_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_club_id')->constrained()->cascadeOnDelete();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('amount');
            $table->text('rationale');
            $table->string('status', 20)->default('open');
            $table->timestamp('closes_at');
            $table->timestamp('decided_at')->nullable();
            $table->string('outcome_note', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('investment_club_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_club_proposal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('vote', 10);
            $table->timestamps();
            $table->unique(['investment_club_proposal_id', 'user_id']);
        });

        Schema::create('syndicates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('target');
            $table->unsignedBigInteger('minimum_ticket');
            $table->decimal('carry_percent', 5, 2)->default(0);
            $table->text('terms')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('syndicates');
        Schema::dropIfExists('investment_club_votes');
        Schema::dropIfExists('investment_club_proposals');
        Schema::dropIfExists('investment_club_pledges');
        Schema::dropIfExists('investment_club_members');
        Schema::dropIfExists('investment_clubs');
    }
};
