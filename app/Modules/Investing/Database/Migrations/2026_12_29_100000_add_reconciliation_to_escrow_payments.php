<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S13.3 Daily reconciliation with API escrow partners: when each payment was last checked, and any disagreement. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('escrow_payments', function (Blueprint $table) {
            $table->timestamp('reconciled_at')->nullable();
            $table->string('mismatch', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('escrow_payments', function (Blueprint $table) {
            $table->dropColumn(['reconciled_at', 'mismatch']);
        });
    }
};
