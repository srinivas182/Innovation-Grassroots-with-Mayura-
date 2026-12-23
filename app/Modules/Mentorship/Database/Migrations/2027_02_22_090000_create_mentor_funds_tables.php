<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S44 Funds: an organisation (or one of its departments) or an individual backs a group of mentors. The platform only
 * records it; money moves between the funder, the mentors and the teams outside the platform.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentor_funds', function (Blueprint $table) {
            $table->id();
            $table->string('funder_kind', 20); // organisation | individual
            $table->foreignId('organisation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('department', 120)->nullable();
            $table->foreignId('owner_id')->constrained('users');
            $table->string('name', 120);
            $table->string('purpose', 500);
            $table->unsignedBigInteger('pledged')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });
        Schema::create('mentor_fund_mentors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentor_fund_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('invited'); // invited | active | declined | left
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->unique(['mentor_fund_id', 'mentor_id']);
        });
        Schema::table('mentor_investments', fn (Blueprint $table) => $table->foreignId('mentor_fund_id')->nullable()->constrained()->nullOnDelete());
        Schema::table('mentor_money_requests', fn (Blueprint $table) => $table->foreignId('mentor_fund_id')->nullable()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('mentor_money_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('mentor_fund_id'));
        Schema::table('mentor_investments', fn (Blueprint $table) => $table->dropConstrainedForeignId('mentor_fund_id'));
        Schema::dropIfExists('mentor_fund_mentors');
        Schema::dropIfExists('mentor_funds');
    }
};
