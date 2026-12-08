<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S18.1 The checks before a partner handles real money or investors: licence checked on the
 * regulator's register, contract signed, a test transaction passed. Also records that Uprise.Africa
 * was reported in 2026 to have stopped crowdfunding, so staff confirm before relying on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investment_partners', function (Blueprint $table) {
            $table->date('licence_checked_on')->nullable();
            $table->date('contract_signed_on')->nullable();
            $table->timestamp('test_passed_at')->nullable();
            $table->foreignId('checks_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('status_note')->nullable();
        });
        DB::table('investment_partners')->where('key', 'uprise')->update(['status_note' => 'Reported in 2026 to have stopped its crowdfunding operations (PitchBook via Dealroom; CB Insights lists it as closed). Confirm directly with Uprise.Africa, and check its licence on the FSCA register, before choosing it for any role.']);
    }

    public function down(): void
    {
        Schema::table('investment_partners', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checks_by');
            $table->dropColumn(['licence_checked_on', 'contract_signed_on', 'test_passed_at', 'status_note']);
        });
    }
};
