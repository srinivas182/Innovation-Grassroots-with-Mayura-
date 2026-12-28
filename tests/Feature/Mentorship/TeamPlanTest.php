<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Identity\Home\ActionInbox;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\PlanMilestone;
use App\Modules\Mentorship\Models\PlanTask;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamPlan;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Integrations\Contracts\AiDriver;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** S41b One workspace: the plan board, milestone sign-off by both sides, the overview at a glance, Team and Money as tabs. */
class TeamPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;

    private User $mentor;

    private User $outsider;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
        $this->lead = User::factory()->create(['name' => 'Thandi Mokoena']);
        $this->mentor = User::factory()->create(['name' => 'Sipho Dlamini']);
        $this->outsider = User::factory()->create();
        $this->lead->assignRole('student');
        $this->mentor->assignRole('mentor');
        $this->team = Team::create(['name' => 'SolarCool', 'slug' => 'solarcool', 'created_by' => $this->lead->id, 'invite_code' => 'SOLAR1', 'stage' => 'prototype']);
        $this->team->members()->attach($this->lead->id, ['role' => 'lead', 'joined_at' => now()]);
        Mentorship::create(['team_id' => $this->team->id, 'mentor_id' => $this->mentor->id, 'started_at' => now()]);
    }

    private function milestone(string $title = 'First 10 customers'): PlanMilestone
    {
        $this->actingAs($this->lead)->post('/teams/solarcool/workspace/plan', ['title' => $title, 'done_when' => '10 invoices paid', 'due_on' => now()->addMonth()->toDateString()])
            ->assertSessionHasNoErrors();

        return PlanMilestone::where('title', $title)->firstOrFail();
    }

    public function test_every_action_from_a_page_is_confirmed_unless_it_already_says_something(): void
    {
        // Retest 28 Dec: a plain action gets "Saved.", an action with its own message keeps it, a failed one gets none.
        $m = $this->milestone();
        $this->actingAs($this->lead)->withHeaders(['X-Inertia' => 'true'])
            ->post("/teams/solarcool/workspace/plan/{$m->id}/tasks", ['title' => 'Call the co-op'])->assertSessionHas('status', 'Saved.');
        $this->post('/teams/solarcool/workspace/plan', ['title' => 'Pilot', 'done_when' => 'Signed', 'due_on' => now()->addMonth()->toDateString()])
            ->assertSessionHas('status', 'milestone-added');
        $this->post('/teams/solarcool/workspace/questions', ['title' => 'Which supplier?'])->assertSessionHas('status', 'Question sent to Sipho Dlamini.');
        $this->post('/teams/solarcool/workspace/questions', ['title' => ''])->assertSessionMissing('status');
        $this->flushHeaders();
        // Without the page header (a plain form or a test client) nothing is added.
        $this->post("/teams/solarcool/workspace/plan/{$m->id}/tasks", ['title' => 'Send the quote'])->assertSessionMissing('status');
    }

    public function test_the_old_team_page_opens_the_workspace_and_team_and_money_are_tabs(): void
    {
        $this->actingAs($this->lead)->get('/teams/solarcool')->assertRedirect('/teams/solarcool/workspace');
        $this->actingAs($this->lead)->get('/teams/solarcool/workspace/team')
            ->assertInertia(fn (Assert $p) => $p->component('teams/show')->where('workspace.team.slug', 'solarcool'));
        $this->actingAs($this->mentor)->get('/teams/solarcool/workspace/money')
            ->assertInertia(fn (Assert $p) => $p->component('mentorship/ledger')->where('workspace.role', 'mentor'));
        $this->actingAs($this->outsider)->get('/teams/solarcool/workspace/plan')->assertForbidden();

        // Without a mentor the team page stays as it was.
        $other = Team::create(['name' => 'Alone', 'slug' => 'alone', 'created_by' => $this->lead->id, 'invite_code' => 'ALONE1']);
        $other->members()->attach($this->lead->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->actingAs($this->lead)->get('/teams/alone')->assertOk()->assertInertia(fn (Assert $p) => $p->component('teams/show')->where('workspace', null));
    }

    public function test_ticking_every_task_moves_a_milestone_to_review_and_done_needs_both_signatures(): void
    {
        $m = $this->milestone();
        foreach (['Call 20 farmers', 'Send quotes'] as $t) {
            $this->actingAs($this->lead)->post("/teams/solarcool/workspace/plan/{$m->id}/tasks", ['title' => $t, 'owner_id' => $this->lead->id]);
        }
        [$a, $b] = PlanTask::orderBy('id')->get()->all();
        $this->actingAs($this->lead)->patch("/teams/solarcool/workspace/tasks/{$a->id}", ['toggle' => true]);
        $this->assertSame('doing', $m->fresh()?->status);
        $this->assertSame(50, $m->fresh()?->progress());
        $this->actingAs($this->mentor)->patch("/teams/solarcool/workspace/tasks/{$b->id}", ['toggle' => true]);
        $this->assertSame('review', $m->fresh()?->status);

        // The board cannot jump to Done; the team signs, then the mentor approves.
        $this->actingAs($this->lead)->patch("/teams/solarcool/workspace/plan/{$m->id}", ['status' => 'done'])->assertSessionHasErrors('status');
        $this->actingAs($this->lead)->post("/teams/solarcool/workspace/plan/{$m->id}/review", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->lead)->post("/teams/solarcool/workspace/plan/{$m->id}/sign")->assertRedirect();
        $this->assertNotNull($m->fresh()?->team_signed_at);
        $this->assertContains('plan-review-'.$m->id, array_column(ActionInbox::for($this->mentor, 'mentor'), 'key'));

        // Story 27 Dec: a finished milestone is celebrated.
        $this->actingAs($this->mentor)->post("/teams/solarcool/workspace/plan/{$m->id}/review", ['decision' => 'approve'])->assertRedirect()
            ->assertSessionHas('status', fn (string $s): bool => str_starts_with($s, 'Milestone done'));
        $done = $m->fresh();
        $this->assertSame('done', $done?->status);
        $this->assertNotNull($done?->mentor_signed_at);
        // A signed milestone stays on the record.
        $this->actingAs($this->lead)->delete("/teams/solarcool/workspace/plan/{$m->id}")->assertStatus(422);
        $this->actingAs($this->lead)->patch("/teams/solarcool/workspace/tasks/{$a->id}", ['toggle' => true])->assertStatus(422);
    }

    public function test_the_mentor_can_send_a_milestone_back_with_a_note(): void
    {
        $m = $this->milestone();
        $this->actingAs($this->lead)->post("/teams/solarcool/workspace/plan/{$m->id}/sign");
        $this->actingAs($this->mentor)->post("/teams/solarcool/workspace/plan/{$m->id}/review", ['decision' => 'changes'])->assertSessionHasErrors('note');
        $this->actingAs($this->mentor)->post("/teams/solarcool/workspace/plan/{$m->id}/review", ['decision' => 'changes', 'note' => 'Add the invoices as photos.']);
        $back = $m->fresh();
        $this->assertSame('doing', $back?->status);
        $this->assertNull($back?->team_signed_at);
        $this->assertSame('Add the invoices as photos.', $back?->review_note);
        $this->assertContains('plan-changes-'.$m->id, array_column(ActionInbox::for($this->lead, 'student'), 'key'));
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->lead->id, 'action_url' => '/teams/solarcool/workspace/plan/'.$m->id]);
    }

    public function test_both_sides_sign_the_plan_and_a_change_asks_again(): void
    {
        $this->actingAs($this->lead)->post('/teams/solarcool/workspace/plan/sign')->assertStatus(422);
        $this->milestone();
        $this->actingAs($this->lead)->post('/teams/solarcool/workspace/plan/sign');
        $this->assertFalse(TeamPlan::where('team_id', $this->team->id)->firstOrFail()->agreed());
        $this->assertContains('plan-'.$this->team->id, array_column(ActionInbox::for($this->mentor, 'mentor'), 'key'));
        $this->actingAs($this->mentor)->post('/teams/solarcool/workspace/plan/sign');
        $plan = TeamPlan::where('team_id', $this->team->id)->firstOrFail();
        $this->assertTrue($plan->agreed());

        $this->milestone('Second market');
        $plan->refresh();
        $this->assertFalse($plan->agreed());
        $this->assertSame(2, $plan->version);
        $this->actingAs($this->lead)->get('/teams/solarcool/workspace/plan')
            ->assertInertia(fn (Assert $p) => $p->component('workspace/plan')->count('milestones', 2)->where('plan.canSign', true)->where('plan.version', 2)
                ->where('activity.0.text', 'added the milestone “Second market”'));
    }

    public function test_comments_take_files_and_mentions_notify_that_person(): void
    {
        $m = $this->milestone();
        $this->actingAs($this->lead)->post("/teams/solarcool/workspace/plan/{$m->id}/comments", [
            'body' => '@Sipho here is the first invoice', 'file' => UploadedFile::fake()->image('invoice.jpg'),
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->mentor->id, 'title' => 'Thandi Mokoena mentioned you on First 10 customers']);
        $this->actingAs($this->mentor)->get("/teams/solarcool/workspace/plan/{$m->id}")
            ->assertInertia(fn (Assert $p) => $p->component('workspace/milestone')->where('milestone.thread.0.file.image', true)->where('side', 'mentor'));
        $this->actingAs($this->lead)->post("/teams/solarcool/workspace/plan/{$m->id}/comments", ['body' => ''])->assertSessionHasErrors('body');
    }

    public function test_the_overview_shows_progress_sessions_money_and_what_needs_attention(): void
    {
        $m = $this->milestone();
        $this->actingAs($this->lead)->post("/teams/solarcool/workspace/plan/{$m->id}/tasks", ['title' => 'Late one', 'owner_id' => $this->lead->id, 'due_on' => now()->subDays(2)->toDateString()]);
        $this->actingAs($this->lead)->post("/teams/solarcool/workspace/plan/{$m->id}/tasks", ['title' => 'Done one']);
        $this->actingAs($this->lead)->patch('/teams/solarcool/workspace/tasks/'.PlanTask::where('title', 'Done one')->value('id'), ['toggle' => true]);

        $this->actingAs($this->lead)->get('/teams/solarcool/workspace')
            ->assertInertia(fn (Assert $p) => $p->component('workspace/overview')
                ->where('plan.progress', 50)->where('tasks.late', 1)->where('milestones.total', 1)->where('health', 'watch')
                ->where('attention.0.tone', 'red')->has('sessions.months', 3)->where('money.requested', 0));
        $this->assertContains('task-'.PlanTask::where('title', 'Late one')->value('id'), array_column(ActionInbox::for($this->lead, 'student'), 'key'));
    }

    public function test_existing_goals_and_open_actions_carry_over_as_milestones_and_tasks(): void
    {
        $migration = require base_path('app/Modules/Mentorship/Database/Migrations/2027_02_16_090000_create_team_plan_tables.php');
        $migration->down();
        DB::table('team_goals')->insert(['team_id' => $this->team->id, 'title' => 'Sell 50 units', 'metric' => 'units', 'target' => 50, 'current' => 50, 'created_at' => now(), 'updated_at' => now()]);
        $migration->up();
        $m = PlanMilestone::where('team_id', $this->team->id)->firstOrFail();
        $this->assertSame('Sell 50 units', $m->title);
        $this->assertSame('Reach 50 units', $m->done_when);
        $this->assertSame('review', $m->status, 'A reached goal still needs both signatures.');
    }

    public function test_a_template_fills_an_empty_plan_with_dated_milestones_and_tasks(): void
    {
        $this->actingAs($this->lead)->get('/teams/solarcool/workspace/plan')
            ->assertInertia(fn (Assert $p) => $p->where('suggestedTemplate', 'prototype')->has('templates', 4)->where('checkIn.ask', true));
        $this->actingAs($this->outsider)->post('/teams/solarcool/workspace/plan/template', ['template' => 'idea'])->assertForbidden();
        $this->actingAs($this->lead)->post('/teams/solarcool/workspace/plan/template', ['template' => 'prototype'])->assertSessionHasNoErrors();
        $ms = PlanMilestone::where('team_id', $this->team->id)->orderBy('position')->get();
        $this->assertCount(3, $ms);
        $this->assertSame('First working prototype', $ms[0]->title);
        $this->assertSame(4, $ms[0]->tasks()->count());
        $this->assertTrue($ms[1]->starts_on?->isSameDay($ms[0]->due_on));
    }

    public function test_draft_my_plan_with_ai_is_checked_before_it_goes_on_the_plan(): void
    {
        $this->app->instance(AiDriver::class, new class implements AiDriver
        {
            public function complete(string $system, string $input): string
            {
                return "Here is a plan.\n# Sell at the Saturday market | R2 000 in sales | 4\n- Book a stall\n- Make 40 units\n# Find a shop to stock it | One shop agrees | 3\n- Visit 5 spaza shops";
            }

            public function model(): string
            {
                return 'test';
            }
        });
        $this->actingAs($this->lead)->post('/teams/solarcool/workspace/plan/draft', ['notes' => 'Sell fridges to spaza shops'])->assertSessionHasNoErrors();
        $this->assertSame(0, PlanMilestone::count());
        $draft = AiInteraction::where('purpose', 'plan_draft')->firstOrFail();
        $this->actingAs($this->mentor)->get('/teams/solarcool/workspace/plan')
            ->assertInertia(fn (Assert $p) => $p->where('draft.milestones.0.title', 'Sell at the Saturday market')->where('draft.milestones.1.tasks.0', 'Visit 5 spaza shops'));
        $this->actingAs($this->mentor)->post("/teams/solarcool/workspace/plan/draft/{$draft->id}", ['decision' => 'use', 'keep' => [1]]);
        $this->assertSame(['Find a shop to stock it'], PlanMilestone::pluck('title')->all());
        $this->assertSame(AiInteraction::APPROVED, $draft->fresh()?->status);
    }

    public function test_an_unreadable_ai_draft_is_dropped_with_a_clear_message(): void
    {
        $this->actingAs($this->lead)->post('/teams/solarcool/workspace/plan/draft')->assertSessionHasErrors('draft');
        $this->assertSame(AiInteraction::DISCARDED, AiInteraction::where('purpose', 'plan_draft')->value('status'));
    }

    public function test_the_weekly_check_in_is_asked_on_the_plan_tab_and_the_mentor_sees_it(): void
    {
        $this->actingAs($this->lead)->post('/teams/solarcool/workspace/updates', ['wins' => 'Built the first unit'])->assertSessionHasNoErrors();
        $this->actingAs($this->lead)->get('/teams/solarcool/workspace/plan')->assertInertia(fn (Assert $p) => $p->where('checkIn', null));
        $this->actingAs($this->mentor)->get('/teams/solarcool/workspace/plan')->assertInertia(fn (Assert $p) => $p->where('checkIn.wins', 'Built the first unit'));
    }
}
