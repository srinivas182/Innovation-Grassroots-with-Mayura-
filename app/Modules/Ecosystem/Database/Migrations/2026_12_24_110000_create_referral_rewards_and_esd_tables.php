<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S8-D Referral links for everyone with fraud checks and rewards, and ESD contributions. */
return new class extends Migration
{
    public function up(): void
    {
        // A personal referral link has no chapter.
        Schema::table('referral_codes', function (Blueprint $table) {
            $table->foreignId('organisation_id')->nullable()->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('referral_ip', 45)->nullable();
            $table->string('referral_flag', 160)->nullable();
            $table->timestamp('referral_reviewed_at')->nullable();
        });

        Schema::create('referral_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('milestone');
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'milestone']);
        });

        Schema::create('esd_contributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('venture_id')->nullable()->constrained()->nullOnDelete();
            $table->string('beneficiary', 160);
            $table->string('cipc_number', 40)->nullable();
            $table->string('bbbee_level', 20)->nullable();
            $table->decimal('black_ownership', 5, 2)->nullable();
            $table->decimal('black_women_ownership', 5, 2)->nullable();
            $table->string('element', 30);
            $table->string('category', 40);
            $table->unsignedBigInteger('amount');
            $table->date('contributed_on');
            $table->text('description')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['organisation_id', 'contributed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('esd_contributions');
        Schema::dropIfExists('referral_rewards');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['referral_ip', 'referral_flag', 'referral_reviewed_at']));
    }
};
