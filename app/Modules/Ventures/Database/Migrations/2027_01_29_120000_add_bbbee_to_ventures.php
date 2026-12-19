<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S23.4 Optional B-BBEE profile of a venture, for reporting only and never shown publicly (the client's decision of 19 Dec 2026). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventures', function (Blueprint $table) {
            $table->string('bbbee_level', 20)->nullable();
            $table->decimal('black_ownership', 5, 2)->nullable();
            $table->decimal('black_women_ownership', 5, 2)->nullable();
            $table->decimal('black_youth_ownership', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ventures', fn (Blueprint $table) => $table->dropColumn(['bbbee_level', 'black_ownership', 'black_women_ownership', 'black_youth_ownership']));
    }
};
