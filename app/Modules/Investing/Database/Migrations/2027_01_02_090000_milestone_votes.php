<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S15.3 Investor votes on a missed milestone: extend by 60 days or refund what is still in escrow. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('milestones', function (Blueprint $table) {
            $table->timestamp('vote_opened_at')->nullable();
            $table->timestamp('vote_closes_at')->nullable();
            $table->string('vote_result', 12)->nullable();
        });
        Schema::create('milestone_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('milestone_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('ballot')->default(1); // 1, or 2 after an extension
            $table->string('choice', 8); // extend, refund
            $table->unsignedBigInteger('weight'); // rand still in escrow when the vote opened
            $table->timestamps();
            $table->unique(['milestone_id', 'user_id', 'ballot']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('milestone_votes');
        Schema::table('milestones', function (Blueprint $table) {
            $table->dropColumn(['vote_opened_at', 'vote_closes_at', 'vote_result']);
        });
    }
};
