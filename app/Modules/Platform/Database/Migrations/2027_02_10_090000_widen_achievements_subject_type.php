<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * QA 23 Dec 2026: approving a mentor failed with a 500 on the test server. Approval issues the mentor accreditation
 * certificate, whose subject is the mentor application; its class name (47 characters) did not fit subject_type (40), and
 * MySQL refuses values that are too long where the tests' SQLite does not. Widened to fit any class name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('achievements', function (Blueprint $table) {
            $table->string('subject_type', 191)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('achievements', function (Blueprint $table) {
            $table->string('subject_type', 40)->nullable()->change();
        });
    }
};
