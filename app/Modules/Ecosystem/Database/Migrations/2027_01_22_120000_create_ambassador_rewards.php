<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S22.4 Sponsor-funded rewards for campus ambassadors: the chapter's rate and cap, each ambassador's payout method,
 * and monthly payout runs that staff approve. The platform never holds the money.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chapter_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->string('sponsor_name', 160)->nullable();
            $table->string('sponsor_email', 160)->nullable();
            $table->unsignedInteger('cents_per_point')->default(200);
            $table->unsignedInteger('monthly_cap')->default(500);
            $table->string('default_method', 10)->default('airtime');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ambassador_payout_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('method', 10)->default('airtime');
            $table->text('bank')->nullable();
            $table->timestamps();
        });

        Schema::create('payout_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('month', 7);
            $table->string('status', 12)->default('draft');
            $table->unsignedInteger('total')->default(0);
            $table->string('sponsor_name', 160)->nullable();
            $table->unsignedInteger('cents_per_point');
            $table->unsignedInteger('monthly_cap');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['organisation_id', 'month']);
        });

        Schema::create('payout_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payout_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('signups')->default(0);
            $table->unsignedInteger('courses')->default(0);
            $table->unsignedInteger('events')->default(0);
            $table->unsignedInteger('points');
            $table->unsignedInteger('amount');
            $table->boolean('capped')->default(false);
            $table->string('method', 10);
            $table->string('status', 12)->default('pending');
            $table->string('reference', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_lines');
        Schema::dropIfExists('payout_runs');
        Schema::dropIfExists('ambassador_payout_details');
        Schema::dropIfExists('chapter_rewards');
    }
};
