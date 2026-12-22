<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S30 A team asks its mentor for money: amount, what for, the supplier's invoice or quote, and who is paid (the supplier
 * or the student). The mentor approves and pays directly (the platform never holds money), uploads proof of payment,
 * the team confirms it arrived, and the payment lands in the mentor investment ledger for HQ to check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentor_money_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('category', 20);
            $table->unsignedInteger('amount');
            $table->string('purpose', 300);
            $table->string('payee', 10);
            $table->string('supplier_name', 160)->nullable();
            $table->text('bank_details')->nullable();
            $table->string('invoice_path')->nullable();
            $table->string('status', 12)->default('requested')->index();
            $table->string('decision_note', 500)->nullable();
            $table->date('paid_on')->nullable();
            $table->string('payment_reference', 80)->nullable();
            $table->string('proof_path')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->string('problem_note', 500)->nullable();
            $table->foreignId('mentor_investment_id')->nullable()->constrained('mentor_investments')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentor_money_requests');
    }
};
