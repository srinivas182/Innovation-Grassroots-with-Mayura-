<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Support\EsdReport;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorRating;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\OrganisationMentor;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Models\UserNotification;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** S19.3 Support organisations' mentor communities: invitations, codes, per-mentor performance, alerts, ratings and ESD. */
class OrganisationMentorsTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $organisation;

    private User $orgAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->orgAdmin = User::factory()->create();
        $this->orgAdmin->assignRole('organisation_admin');
        $this->organisation = Organisation::create(['name' => 'Tshwane Innovation Hub', 'slug' => 'tshwane-hub', 'type' => OrganisationType::Incubator, 'verified_at' => now()]);
        $this->organisation->members()->attach($this->orgAdmin->id, ['role' => 'admin']);
    }

    private function mentor(string $name, int $capacity = 2): User
    {
        $user = User::factory()->create(['name' => $name, 'email' => str($name)->slug().'@example.com']);
        $user->assignRole('mentor');
        MentorProfile::create(['user_id' => $user->id, 'capacity' => $capacity, 'sectors' => ['energy']]);

        return $user;
    }

    /** @return array{0: Team, 1: Mentorship, 2: User} */
    private function mentoring(User $mentor, ?\DateTimeInterface $lastSession): array
    {
        $member = User::factory()->create();
        $team = Team::create(['name' => 'Team '.$member->id, 'slug' => 'team-'.$member->id, 'created_by' => $member->id, 'invite_code' => 'C'.$member->id]);
        $team->members()->attach($member->id, ['role' => 'lead', 'joined_at' => now()]);
        $request = MentorshipRequest::create(['team_id' => $team->id, 'mentor_id' => $mentor->id, 'submitted_by' => $member->id, 'status' => 'accepted', 'pitch' => 'x',
            'submitted_at' => now()->subDays(10), 'expires_at' => now(), 'responded_at' => now()->subDays(10)->addHours(30)]);
        $mentorship = Mentorship::create(['team_id' => $team->id, 'mentor_id' => $mentor->id, 'mentorship_request_id' => $request->id, 'status' => 'active', 'started_at' => now()->subMonths(2)]);
        if ($lastSession !== null) {
            Meeting::create(['team_id' => $team->id, 'mentorship_id' => $mentorship->id, 'booked_by' => $member->id, 'starts_at' => $lastSession, 'minutes' => 60,
                'join_url' => 'https://meet.jit.si/x', 'provider' => 'jitsi', 'status' => 'completed']);
        }

        return [$team, $mentorship, $member];
    }

    public function test_mentors_join_by_invitation_or_code_and_keep_one_home_organisation(): void
    {
        $thandi = $this->mentor('Thandi Nkosi');
        $this->actingAs($this->orgAdmin)->post(route('mentorship.organisation.mentors.invite', $this->organisation), ['email' => 'nobody@example.com'])->assertSessionHasErrors('email');
        $this->actingAs($this->orgAdmin)->post(route('mentorship.organisation.mentors.invite', $this->organisation), ['email' => 'thandi-nkosi@example.com'])->assertSessionHasNoErrors();
        $this->assertTrue(UserNotification::where('user_id', $thandi->id)->where('title', 'like', '%invited you%')->exists());
        $this->actingAs(User::factory()->create())->get(route('mentorship.organisation.mentors', $this->organisation))->assertForbidden();

        $membership = OrganisationMentor::firstOrFail();
        $this->actingAs($thandi)->post(route('mentorship.organisations.respond', $membership), ['action' => 'accept'])->assertSessionHasNoErrors();
        $this->assertSame($this->organisation->id, MentorProfile::where('user_id', $thandi->id)->value('home_organisation_id'));

        // A second organisation by code: she joins, but her home stays until she changes it.
        $other = Organisation::create(['name' => 'Durban Makers', 'slug' => 'durban-makers', 'type' => OrganisationType::Incubator, 'verified_at' => now(), 'mentor_code' => 'DBNMAKER']);
        $this->actingAs($thandi)->post(route('mentorship.organisations.join'), ['code' => 'WRONG'])->assertSessionHasErrors('code');
        $this->actingAs($thandi)->post(route('mentorship.organisations.join'), ['code' => 'dbnmaker'])->assertSessionHasNoErrors();
        $this->assertSame($this->organisation->id, MentorProfile::where('user_id', $thandi->id)->value('home_organisation_id'));
        $second = OrganisationMentor::where('organisation_id', $other->id)->firstOrFail();
        $this->actingAs($thandi)->post(route('mentorship.organisations.respond', $second), ['action' => 'home']);
        $this->assertSame($other->id, MentorProfile::where('user_id', $thandi->id)->value('home_organisation_id'));
        $this->actingAs($thandi)->post(route('mentorship.organisations.respond', $second), ['action' => 'leave']);
        $this->assertNull(MentorProfile::where('user_id', $thandi->id)->value('home_organisation_id'));

        // The organisation can make a code; someone who is not a mentor cannot join with it.
        $this->actingAs($this->orgAdmin)->post(route('mentorship.organisation.mentors.code', $this->organisation));
        $code = (string) $this->organisation->fresh()?->mentor_code;
        $this->assertSame(8, strlen($code));
        $this->actingAs(User::factory()->create())->post(route('mentorship.organisations.join'), ['code' => $code])->assertForbidden();
    }

    public function test_the_dashboard_shows_load_activity_ratings_and_alerts_and_admins_hear_on_mondays(): void
    {
        $busy = $this->mentor('Sipho Busy', 1);
        $quiet = $this->mentor('Zanele Quiet', 3);
        foreach ([$busy, $quiet] as $m) {
            OrganisationMentor::create(['organisation_id' => $this->organisation->id, 'mentor_id' => $m->id, 'status' => 'active', 'joined_at' => now()]);
        }
        [$team1, , $member] = $this->mentoring($busy, now()->subDays(3));
        $this->mentoring($busy, now()->subDays(5));
        $this->mentoring($quiet, now()->subDays(40));

        // A team member rates their mentoring; a second rating within a month replaces the first.
        $this->actingAs($member)->post(route('mentorship.rating', $team1), ['score' => 6])->assertSessionHasErrors('score');
        $this->actingAs($member)->post(route('mentorship.rating', $team1), ['score' => 3])->assertSessionHasNoErrors();
        $this->actingAs($member)->post(route('mentorship.rating', $team1), ['score' => 5]);
        $this->assertSame(1, MentorRating::count());
        $this->actingAs(User::factory()->create())->post(route('mentorship.rating', $team1), ['score' => 1])->assertForbidden();

        $this->actingAs($this->orgAdmin)->get(route('mentorship.organisation.mentors', $this->organisation))->assertOk()
            ->assertInertia(fn ($p) => $p->component('organisations/mentors')
                ->where('mentors.0.name', 'Sipho Busy')->where('mentors.0.activeTeams', 2)->where('mentors.0.capacity', 1)->where('mentors.0.sessions30', 2)
                ->where('mentors.0.replyHours', 30)->where('mentors.0.rating', 5)->where('mentors.0.alerts.0', 'Over capacity: 2 teams for 1')
                ->where('mentors.1.alerts.0', 'No session in 21 days'));

        $this->artisan('organisations:mentor-alerts')->expectsOutputToContain('Sent 1 alerts')->assertSuccessful();
        $this->assertTrue(UserNotification::where('user_id', $this->orgAdmin->id)->where('title', '2 of your mentors need attention')->exists());

        // The ESD report counts their mentoring hours.
        [$from, $to] = EsdReport::range((int) now()->year, (int) now()->month);
        $mentoring = EsdReport::build($this->organisation, $from, $to)['mentoring'];
        $this->assertSame(['mentors' => 2, 'teams' => 3], ['mentors' => $mentoring['mentors'], 'teams' => $mentoring['teams']]);
    }
}
