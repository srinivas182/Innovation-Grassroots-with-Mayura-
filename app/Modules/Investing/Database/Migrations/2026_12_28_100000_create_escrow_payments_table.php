<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S12.2 Investors' money held by the escrow partner, one payment per countersigned commitment. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('escrow_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commitment_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('partner_id')->constrained('investment_partners');
            $table->string('reference', 30)->unique();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('fee')->default(0);
            $table->string('status', 20)->default('awaiting_payment');
            $table->string('external_id', 80)->nullable()->index();
            $table->string('allocation_id', 80)->nullable();
            $table->string('buyer_token', 80)->nullable();
            $table->string('partner_state', 40)->nullable();
            $table->string('note', 1000)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        // The venture's payout account at the escrow partner (TradeSafe: a token holding its bank details).
        Schema::table('ventures', function (Blueprint $table) {
            $table->string('escrow_token', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ventures', function (Blueprint $table) {
            $table->dropColumn('escrow_token');
        });
        Schema::dropIfExists('escrow_payments');
    }
};
