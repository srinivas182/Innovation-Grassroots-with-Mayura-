<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S29 Why an application closed without a decision from this mentor: the team found another mentor, or withdrew it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mentorship_requests', function (Blueprint $table) {
            $table->string('closed_reason', 20)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('mentorship_requests', fn (Blueprint $table) => $table->dropColumn('closed_reason'));
    }
};
