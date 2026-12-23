<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S46 The criminal record check's evidence (the provider's report or SAPS clearance), kept with the check. Staff only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_checks', function (Blueprint $table) {
            $table->foreignId('criminal_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->string('criminal_provider', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('member_checks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('criminal_document_id');
            $table->dropColumn('criminal_provider');
        });
    }
};
