<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('verified_at')->nullable()->after('mobile_verified_at');
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->json('privacy')->nullable()->after('organisation_name');
        });

        Schema::create('identity_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 10)->default('person');
            $table->string('status', 20)->default('submitted')->index();
            $table->string('provider_reference')->nullable();
            $table->string('provider_status', 20)->nullable();
            $table->json('provider_reasons')->nullable();
            $table->text('applicant_note')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 60);
            $table->string('version', 20);
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'purpose']);
        });

        Schema::create('guardian_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('minor_id')->constrained('users')->cascadeOnDelete();
            $table->string('guardian_name');
            $table->string('guardian_mobile', 20);
            $table->string('relationship', 30);
            $table->string('token_hash', 64)->unique();
            $table->string('status', 20)->default('invited')->index();
            $table->string('code_hash')->nullable();
            $table->timestamp('code_expires_at')->nullable();
            $table->unsignedTinyInteger('code_attempts')->default(0);
            $table->timestamp('code_sent_at')->nullable();
            $table->timestamp('invited_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('consented_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardian_consents');
        Schema::dropIfExists('consents');
        Schema::dropIfExists('identity_verifications');
        Schema::table('profiles', fn (Blueprint $table) => $table->dropColumn('privacy'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('verified_at'));
    }
};
