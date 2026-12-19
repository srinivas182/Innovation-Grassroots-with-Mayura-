<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S23.2 Sponsor organisations (for example a government department) fund chapters' ambassador rewards and see
 * whom they support. Ambassadors agree to share their name and results with the sponsor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sponsor_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('auto_approve')->default(false);
            $table->string('finance_email', 160)->nullable();
            $table->unsignedInteger('monthly_budget')->nullable()->comment('rand across all chapters');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('chapter_rewards', function (Blueprint $table) {
            $table->foreignId('sponsor_organisation_id')->nullable()->after('organisation_id')->constrained('organisations')->nullOnDelete();
        });
        Schema::table('ambassador_payout_details', function (Blueprint $table) {
            $table->timestamp('share_with_sponsor_at')->nullable();
        });
        Schema::table('payout_runs', function (Blueprint $table) {
            $table->foreignId('sponsor_organisation_id')->nullable()->after('organisation_id')->constrained('organisations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payout_runs', fn (Blueprint $table) => $table->dropConstrainedForeignId('sponsor_organisation_id'));
        Schema::table('ambassador_payout_details', fn (Blueprint $table) => $table->dropColumn('share_with_sponsor_at'));
        Schema::table('chapter_rewards', fn (Blueprint $table) => $table->dropConstrainedForeignId('sponsor_organisation_id'));
        Schema::dropIfExists('sponsor_profiles');
    }
};
