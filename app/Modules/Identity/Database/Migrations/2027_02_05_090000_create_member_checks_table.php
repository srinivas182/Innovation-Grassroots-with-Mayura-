<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S26 Part B Verified member: one check per person for every role except students and innovators. ID and selfie,
 * code of conduct, criminal record check (HQ records the result), references for mentors and registration documents
 * for organisations and service providers. HQ approves once; until then the account only reaches the check itself.
 * People who already exist keep their access: verified people are marked approved, the rest start in progress.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('role', 40);
            $table->string('status', 20)->default('in_progress');
            $table->timestamp('criminal_consent_at')->nullable();
            $table->string('criminal_result', 20)->nullable();
            $table->string('criminal_reference', 80)->nullable();
            $table->string('criminal_note', 500)->nullable();
            $table->foreignId('criminal_checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('criminal_checked_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 1000)->nullable();
            $table->timestamps();
            $table->index(['status', 'role']);
        });

        // Existing people who hold a role that now needs the check: approved if HQ already verified them.
        $roles = ['mentor', 'investor', 'idea_buyer', 'organisation_admin', 'corporate_admin', 'service_provider'];
        $now = now();
        $people = DB::table('users')->join('model_has_roles', 'model_has_roles.model_id', '=', 'users.id')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')->whereIn('roles.name', $roles)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->select('users.id', 'users.verified_at', 'roles.name')->get()->unique('id');
        foreach ($people as $p) {
            DB::table('member_checks')->insert([
                'user_id' => $p->id, 'role' => $p->name, 'status' => $p->verified_at !== null ? 'approved' : 'in_progress',
                'decided_at' => $p->verified_at, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('member_checks');
    }
};
