<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S54 Minutes 28 Dec: a certified team sends its pitch to a matched investor, the investor replies, and the team
 * accepts or declines the investor's interest. One row per venture and investor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pitch_introductions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('investor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('message', 600)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->string('founder_response', 20)->nullable();
            $table->string('founder_reason', 500)->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->unique(['venture_id', 'investor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pitch_introductions');
    }
};
