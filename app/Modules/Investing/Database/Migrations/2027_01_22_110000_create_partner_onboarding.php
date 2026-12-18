<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S22.3 Onboarding licensed partners (escrow, intermediary, nominee, custody, FICA): an application with a staff checklist
 * and a second person's approval, portal users per partner, and partner reports that staff then verify.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_applications', function (Blueprint $table) {
            $table->id();
            $table->string('company_name', 160);
            $table->string('registration_number', 40);
            $table->string('regulator', 80)->nullable();
            $table->string('licence_number', 80)->nullable();
            $table->json('roles');
            $table->string('integration', 10)->default('manual');
            $table->string('fees', 1000)->nullable();
            $table->string('website', 200)->nullable();
            $table->string('contact_name', 120);
            $table->string('contact_email', 160);
            $table->string('contact_mobile', 20)->nullable();
            $table->string('technical_email', 160)->nullable();
            $table->text('message')->nullable();
            $table->string('status', 20)->default('submitted')->index();
            $table->json('checks')->nullable();
            $table->foreignId('contract_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->date('contract_signed_on')->nullable();
            $table->date('contract_expires_on')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_for_approval_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('decision_note', 1000)->nullable();
            $table->foreignId('investment_partner_id')->nullable()->constrained('investment_partners')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('investment_partners', function (Blueprint $table) {
            $table->date('contract_expires_on')->nullable()->after('contract_signed_on');
        });

        Schema::create('investment_partner_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_partner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['investment_partner_id', 'user_id']);
        });

        Schema::create('partner_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_partner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            $table->string('kind', 12);
            $table->string('reference', 120);
            $table->string('note', 500)->nullable();
            $table->string('status', 12)->default('open')->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_reports');
        Schema::dropIfExists('investment_partner_user');
        Schema::table('investment_partners', function (Blueprint $table) {
            $table->dropColumn('contract_expires_on');
        });
        Schema::dropIfExists('partner_applications');
    }
};
