<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S23.3 Two keys and escrow: staff check a run, the sponsor approves it (or auto-approval does), the sponsor pays
 * the whole run into escrow, and staff release it to the ambassadors. The platform never holds the money.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payout_runs', function (Blueprint $table) {
            $table->string('funding', 10)->nullable()->comment('escrow or direct');
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->foreignId('sponsor_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sponsor_approved_at')->nullable();
            $table->boolean('auto_approved')->default(false);
            $table->string('declined_reason', 500)->nullable();
            $table->foreignId('escrow_partner_id')->nullable()->constrained('investment_partners')->nullOnDelete();
            $table->string('escrow_reference', 40)->nullable()->unique();
            $table->string('escrow_external_id', 80)->nullable();
            $table->string('escrow_state', 40)->nullable();
            $table->string('checkout_url', 500)->nullable();
            $table->timestamp('funded_at')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
        });
        Schema::table('ambassador_payout_details', function (Blueprint $table) {
            $table->string('escrow_token', 80)->nullable();
            $table->string('escrow_token_for', 64)->nullable()->comment('hash of the bank details the token was made with');
        });
        Schema::table('sponsor_profiles', function (Blueprint $table) {
            $table->string('escrow_token', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sponsor_profiles', fn (Blueprint $table) => $table->dropColumn('escrow_token'));
        Schema::table('ambassador_payout_details', fn (Blueprint $table) => $table->dropColumn(['escrow_token', 'escrow_token_for']));
        Schema::table('payout_runs', fn (Blueprint $table) => $table->dropUnique(['escrow_reference']));
        Schema::table('payout_runs', function (Blueprint $table) {
            foreach (['checked_by', 'sponsor_approved_by', 'escrow_partner_id', 'released_by'] as $fk) {
                $table->dropConstrainedForeignId($fk);
            }
            $table->dropColumn(['funding', 'checked_at', 'sponsor_approved_at', 'auto_approved', 'declined_reason', 'escrow_reference', 'escrow_external_id',
                'escrow_state', 'checkout_url', 'funded_at', 'released_at']);
        });
    }
};
