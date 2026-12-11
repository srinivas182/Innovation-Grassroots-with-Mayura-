<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S19.4 Idea Bank 2.0: readiness levels, royalty deals, "find me a team", the commission recorded
 * on each deal, and payment through escrow before the idea is transferred.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ideas', function (Blueprint $table) {
            $table->string('readiness', 20)->default('idea');
            $table->unsignedInteger('interviews')->default(0);
        });

        Schema::table('idea_offers', function (Blueprint $table) {
            $table->decimal('royalty_percent', 5, 2)->nullable();
            $table->unsignedTinyInteger('royalty_years')->nullable();
            $table->decimal('commission_percent', 5, 2)->nullable();
            $table->unsignedBigInteger('commission_amount')->nullable();
            $table->string('escrow_reference', 40)->nullable()->unique();
            $table->timestamp('funds_received_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->string('escrow_note', 300)->nullable();
        });

        Schema::create('idea_team_interests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('idea_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->string('message', 1000);
            $table->string('status', 20)->default('open');
            $table->timestamps();
            $table->unique(['idea_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idea_team_interests');
        Schema::table('idea_offers', function (Blueprint $table) {
            $table->dropUnique(['escrow_reference']);
            $table->dropColumn(['royalty_percent', 'royalty_years', 'commission_percent', 'commission_amount', 'escrow_reference', 'funds_received_at', 'released_at', 'escrow_note']);
        });
        Schema::table('ideas', function (Blueprint $table) {
            $table->dropColumn(['readiness', 'interviews']);
        });
    }
};
