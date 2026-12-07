<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investor_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('investor_type', 30)->nullable();
            $table->string('entity_name')->nullable();
            $table->string('income_band', 20)->nullable();
            $table->string('net_worth_band', 20)->nullable();
            $table->string('experience', 20)->nullable();
            $table->json('quiz_answers')->nullable();
            $table->unsignedTinyInteger('quiz_score')->nullable();
            $table->unsignedBigInteger('suggested_limit')->nullable();
            $table->string('source_of_funds', 30)->nullable();
            $table->text('source_of_funds_detail')->nullable();
            $table->json('conflicts')->nullable();
            $table->json('sectors')->nullable();
            $table->json('stages')->nullable();
            $table->json('provinces')->nullable();
            $table->json('deal_types')->nullable();
            $table->unsignedBigInteger('ticket_min')->nullable();
            $table->unsignedBigInteger('ticket_max')->nullable();
            $table->json('impact_themes')->nullable();
            $table->string('plan', 10)->default('free');
            $table->string('plan_period', 10)->nullable();
            $table->string('payment_status', 20)->nullable();
            $table->timestamp('plan_chosen_at')->nullable();
            $table->json('completed_steps')->nullable();
            $table->timestamp('onboarded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_profiles');
    }
};
