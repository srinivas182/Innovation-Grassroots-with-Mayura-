<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S7-C Monthly updates, plans, exits, investor goals and stake privacy. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venture_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->date('period');
            $table->bigInteger('revenue')->default(0);
            $table->unsignedInteger('customers')->default(0);
            $table->unsignedInteger('jobs')->default(0);
            $table->bigInteger('cash')->default(0);
            $table->text('highlights');
            $table->text('asks')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->unique(['venture_id', 'period']);
        });

        Schema::create('venture_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->date('period');
            $table->string('metric', 20);
            $table->bigInteger('target');
            $table->timestamp('gap_alerted_at')->nullable();
            $table->timestamps();
            $table->unique(['venture_id', 'period', 'metric']);
        });

        Schema::create('venture_update_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->date('period');
            $table->string('kind', 20);
            $table->timestamp('created_at');
            $table->unique(['venture_id', 'period', 'kind']);
        });

        Schema::create('venture_exits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->date('exit_on');
            $table->bigInteger('value')->nullable();
            $table->text('details');
            $table->string('status', 20)->default('pending');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->text('check_note')->nullable();
            $table->timestamps();
        });

        Schema::table('investor_profiles', function (Blueprint $table) {
            $table->boolean('portfolio_stakes')->default(false);
            $table->unsignedSmallInteger('goal_investments')->nullable();
            $table->bigInteger('goal_amount')->nullable();
            $table->json('goal_sectors')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('investor_profiles', fn (Blueprint $table) => $table->dropColumn(['portfolio_stakes', 'goal_investments', 'goal_amount', 'goal_sectors']));
        Schema::dropIfExists('venture_exits');
        Schema::dropIfExists('venture_update_alerts');
        Schema::dropIfExists('venture_plans');
        Schema::dropIfExists('venture_updates');
    }
};
