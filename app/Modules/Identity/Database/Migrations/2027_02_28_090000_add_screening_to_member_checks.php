<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S52 Automatic criminal record checks (HURU, optional). The SA ID number is kept encrypted and only used for the
 * provider; the screening status follows the check from "waiting for fingerprints" to a result, and approved members
 * are checked again once a year.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_checks', function (Blueprint $table): void {
            $table->text('criminal_id_number')->nullable()->after('criminal_provider');
            $table->string('criminal_status', 24)->nullable()->after('criminal_id_number');
            $table->timestamp('criminal_ordered_at')->nullable()->after('criminal_status');
            $table->string('criminal_payment_url', 500)->nullable()->after('criminal_ordered_at');
            $table->date('criminal_next_due_on')->nullable()->after('criminal_payment_url');
            $table->timestamp('criminal_hold_at')->nullable()->after('criminal_next_due_on');
            $table->json('criminal_raw')->nullable()->after('criminal_hold_at');
        });
    }

    public function down(): void
    {
        Schema::table('member_checks', function (Blueprint $table): void {
            $table->dropColumn(['criminal_id_number', 'criminal_status', 'criminal_ordered_at', 'criminal_payment_url', 'criminal_next_due_on', 'criminal_hold_at', 'criminal_raw']);
        });
    }
};
