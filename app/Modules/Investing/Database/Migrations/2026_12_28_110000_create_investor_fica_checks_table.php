<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S12.3 FICA for investors paying into escrow: source of funds, proof of address and the partner's result. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investor_fica_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('partner_id')->nullable()->constrained('investment_partners')->nullOnDelete();
            $table->string('status', 12)->default('submitted');
            $table->string('source_of_funds', 30);
            $table->text('source_details');
            $table->string('proof_of_address_path');
            $table->string('partner_reference', 120)->nullable();
            $table->string('note', 1000)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('expiry_reminded_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_fica_checks');
    }
};
