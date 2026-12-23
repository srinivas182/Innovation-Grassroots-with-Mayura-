<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S41b The team workspace plan: milestones holding tasks, comments with files on each, both sides' signatures on the
 * plan and on each milestone, and an activity feed. Existing goals become milestones and open session actions become
 * tasks, so nothing a team already wrote is lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('team_signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('team_signed_at')->nullable();
            $table->foreignId('mentor_signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('mentor_signed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('plan_milestones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('done_when', 300)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('due_on')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 20)->default('todo');
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_note', 2000)->nullable();
            $table->foreignId('team_signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('team_signed_at')->nullable();
            $table->foreignId('mentor_signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('mentor_signed_at')->nullable();
            $table->timestamps();
            $table->index(['team_id', 'status']);
        });
        Schema::create('plan_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plan_milestone_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
        Schema::create('plan_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plan_milestone_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body')->nullable();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('plan_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('text', 300);
            $table->foreignId('plan_milestone_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['team_id', 'created_at']);
        });

        // Goals become milestones; open actions from sessions become tasks under "From your sessions".
        foreach (DB::table('team_goals')->orderBy('id')->get() as $i => $g) {
            DB::table('plan_milestones')->insert(['team_id' => $g->team_id, 'title' => mb_substr((string) $g->title, 0, 160),
                'done_when' => (float) $g->target > 0 ? mb_substr('Reach '.(0 + (float) $g->target).' '.$g->metric, 0, 300) : null,
                'due_on' => $g->due_on, 'position' => $i, 'status' => (float) $g->current >= (float) $g->target && (float) $g->target > 0 ? 'review' : ((float) $g->current > 0 ? 'doing' : 'todo'),
                'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (DB::table('session_actions')->whereNull('done_at')->get()->groupBy('team_id') as $teamId => $actions) {
            $id = DB::table('plan_milestones')->insertGetId(['team_id' => $teamId, 'title' => 'From your sessions', 'status' => 'doing', 'position' => 99, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($actions as $j => $a) {
                DB::table('plan_tasks')->insert(['plan_milestone_id' => $id, 'title' => mb_substr((string) $a->title, 0, 200), 'owner_id' => $a->owner_id, 'due_on' => $a->due_on,
                    'position' => $j, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        foreach (['plan_activities', 'plan_comments', 'plan_tasks', 'plan_milestones', 'team_plans'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
