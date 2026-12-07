<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S6-B: co-founder matching, and jobs and learnerships at ventures. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cofounder_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('active')->default(true);
            $table->json('skills');
            $table->json('looking_for');
            $table->string('commitment', 20);
            $table->string('stage', 20);
            $table->text('pitch');
            $table->json('sectors')->nullable();
            $table->string('province', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('cofounder_intros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('to_user_id')->constrained('users')->cascadeOnDelete();
            $table->text('message');
            $table->string('status', 12)->default('pending');
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->unique(['from_user_id', 'to_user_id']);
        });

        Schema::create('venture_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 120);
            $table->string('slug', 140)->unique();
            $table->string('kind', 20);
            $table->text('description');
            $table->unsignedInteger('pay_amount');
            $table->string('pay_period', 10);
            $table->string('province', 40)->nullable();
            $table->boolean('remote')->default(false);
            $table->json('skills')->nullable();
            $table->string('seta', 80)->nullable();
            $table->date('closes_on');
            $table->string('status', 10)->default('open');
            $table->timestamps();
        });

        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venture_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('note');
            $table->foreignId('cv_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->string('stage', 15)->default('applied');
            $table->timestamp('hire_confirmed_by_venture_at')->nullable();
            $table->timestamp('hire_confirmed_by_person_at')->nullable();
            $table->date('starts_on')->nullable();
            $table->timestamps();

            $table->unique(['venture_job_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('venture_jobs');
        Schema::dropIfExists('cofounder_intros');
        Schema::dropIfExists('cofounder_profiles');
    }
};
