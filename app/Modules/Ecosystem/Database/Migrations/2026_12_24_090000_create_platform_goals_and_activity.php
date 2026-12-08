<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S8-A Platform goals and the days each person was active, for engagement reports. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_goals', function (Blueprint $table) {
            $table->id();
            $table->string('metric', 40);
            $table->string('period', 7);
            $table->string('province', 40)->nullable();
            $table->string('sector', 40)->nullable();
            $table->bigInteger('target');
            $table->boolean('public')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['metric', 'period', 'province', 'sector']);
        });

        // One row per person per day they used the platform: weekly-active counts, nothing else.
        Schema::create('user_activity_days', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->primary(['user_id', 'day']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_activity_days');
        Schema::dropIfExists('platform_goals');
    }
};
