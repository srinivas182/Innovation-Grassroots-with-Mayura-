<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S15.4 The investor check before the first commitment: category, reasons, knowledge check and an optional net worth. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investor_profiles', function (Blueprint $table) {
            $table->string('investor_category', 16)->nullable();
            $table->json('category_reasons')->nullable();
            $table->unsignedBigInteger('net_worth')->nullable();
            $table->json('readiness_answers')->nullable();
            $table->timestamp('readiness_passed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('investor_profiles', function (Blueprint $table) {
            $table->dropColumn(['investor_category', 'category_reasons', 'net_worth', 'readiness_answers', 'readiness_passed_at']);
        });
    }
};
