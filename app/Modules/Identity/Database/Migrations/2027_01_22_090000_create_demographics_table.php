<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S22.1 Optional demographics (special personal information under POPIA), kept apart from the profile so that only staff
 * reports read it, and deleted when the person withdraws consent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demographics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('gender', 30)->nullable();
            $table->string('disability', 20)->nullable();
            $table->json('disability_types')->nullable();
            $table->string('population_group', 20)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demographics');
    }
};
