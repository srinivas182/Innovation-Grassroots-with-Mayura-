<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S7-B: campus chapter referrals, assisted sign-ups at hubs, and advisor agreements. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('code', 16)->unique();
            $table->timestamps();

            $table->unique(['user_id', 'organisation_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('referred_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('referred_organisation_id')->nullable()->constrained('organisations')->nullOnDelete();
            $table->foreignId('assisted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assisted_organisation_id')->nullable()->constrained('organisations')->nullOnDelete();
            $table->timestamp('password_set_at')->nullable();
        });

        Schema::create('advisor_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->decimal('equity_percent', 5, 2)->default(0);
            $table->unsignedSmallInteger('hours_per_month');
            $table->unsignedSmallInteger('term_months');
            $table->foreignId('legal_document_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('conflict_declaration_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('awaiting_signatures');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advisor_agreements');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referred_by');
            $table->dropConstrainedForeignId('referred_organisation_id');
            $table->dropConstrainedForeignId('assisted_by');
            $table->dropConstrainedForeignId('assisted_organisation_id');
            $table->dropColumn('password_set_at');
        });
        Schema::dropIfExists('referral_codes');
    }
};
