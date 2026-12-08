<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** S11.1 User acceptance testing: problems reported on staging, step results and role sign-offs. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uat_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 40)->nullable();
            $table->string('step', 40)->nullable();
            $table->string('page', 500);
            $table->string('title', 160);
            $table->text('details')->nullable();
            $table->string('severity', 10)->default('minor');
            $table->string('status', 10)->default('open');
            $table->string('browser', 300)->nullable();
            $table->string('screenshot_path')->nullable();
            $table->text('staff_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['role', 'status']);
        });

        Schema::create('uat_step_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 40);
            $table->string('step', 40);
            $table->string('result', 4);
            $table->string('note', 1000)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'role', 'step']);
        });

        Schema::create('uat_signoffs', function (Blueprint $table) {
            $table->id();
            $table->string('role', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('signed_by', 120);
            $table->string('notes', 1000)->nullable();
            $table->timestamp('signed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uat_signoffs');
        Schema::dropIfExists('uat_step_results');
        Schema::dropIfExists('uat_reports');
    }
};
