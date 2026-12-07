<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mentor_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('submitted')->index();
            $table->text('motivation');
            $table->text('experience');
            $table->unsignedTinyInteger('years_experience');
            $table->json('expertise');
            $table->json('sectors');
            $table->string('linkedin_url')->nullable();
            $table->timestamp('background_check_consent_at');
            $table->string('background_check', 10)->default('pending');
            $table->text('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mentor_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mentor_application_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('relationship', 120);
            $table->string('email')->nullable();
            $table->string('mobile', 20);
            $table->timestamp('checked_at')->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('mentor_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('headline', 120)->nullable();
            $table->text('bio')->nullable();
            $table->unsignedTinyInteger('capacity')->default(2);
            $table->json('availability')->nullable();
            $table->json('languages')->nullable();
            $table->json('sectors')->nullable();
            $table->json('expertise')->nullable();
            $table->string('province', 40)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentor_profiles');
        Schema::dropIfExists('mentor_references');
        Schema::dropIfExists('mentor_applications');
    }
};
