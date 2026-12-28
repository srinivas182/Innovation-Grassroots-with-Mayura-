<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MoneyRequest;
use App\Modules\Mentorship\Models\PlanMilestone;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Mentorship\Models\TeamPlan;
use App\Modules\Mentorship\Models\WorkspaceFeedback;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

/** S53 Minutes of 28 Dec: goal discussions, downloads of the agreement, plan and everything, and the full session history. */
class MinutesDec28Test extends TestCase
{
    use RefreshDatabase;

    private User $lead;

    private User $mentor;

    private Team $team;

    private Mentorship $m;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        $this->lead = User::factory()->create(['name' => 'Thandi']);
        $this->mentor = User::factory()->create(['name' => 'Sipho']);
        $this->mentor->assignRole('mentor');
        $this->team = Team::create(['name' => 'SolarCool', 'slug' => 'solarcool', 'created_by' => $this->lead->id, 'invite_code' => 'SOLAR1']);
        $this->team->members()->attach($this->lead->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->m = Mentorship::create(['team_id' => $this->team->id, 'mentor_id' => $this->mentor->id, 'started_at' => now()->subMonths(2), 'status' => 'active']);
    }

    private function meeting(string $at, string $status): Meeting
    {
        return Meeting::create(['team_id' => $this->team->id, 'mentorship_id' => $this->m->id, 'booked_by' => $this->lead->id, 'starts_at' => $at, 'minutes' => 60,
            'join_url' => 'https://meet.jit.si/x', 'provider' => 'jitsi', 'status' => $status]);
    }

    public function test_each_goal_has_a_discussion_both_sides_take_part_in(): void
    {
        $goal = TeamGoal::create(['team_id' => $this->team->id, 'title' => 'Sell 20 coolers', 'metric' => 'units', 'target' => 20, 'current' => 5, 'due_on' => '2027-06-30']);

        $this->actingAs($this->lead)->post('/teams/solarcool/workspace/feedback', ['team_goal_id' => $goal->id, 'body' => 'Stuck on finding buyers.'])
            ->assertSessionHas('status', 'Comment sent.');
        $this->actingAs($this->mentor)->post('/teams/solarcool/workspace/feedback', ['team_goal_id' => $goal->id, 'body' => 'Try the Saturday market.']);
        $this->assertSame(2, WorkspaceFeedback::where('team_goal_id', $goal->id)->count());
        // The mentor is told about the team's comment, not only team members.
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->mentor->id, 'title' => 'New comment on a goal from Thandi']);

        $this->actingAs($this->lead)->get('/teams/solarcool/workspace')->assertInertia(fn (Assert $p) => $p->component('workspace/overview')
            ->where('goals.0.discussion.0.body', 'Stuck on finding buyers.')->where('goals.0.discussion.0.mine', true)
            ->where('goals.0.discussion.1.author', 'Sipho')->where('goals.0.discussion.1.mentor', true));
    }

    public function test_the_agreement_and_plan_download_as_pdfs_and_everything_as_one_zip_without_bank_details(): void
    {
        PlanMilestone::create(['team_id' => $this->team->id, 'title' => 'First prototype', 'status' => 'done', 'position' => 1, 'due_on' => '2027-02-28',
            'team_signed_by' => $this->lead->id, 'team_signed_at' => now(), 'mentor_signed_by' => $this->mentor->id, 'mentor_signed_at' => now()]);
        TeamPlan::create(['team_id' => $this->team->id, 'team_signed_by' => $this->lead->id, 'team_signed_at' => now(), 'mentor_signed_by' => $this->mentor->id, 'mentor_signed_at' => now()]);
        $cancelled = $this->meeting('2027-03-01 16:00', 'scheduled');
        $this->actingAs($this->mentor)->post("/teams/solarcool/workspace/meetings/{$cancelled->id}/cancel", ['reason' => 'Load shedding']);
        $this->actingAs($this->lead)->post('/teams/solarcool/workspace/files', ['file' => UploadedFile::fake()->create('pitch.pdf', 20, 'application/pdf')]);
        $proof = UploadedFile::fake()->create('proof.pdf', 10, 'application/pdf')->store('mentor-money/proofs', ['disk' => 'documents']);
        $request = MoneyRequest::create(['team_id' => $this->team->id, 'mentor_id' => $this->mentor->id, 'requested_by' => $this->lead->id, 'category' => 'materials', 'amount' => 1500,
            'purpose' => 'Panels', 'payee' => 'team', 'bank_details' => ['bank' => 'FNB', 'holder' => 'Thandi', 'account' => '62000011122', 'branch' => '250655'],
            'status' => 'paid', 'proof_path' => $proof, 'paid_at' => now()]);

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get('/teams/solarcool/workspace/record/everything.zip')->assertForbidden();

        $agreement = $this->actingAs($this->lead)->get('/teams/solarcool/workspace/record/agreement.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $agreement->getContent());
        $plan = $this->actingAs($this->mentor)->get('/teams/solarcool/workspace/record/plan.pdf')->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $plan->getContent());

        $zip = $this->actingAs($this->lead)->get('/teams/solarcool/workspace/record/everything.zip')->assertOk();
        $path = $zip->baseResponse->getFile()->getPathname();
        $archive = new ZipArchive;
        $this->assertTrue($archive->open($path));
        $names = [];
        $all = '';
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $names[] = (string) $archive->getNameIndex($i);
            $all .= (string) $archive->getFromIndex($i);
        }
        $archive->close();
        $this->assertContains('01 Project Agreement.pdf', $names);
        $this->assertContains('02 Project Plan.pdf', $names);
        $this->assertContains('Files/pitch.pdf', $names);
        $this->assertContains('Money/Request '.$request->id.' proof of payment.pdf', $names);
        $this->assertStringContainsString('Load shedding', $all);
        $this->assertStringNotContainsString('62000011122', $all);
    }

    public function test_session_history_shows_completed_cancelled_and_not_marked_done_with_who_cancelled_and_why(): void
    {
        $this->meeting('2026-11-02 16:00', 'completed'); // older than 30 days: still listed
        $this->meeting('2027-03-10 16:00', 'scheduled'); // passed, not marked done
        $soon = $this->meeting('2027-03-20 16:00', 'scheduled');
        $this->actingAs($this->lead)->post("/teams/solarcool/workspace/meetings/{$soon->id}/cancel", ['reason' => 'Exams this week'])
            ->assertSessionHas('status', 'Session cancelled. Everyone was told.');
        $this->assertSame($this->lead->id, $soon->fresh()?->cancelled_by);

        $this->actingAs($this->lead)->get('/teams/solarcool/workspace/meetings')->assertInertia(fn (Assert $p) => $p->component('workspace/meetings')
            ->has('upcoming', 0)->has('past', 3)
            ->where('past.0.outcome', 'cancelled')->where('past.0.cancelledBy', 'Thandi')->where('past.0.cancelReason', 'Exams this week')
            ->where('past.1.outcome', 'not_marked')->where('past.2.outcome', 'completed'));

        $this->actingAs($this->mentor)->get('/mentor/sessions')->assertInertia(fn (Assert $p) => $p->component('mentorship/sessions')
            ->has('recent', 3)->where('recent.2.outcome', 'completed')->where('recent.0.cancelReason', 'Exams this week'));
    }
}
