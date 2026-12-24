<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Identity\Support\Consents;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Achievements\Achievement;
use App\Modules\Platform\Messaging\MessagingRules;
use App\Modules\Platform\Models\UserNotification;
use Database\Seeders\FoundationTrackSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MatchingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, FoundationTrackSeeder::class]);
        Storage::fake('documents');
    }

    /** A fully vetted, listed mentor. */
    private function mentor(int $capacity = 2, array $profile = []): MentorProfile
    {
        $user = User::factory()->create(['verified_at' => now()]);
        $user->assignRole('mentor');
        Consents::set($user, Consents::conductPurpose('mentor'), true);
        MentorApplication::create([
            'user_id' => $user->id, 'status' => 'approved', 'motivation' => 'x', 'experience' => 'x', 'years_experience' => 10,
            'expertise' => ['x'], 'sectors' => ['agriculture'], 'background_check_consent_at' => now(), 'background_check' => 'passed', 'submitted_at' => now(),
        ]);
        app(IssueCertificate::class)->handle($user, Course::where('slug', 'mentor-onboarding')->firstOrFail());

        return MentorProfile::create($profile + [
            'user_id' => $user->id, 'bio' => str_repeat('Experienced mentor. ', 6), 'capacity' => $capacity,
            'availability' => ['tue' => ['evening']], 'languages' => ['English', 'isiZulu'], 'sectors' => ['agriculture'],
            'stages' => ['prototype'], 'province' => 'limpopo',
        ]);
    }

    private function student(bool $certified = true): User
    {
        $user = User::factory()->create();
        $user->assignRole('student');
        if ($certified) {
            app(IssueCertificate::class)->handle($user, Course::where('track', 'foundation')->firstOrFail());
        }

        return $user;
    }

    private function team(User $lead, array $attributes = []): Team
    {
        $this->actingAs($lead)->post(route('mentorship.teams.store'), $attributes + [
            'name' => 'SolarCool', 'sector' => 'agriculture', 'province' => 'limpopo', 'stage' => 'prototype', 'languages' => ['isiZulu'],
        ])->assertSessionHasNoErrors();

        return Team::latest('id')->firstOrFail();
    }

    private function apply(User $lead, Team $team, MentorProfile $mentor): MentorshipRequest
    {
        $this->actingAs($lead)->post(route('mentorship.requests.store', [$team, $mentor]), ['pitch' => str_repeat('Farmers lose produce without cold storage. ', 3)])
            ->assertSessionHasNoErrors();

        return MentorshipRequest::latest('id')->firstOrFail();
    }

    public function test_team_is_created_with_a_lead_and_others_join_with_the_code(): void
    {
        $lead = $this->student();
        $team = $this->team($lead);

        $this->assertTrue($team->isLead($lead));
        $this->assertSame(6, strlen((string) $team->invite_code));

        $mate = $this->student(false);
        $this->actingAs($mate)->post(route('mentorship.teams.join'), ['code' => strtolower((string) $team->invite_code)])->assertRedirect(route('mentorship.teams.show', $team));
        $this->assertTrue($team->isMember($mate));
        $this->assertSame(1, UserNotification::where('user_id', $lead->id)->count());

        $this->actingAs($this->student(false))->post(route('mentorship.teams.join'), ['code' => 'NOPE00'])->assertSessionHasErrors('code');
        $this->actingAs($this->student(false))->get(route('mentorship.teams.show', $team))->assertForbidden();
    }

    public function test_directory_shows_match_scores_with_reasons_and_accepting_status(): void
    {
        $good = $this->mentor();
        $full = $this->mentor(1, ['sectors' => ['retail'], 'province' => 'gauteng', 'languages' => ['Afrikaans'], 'stages' => ['raise']]);
        Mentorship::create(['team_id' => Team::create(['name' => 'X', 'slug' => 'x', 'created_by' => $full->user_id])->id, 'mentor_id' => $full->user_id, 'started_at' => now()]);

        $lead = $this->student();
        $team = $this->team($lead);

        $this->actingAs($lead)->get('/mentors?team='.$team->slug)->assertOk()
            ->assertInertia(fn ($p) => $p->component('mentorship/directory')
                ->where('mentors.0.id', $good->id)->where('mentors.0.match.score', 100)->where('mentors.0.accepting', true)
                ->where('mentors.0.match.reasons', fn ($r) => in_array('Knows your sector', collect($r)->all(), true))
                ->where('mentors.1.accepting', false)->where('mentors.1.match.score', 0));
    }

    public function test_apply_without_a_certificate_and_three_open_applications_at_most(): void
    {
        $mentors = [$this->mentor(), $this->mentor(), $this->mentor(), $this->mentor()];

        // S25 Part C The Foundation certificate no longer blocks applying; the mentor sees it is missing.
        $uncertified = $this->student(false);
        $team = $this->team($uncertified);
        $this->actingAs($uncertified)->post(route('mentorship.requests.store', [$team, $mentors[0]]), ['pitch' => str_repeat('x', 100)])->assertSessionHasNoErrors();
        $sent = MentorshipRequest::where('team_id', $team->id)->firstOrFail();
        $this->actingAs(User::findOrFail($mentors[0]->user_id))->get('/mentor/inbox/'.$sent->id)->assertInertia(fn ($p) => $p->where('team.foundation', false));
        $sent->update(['status' => 'withdrawn']);

        $lead = $this->student();
        $team = $this->team($lead, ['name' => 'Second']);
        foreach (array_slice($mentors, 0, 3) as $m) {
            $this->apply($lead, $team, $m);
        }
        $this->actingAs($lead)->post(route('mentorship.requests.store', [$team, $mentors[3]]), ['pitch' => str_repeat('x', 100)])->assertSessionHasErrors('apply');

        $request = MentorshipRequest::where('team_id', $team->id)->oldest('id')->firstOrFail();
        $this->assertSame(100, $request->match_score);
        $this->assertTrue($request->expires_at->isSameDay(now()->addDays(7)));
        $this->assertSame(2, UserNotification::where('user_id', $mentors[0]->user_id)->where('urgent', true)->count());
    }

    public function test_accepting_one_mentor_withdraws_other_applications_and_links_the_team(): void
    {
        [$m1, $m2] = [$this->mentor(), $this->mentor()];
        $lead = $this->student();
        $team = $this->team($lead);
        $r1 = $this->apply($lead, $team, $m1);
        $r2 = $this->apply($lead, $team, $m2);

        $mentorUser = User::findOrFail($m1->user_id);
        $this->actingAs($mentorUser)->get(route('mentorship.inbox'))->assertInertia(fn ($p) => $p->has('requests', 1));
        $this->actingAs($mentorUser)->get(route('mentorship.inbox.show', $r1))->assertOk();
        $this->actingAs($mentorUser)->post(route('mentorship.inbox.decide', $r1), ['decision' => 'accept'])->assertRedirect(route('mentorship.inbox'));

        $this->assertSame('accepted', $r1->fresh()->status);
        $this->assertSame('withdrawn', $r2->fresh()->status);
        $this->assertSame($m1->user_id, $team->activeMentorship()?->mentor_id);
        $this->assertTrue(MessagingRules::shareWork($mentorUser, $lead), 'Mentor and team can now message each other.');

        $this->actingAs($mentorUser)->get(route('mentorship.dashboard'))->assertInertia(fn ($p) => $p->where('active', 1)->has('teams', 1));
        $this->actingAs(User::findOrFail($m2->user_id))->get(route('mentorship.inbox.show', $r1))->assertForbidden();

        // S47 Acceptance certificates for the team and the mentor, and the acceptance document.
        $this->assertSame(2, Achievement::where('type', 'mentorship_accepted')->count());
        $this->assertNotNull($team->activeMentorship()?->acceptance_document_id);
        $this->actingAs($lead)->get('/teams/'.$team->slug.'/workspace/record')->assertInertia(fn ($p) => $p->where('certificates.0.label', 'Mentorship accepted')
            // Issues 24 Dec: the learner's own certificate comes first, in their name; the mentor's is marked as not theirs.
            ->where('certificates.0.mine', true)->where('certificates.0.holder', $lead->name)->where('certificates.1.mine', false)
            ->where('acceptance', '/teams/'.$team->slug.'/workspace/record/acceptance'));
        $pdf = $this->actingAs($lead)->get('/teams/'.$team->slug.'/workspace/record/acceptance');
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->streamedContent());
    }

    public function test_mentor_cannot_exceed_capacity_and_can_waitlist(): void
    {
        $mentor = $this->mentor(1);
        $mentorUser = User::findOrFail($mentor->user_id);
        [$a, $b, $c] = [$this->student(), $this->student(), $this->student()];
        $ra = $this->apply($a, $this->team($a, ['name' => 'A']), $mentor);
        $rb = $this->apply($b, $this->team($b, ['name' => 'B']), $mentor);
        $rc = $this->apply($c, $this->team($c, ['name' => 'C']), $mentor);

        $this->actingAs($mentorUser)->post(route('mentorship.inbox.decide', $ra), ['decision' => 'accept']);
        $this->actingAs($mentorUser)->post(route('mentorship.inbox.decide', $rb), ['decision' => 'accept'])->assertSessionHasErrors('decision');

        $this->actingAs($mentorUser)->post(route('mentorship.inbox.decide', $rb), ['decision' => 'waitlist']);
        $this->actingAs($mentorUser)->post(route('mentorship.inbox.decide', $rc), ['decision' => 'waitlist']);
        $this->assertSame(1, $rb->fresh()->waitlistPosition());
        $this->assertSame(2, $rc->fresh()->waitlistPosition());
        $this->assertSame(1, Mentorship::where('mentor_id', $mentorUser->id)->count());
    }

    public function test_decline_needs_a_reason_and_note_and_questions_can_be_answered(): void
    {
        $mentor = $this->mentor();
        $mentorUser = User::findOrFail($mentor->user_id);
        $lead = $this->student();
        $team = $this->team($lead);
        $request = $this->apply($lead, $team, $mentor);

        $this->actingAs($mentorUser)->post(route('mentorship.inbox.decide', $request), ['decision' => 'decline'])->assertSessionHasErrors(['reason', 'note']);
        $this->actingAs($mentorUser)->post(route('mentorship.inbox.decide', $request), ['decision' => 'question', 'note' => 'Who are your first customers?']);
        $this->assertSame('question', $request->fresh()->status);

        $this->actingAs($lead)->post(route('mentorship.requests.answer', $request), ['answer' => 'Three spaza shops in Tzaneen.']);
        $this->assertSame('open', $request->fresh()->status);

        $this->actingAs($mentorUser)->post(route('mentorship.inbox.decide', $request), ['decision' => 'decline', 'reason' => 'needs_detail', 'note' => 'Show your pricing first.']);
        $this->actingAs($lead)->get(route('mentorship.teams.show', $team))
            ->assertInertia(fn ($p) => $p->where('requests.0.status', 'declined')->where('requests.0.declineNote', 'Show your pricing first.'));
    }

    public function test_applications_lapse_after_seven_days_without_a_reply(): void
    {
        $mentor = $this->mentor();
        $lead = $this->student();
        $request = $this->apply($lead, $this->team($lead), $mentor);

        $this->travel(8)->days();
        $this->artisan('mentorship:lapse-requests')->expectsOutput('Lapsed 1 applications.');

        $this->assertSame('lapsed', $request->fresh()->status);
        $this->assertSame(1, UserNotification::where('user_id', $lead->id)->where('title', 'like', '%did not reply%')->count());
        $this->artisan('schedule:list')->expectsOutputToContain('mentorship:lapse-requests');
    }

    public function test_portfolio_shows_real_outcomes_only(): void
    {
        $mentor = $this->mentor();
        $lead = $this->student();
        $request = $this->apply($lead, $this->team($lead), $mentor);
        $this->actingAs(User::findOrFail($mentor->user_id))->post(route('mentorship.inbox.decide', $request), ['decision' => 'accept']);

        $this->actingAs($lead)->get(route('mentorship.portfolio', $mentor))->assertOk()
            ->assertInertia(fn ($p) => $p->component('mentorship/portfolio')->where('outcomes.teamsMentored', 1)->where('outcomes.funded', 0));
    }
}
