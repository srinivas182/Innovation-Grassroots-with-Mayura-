<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S25 Part B What the simpler sign-up asks: gender, an address (country, province, municipality, typed street,
 * suburb and postal code), the help wanted or offered and a one-line idea. Plus requests to join an organisation,
 * which the organisation's admins approve.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->string('gender', 20)->nullable()->after('province');
            $table->char('country', 2)->nullable()->after('gender');
            $table->string('region', 80)->nullable()->after('country');
            $table->string('municipality_code', 10)->nullable()->index()->after('region');
            $table->string('city', 80)->nullable()->after('municipality_code');
            $table->string('suburb', 80)->nullable()->after('city');
            $table->string('street', 160)->nullable()->after('suburb');
            $table->string('postal_code', 12)->nullable()->after('street');
            $table->json('assistance')->nullable()->after('sectors');
            $table->string('idea_summary', 280)->nullable()->after('assistance');
        });

        Schema::create('organisation_join_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('status', 20)->default('requested');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['organisation_id', 'user_id', 'kind']);
            $table->index(['organisation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organisation_join_requests');
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropIndex(['municipality_code']);
            $table->dropColumn(['gender', 'country', 'region', 'municipality_code', 'city', 'suburb', 'street', 'postal_code', 'assistance', 'idea_summary']);
        });
    }
};
