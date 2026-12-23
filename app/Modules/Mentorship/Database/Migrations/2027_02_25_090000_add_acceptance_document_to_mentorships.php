<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S47 The acceptance certificate PDF made when the mentor accepts (minutes 23 Dec, point 5). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mentorships', fn (Blueprint $table) => $table->foreignId('acceptance_document_id')->nullable()->constrained('documents')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('mentorships', fn (Blueprint $table) => $table->dropConstrainedForeignId('acceptance_document_id'));
    }
};
