<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 4 Team A: one case queue (safeguarding, disputes, POPIA), conflict declarations, role approvals. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('safeguarding_cases', function (Blueprint $table) {
            $table->string('kind', 20)->default('safeguarding')->after('id')->index();
            $table->string('subject', 160)->nullable()->after('reason');
            $table->foreignId('other_party_id')->nullable()->after('reporter_id')->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->timestamp('due_at')->nullable()->after('assigned_to')->index();
            $table->timestamp('escalated_at')->nullable()->after('due_at');
            $table->string('export_path')->nullable()->after('resolution');
        });

        Schema::create('case_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('safeguarding_cases')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20)->default('note');
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('conflict_declarations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label', 160);
            $table->string('relationship', 30);
            $table->text('details')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('role_grant_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 40);
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('suspension_reason', 500)->nullable();
            $table->timestamp('suspended_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['suspension_reason', 'suspended_at']));
        Schema::dropIfExists('role_grant_requests');
        Schema::dropIfExists('conflict_declarations');
        Schema::dropIfExists('case_notes');
        Schema::table('safeguarding_cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('other_party_id');
            $table->dropConstrainedForeignId('assigned_to');
            $table->dropIndex(['kind']);
            $table->dropIndex(['due_at']);
            $table->dropColumn(['kind', 'subject', 'due_at', 'escalated_at', 'export_path']);
        });
    }
};
