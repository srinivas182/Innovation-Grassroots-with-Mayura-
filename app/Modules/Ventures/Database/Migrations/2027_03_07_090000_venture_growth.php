<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S60 Minutes of 30 Dec, point 9: what happens after a venture is registered and approved.
 * - incubation_intakes / incubation_applications: incubators (organisations, including HQ's own) open intakes; ventures apply.
 * - venture_traction: monthly customers, sales and jobs (commercialisation).
 * - venture_referrals: referral support to partners such as banks, lawyers, accountants, IP firms, SETAs and DFIs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incubation_intakes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cohort_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 160);
            $table->text('description');
            $table->json('sectors')->nullable();
            $table->unsignedSmallInteger('seats')->nullable();
            $table->date('closes_on')->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'closes_on']);
        });
        Schema::create('incubation_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incubation_intake_id')->constrained()->cascadeOnDelete();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('motivation');
            $table->string('status', 20)->default('applied');
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['incubation_intake_id', 'venture_id']);
        });
        Schema::create('venture_traction', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->unsignedInteger('customers')->default(0);
            $table->unsignedBigInteger('revenue')->default(0);
            $table->unsignedInteger('jobs')->default(0);
            $table->string('note', 500)->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['venture_id', 'month']);
        });
        Schema::create('venture_referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->text('need');
            $table->string('partner_name', 160)->nullable();
            $table->string('partner_contact', 160)->nullable();
            $table->string('status', 20)->default('requested');
            $table->string('hq_note', 500)->nullable();
            $table->string('outcome', 500)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('referred_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('venture_referrals');
        Schema::dropIfExists('venture_traction');
        Schema::dropIfExists('incubation_applications');
        Schema::dropIfExists('incubation_intakes');
    }
};
