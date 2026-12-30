<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S61 Township jobs story: a sponsor organisation can fund a challenge's prize and see its reach (totals only). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('challenges', function (Blueprint $table) {
            $table->foreignId('sponsor_organisation_id')->nullable()->after('organisation_id')->constrained('organisations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('challenges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sponsor_organisation_id');
        });
    }
};
