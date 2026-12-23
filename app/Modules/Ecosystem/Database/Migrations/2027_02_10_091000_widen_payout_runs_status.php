<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * QA 23 Dec 2026 (found by running the tests on MySQL): sponsor payout runs use statuses such as "awaiting_sponsor" and
 * "sponsor_declined" (16 characters), which did not fit the 12-character column, so staff checking a sponsor's run got
 * a 500 on MySQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payout_runs', function (Blueprint $table) {
            $table->string('status', 30)->default('draft')->change();
        });
    }

    public function down(): void
    {
        Schema::table('payout_runs', function (Blueprint $table) {
            $table->string('status', 12)->default('draft')->change();
        });
    }
};
