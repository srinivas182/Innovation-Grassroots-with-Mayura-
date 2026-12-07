<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Identity\Support\Consents;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorOutcome;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Mentorship\Models\WorkspaceFeedback;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Models\ConflictDeclaration;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\FoundationTrackSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class GoalsAndApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;

    private User $mentor;

    private Team $team;

    private Venture $venture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, FoundationTrackSeeder::class]);
        $this->travelTo(Carbon::parse('2027-02-01 09:00'));
        $this->lead = User::factory()->create();
        $this->lead->assignRole('student');
        $this->mentor = User::factory()->create(['verified_at' => now()]);
        $this->mentor->assignRole('mentor');
        $this->team = Team::create(['name' => 'SolarCool', 'slug' => 'solarcool', 'created_by' => $this->lead->id, 'invite_code' => 'SOLAR1', 'stage' => 'pilot']);
        $this->team->members()->attach($this->lead->id, ['role' => 'lead', 'joined_at' => now()]);
        Mentorship::create(['team_id' => $this->team->id, 'mentor_id' => $this->mentor->id, 'started_at' => now()]);
        $this->venture = Venture::create(['team_id' => $this->team->id, 'created_by' => $this->lead->id, 'kind' => 'team_project', 'name' => 'SolarCool Rooms', 'slug' => 'solarcool-rooms', 'stage' => 'pilot', 'status' => 'draft']);
        Pitch::create(['venture_id' => $this->venture->id, 'status' => 'ready', 'problem' => 'Farmers lose produce.']);
    }

    public function test_three_active_goals_per_quarter_and_early_warnings(): void
    {
        foreach (['A', 'B', 'C'] as $t) {
            $this->actingAs($this->lead)->post(route('mentorship.teams.goals.store', $this->team), ['title' => $t, 'metric' => 'customers', 'target' => 10, 'due_on' => '2027-03-20'])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->lead)->post(route('mentorship.teams.goals.store', $this->team), ['title' => 'D', 'metric' => 'jobs', 'target' => 2, 'due_on' => '2027-03-25'])->assertSessionHasErrors('title');
        $this->actingAs($this->lead)->post(route('mentorship.teams.goals.store', $this->team), ['title' => 'Next quarter', 'metric' => 'jobs', 'target' => 2, 'due_on' => '2027-05-15'])->assertSessionHasNoErrors();

        // Ten days in, 1 of 10: at this pace about 4.8 by the due date (47 days left).
        $this->travel(10)->days();
        $goal = TeamGoal::where('title', 'A')->firstOrFail();
        $goal->update(['current' => 1]);
        $projection = $goal->fresh()->projection();
        $this->assertFalse($projection['willMeet']);
        $this->assertSame('amber', $goal->fresh()->light());

        $this->actingAs($this->mentor)->get(route('mentorship.dashboard'))->assertInertia(fn ($p) => $p->where('goals.total', 4)->where('goals.attention.0.title', 'A'));
        $this->actingAs($this->lead)->get('/admin/goals')->assertForbidden();
        $staff = User::factory()->create();
        $staff->assignRole('moderator');
        $this->actingAs($staff)->get('/admin/goals')->assertInertia(fn ($p) => $p->component('admin/goals')->where('platform.total', 4));
    }

    public function test_mentor_ai_suggestion_is_edited_then_shared_as_feedback(): void
    {
        $goal = $this->team->goals()->create(['title' => '10 paying farmers', 'metric' => 'customers', 'target' => 10, 'current' => 0, 'due_on' => '2027-02-10']);
        $this->travel(5)->days();
        $this->actingAs($this->lead)->post(route('mentorship.workspace.goals.suggest', [$this->team, $goal]))->assertForbidden();
        $this->actingAs($this->mentor)->post(route('mentorship.workspace.goals.suggest', [$this->team, $goal]))->assertSessionHasNoErrors();
        $draft = AiInteraction::where('purpose', 'goal_suggestion')->firstOrFail();
        $this->actingAs($this->lead)->get(route('mentorship.workspace.overview', $this->team))->assertInertia(fn ($p) => $p->where('goals.0.suggestion', null));

        $this->actingAs($this->mentor)->post(route('mentorship.workspace.goals.share', [$this->team, $goal, $draft]), ['decision' => 'share', 'text' => 'Visit the Thohoyandou market on Saturday.']);
        $this->assertSame('Visit the Thohoyandou market on Saturday.', WorkspaceFeedback::where('team_goal_id', $goal->id)->value('body'));
        $this->assertTrue(UserNotification::where('user_id', $this->lead->id)->where('title', 'like', 'Next steps%')->exists());
    }

    public function test_readiness_gaps_ai_is_for_the_founders_only(): void
    {
        $this->actingAs($this->lead)->post(route('ventures.pitch.gaps', $this->venture))->assertSessionHasNoErrors();
        $this->actingAs($this->lead)->get(route('ventures.pitch.edit', $this->venture))->assertInertia(fn ($p) => $p->where('gaps.output', fn ($o) => str_starts_with($o, 'Draft:')));
        $this->actingAs($this->mentor)->post(route('ventures.pitch.gaps', $this->venture))->assertForbidden();
        $draft = AiInteraction::where('purpose', 'readiness_gaps')->firstOrFail();
        $this->actingAs($this->lead)->delete(route('ventures.pitch.gaps.dismiss', [$this->venture, $draft]));
        $this->actingAs($this->lead)->get(route('ventures.pitch.edit', $this->venture))->assertInertia(fn ($p) => $p->where('gaps', null));
    }

    public function test_without_mentor_approval_a_team_cannot_submit_and_conflicts_block_approval(): void
    {
        $this->actingAs($this->lead)->post(route('ventures.review.submit', $this->venture))->assertSessionHasErrors('submit');
        $this->actingAs($this->lead)->get(route('ventures.review', $this->venture))->assertInertia(fn ($p) => $p->where('blocker', 'Your mentor must approve the pitch before you submit it.'));

        $this->actingAs($this->lead)->post(route('ventures.approval.request', $this->venture))->assertSessionHas('status', 'approval-requested');
        $this->assertTrue(UserNotification::where('user_id', $this->mentor->id)->where('title', 'like', '%asks you to approve%')->exists());

        $this->actingAs($this->lead)->post(route('ventures.approval.approve', $this->venture), ['no_conflict' => true, 'note' => str_repeat('x', 50)])->assertForbidden();
        $this->actingAs($this->mentor)->post(route('ventures.approval.approve', $this->venture), ['note' => str_repeat('x', 50)])->assertSessionHasErrors('no_conflict');
        $this->actingAs($this->mentor)->post(route('ventures.approval.approve', $this->venture), ['no_conflict' => true, 'note' => 'Good team.'])->assertSessionHasErrors('note');

        $declaration = ConflictDeclaration::create(['user_id' => $this->mentor->id, 'subject_type' => 'venture', 'subject_id' => $this->venture->id, 'subject_label' => 'SolarCool Rooms', 'relationship' => 'financial']);
        $note = 'I have mentored this team for three months. They ran a pilot with 12 farmers and know their costs.';
        $this->actingAs($this->mentor)->post(route('ventures.approval.approve', $this->venture), ['no_conflict' => true, 'note' => $note])->assertSessionHasErrors('no_conflict');
        $declaration->update(['withdrawn_at' => now()]);

        $this->actingAs($this->mentor)->post(route('ventures.approval.approve', $this->venture), ['no_conflict' => true, 'note' => $note])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_events', ['action' => 'pitch.mentor_approved']);
        $this->actingAs($this->lead)->post(route('ventures.review.submit', $this->venture))->assertSessionHasNoErrors();
        $this->actingAs($this->lead)->get(route('ventures.preview', $this->venture))->assertInertia(fn ($p) => $p->where('listing.mentorship.approvalNote', $note));
    }

    public function test_public_portfolio_shows_verified_and_reported_results_separately(): void
    {
        Consents::set($this->mentor, Consents::conductPurpose('mentor'), true);
        MentorApplication::create(['user_id' => $this->mentor->id, 'status' => 'approved', 'motivation' => 'x', 'experience' => 'x', 'years_experience' => 10,
            'expertise' => ['x'], 'sectors' => ['agriculture'], 'background_check_consent_at' => now(), 'background_check' => 'passed', 'submitted_at' => now()]);
        app(IssueCertificate::class)->handle($this->mentor, Course::where('slug', 'mentor-onboarding')->firstOrFail());
        $profile = MentorProfile::create(['user_id' => $this->mentor->id, 'headline' => 'Agri mentor', 'bio' => str_repeat('Mentor. ', 12), 'capacity' => 2,
            'availability' => ['tue' => ['evening']], 'languages' => ['English'], 'sectors' => ['agriculture']]);
        Pitch::firstOrFail()->update(['mentor_approved_by' => $this->mentor->id, 'mentor_approved_at' => now()]);

        $this->actingAs($this->mentor)->post(route('mentorship.outcomes.store'), ['title' => 'Helped a team win a provincial award', 'year' => 2025])->assertSessionHasNoErrors();
        $outcome = MentorOutcome::firstOrFail();
        $this->actingAs($this->lead)->delete(route('mentorship.outcomes.destroy', $outcome))->assertForbidden();
        auth()->logout();

        $this->get('/mentors/'.$profile->id)->assertOk()->assertSee('"@type":"Person"', false)->assertInertia(fn ($p) => $p->component('mentorship/portfolio')
            ->where('signedIn', false)->where('outcomes.pitchesApproved', 1)->where('outcomes.teamsMentored', 1)->where('reported.0.title', 'Helped a team win a provincial award'));
    }
}
