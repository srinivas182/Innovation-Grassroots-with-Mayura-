<?php

namespace Tests\Feature\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Programme;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Identity\Support\Consents;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use Database\Seeders\FoundationTrackSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrganisationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, FoundationTrackSeeder::class]);
    }

    private function user(string $role = 'student'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function register(User $user, array $overrides = []): Organisation
    {
        $this->actingAs($user)->post(route('ecosystem.organisations.store'), $overrides + [
            'name' => 'Limpopo Youth Hub', 'type' => 'incubator', 'registration_number' => '2019/123456/07',
            'province' => 'limpopo', 'licence' => 'starter', 'tagline' => 'Building rural founders',
        ])->assertSessionHasNoErrors();

        return Organisation::latest('id')->firstOrFail();
    }

    private function cohort(Organisation $organisation, User $admin): Cohort
    {
        $this->actingAs($admin)->post(route('ecosystem.programmes.store', $organisation), ['name' => 'Bootcamp', 'published' => true])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('ecosystem.cohorts.store', Programme::latest('id')->firstOrFail()), ['name' => '2027 intake', 'starts_on' => '2027-02-01']);

        return Cohort::latest('id')->firstOrFail();
    }

    private function mentor(): MentorProfile
    {
        $user = User::factory()->create(['verified_at' => now()]);
        $user->assignRole('mentor');
        Consents::set($user, Consents::conductPurpose('mentor'), true);
        MentorApplication::create([
            'user_id' => $user->id, 'status' => 'approved', 'motivation' => 'x', 'experience' => 'x', 'years_experience' => 10,
            'expertise' => ['x'], 'sectors' => ['agriculture'], 'background_check_consent_at' => now(), 'background_check' => 'passed', 'submitted_at' => now(),
        ]);
        app(IssueCertificate::class)->handle($user, Course::where('slug', 'mentor-onboarding')->firstOrFail());

        return MentorProfile::create([
            'user_id' => $user->id, 'bio' => str_repeat('Experienced mentor. ', 6), 'capacity' => 1,
            'availability' => ['tue' => ['evening']], 'languages' => ['English'], 'sectors' => ['agriculture'], 'province' => 'limpopo',
        ]);
    }

    public function test_registration_needs_a_valid_cipc_or_npo_number_and_makes_the_person_an_admin(): void
    {
        Storage::fake('public');
        $user = $this->user();
        $staff = $this->user('moderator');

        $this->actingAs($user)->post(route('ecosystem.organisations.store'), ['name' => 'X', 'type' => 'ngo', 'registration_number' => '12345', 'licence' => 'starter'])
            ->assertSessionHasErrors('registration_number');

        $organisation = $this->register($user, ['type' => 'ngo', 'registration_number' => '123-456 NPO', 'logo' => UploadedFile::fake()->image('logo.png')]);

        $this->assertTrue($organisation->isAdmin($user));
        $this->assertTrue($user->fresh()->hasRole('organisation_admin'));
        $this->assertSame('pending_payment', $organisation->licence_status);
        Storage::disk('public')->assertExists((string) $organisation->logo_path);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $staff->id]);
        $this->actingAs($this->user())->get(route('ecosystem.organisations.dashboard', $organisation))->assertForbidden();
    }

    public function test_branded_page_is_public_only_after_staff_verify(): void
    {
        $admin = $this->user();
        $organisation = $this->register($admin);
        $this->actingAs($admin)->post(route('ecosystem.programmes.store', $organisation), ['name' => 'Bootcamp', 'published' => true]);
        auth()->logout();

        $this->get('/o/'.$organisation->slug)->assertNotFound();

        $this->actingAs($this->user('student'))->post(route('ecosystem.admin.organisations.verify', $organisation))->assertForbidden();
        $this->actingAs($this->user('moderator'))->post(route('ecosystem.admin.organisations.verify', $organisation))->assertRedirect();
        auth()->logout();

        $this->get('/o/'.$organisation->slug)->assertOk()
            ->assertSee('"@type":"Organization"', false)
            ->assertInertia(fn ($p) => $p->component('organisations/show')->where('organisation.verified', true)->where('organisation.province', 'Limpopo')->where('programmes.0.name', 'Bootcamp'));
        $this->assertDatabaseHas('audit_events', ['action' => 'organisation.verified']);
        $this->get('/sitemap.xml')->assertSee('/o/'.$organisation->slug, false);
    }

    public function test_starter_licence_limits_programmes_and_growth_price_comes_from_settings(): void
    {
        $admin = $this->user();
        $organisation = $this->register($admin);
        $this->actingAs($admin)->post(route('ecosystem.programmes.store', $organisation), ['name' => 'One'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('ecosystem.programmes.store', $organisation), ['name' => 'Two'])->assertSessionHasErrors('programme');

        SiteSettings::set('pricing', SiteSettings::get('pricing') + ['organisation_growth_yearly' => 60000]);
        $this->actingAs($admin)->get(route('ecosystem.organisations.dashboard', $organisation))
            ->assertInertia(fn ($p) => $p->where('licences.growth.price', 60000)->where('licences.starter.price', 24000)->where('licences.enterprise.price', null));
    }

    public function test_a_mobile_number_that_is_not_south_african_is_refused_with_a_reason(): void
    {
        $admin = $this->user();
        $cohort = $this->cohort($this->register($admin), $admin);
        // S68 Mohit 2 Jan: a number that is not a South African mobile number is refused with a reason, not skipped quietly.
        $this->actingAs($admin)->post(route('ecosystem.cohorts.participants', $cohort), ['name' => 'Atul Yadav', 'mobile' => '0824444444444444444'])
            ->assertSessionHasErrors(['mobile' => 'Enter a South African mobile number: 10 digits starting with 06, 07 or 08 (like 082 123 4567), or +27.']);
        $this->actingAs($admin)->post(route('ecosystem.cohorts.participants', $cohort), ['name' => 'Atul Yadav'])
            ->assertSessionHasErrors(['mobile' => 'Add a mobile number or an email address, so the person can be invited.']);
        $bad = "name,mobile,email\nAtul Yadav,0824444444444444444,\n";
        $this->actingAs($admin)->post(route('ecosystem.cohorts.participants', $cohort), ['csv' => UploadedFile::fake()->createWithContent('bad.csv', $bad)])
            ->assertSessionHas('status', 'Added 0 participants, skipped 1 (missing details or already added). Rows with a mobile number that is not South African: 2.');
    }

    public function test_participants_from_csv_invites_on_whatsapp_and_join_by_link(): void
    {
        $admin = $this->user();
        $cohort = $this->cohort($this->register($admin), $admin);
        $existing = $this->user();

        $csv = "name,mobile,email\nThandi Mokoena,082 123 4567,\nNo Contact,,\n{$existing->name},,{$existing->email}\n";
        $this->actingAs($admin)->post(route('ecosystem.cohorts.participants', $cohort), ['csv' => UploadedFile::fake()->createWithContent('people.csv', $csv)])
            ->assertSessionHas('status', 'Added 2 participants, skipped 1 (missing details or already added).');

        $this->assertSame('joined', $cohort->participants()->where('user_id', $existing->id)->value('status'));

        // The same invited person again, by mobile in another format or inside one CSV, is skipped rather than invited twice.
        $this->actingAs($admin)->post(route('ecosystem.cohorts.participants', $cohort), ['name' => 'Thandi Mokoena', 'mobile' => '+27 82 123 4567'])
            ->assertSessionHas('status', 'Added 0 participants, skipped 1 (missing details or already added).');
        $again = "name,mobile,email\nLwazi Dube,,lwazi@example.test\nLwazi D,,LWAZI@example.test\n";
        $this->actingAs($admin)->post(route('ecosystem.cohorts.participants', $cohort), ['csv' => UploadedFile::fake()->createWithContent('again.csv', $again)])
            ->assertSessionHas('status', 'Added 1 participant, skipped 1 (missing details or already added).');
        $cohort->participants()->where('email', 'lwazi@example.test')->delete();

        $this->actingAs($admin)->post(route('ecosystem.cohorts.invites', $cohort))->assertSessionHas('status', 'Sent 1 WhatsApp invitations.');
        /** @var FakeMessaging $whatsApp */
        $whatsApp = app(FakeMessaging::class);
        $this->assertCount(1, $whatsApp->sentTo('+27821234567'));

        $thandi = User::factory()->create(['mobile' => '+27821234567']);
        $this->actingAs($thandi)->get(route('ecosystem.cohorts.join', strtolower($cohort->invite_code)))->assertRedirect(route('mentorship.teams.index'));
        $this->assertSame('joined', $cohort->participants()->where('mobile', '+27821234567')->value('status'));
        $this->assertSame($thandi->id, $cohort->participants()->where('mobile', '+27821234567')->value('user_id'));
        $this->assertSame(2, $cohort->participants()->count());
    }

    public function test_admin_assigns_a_vetted_mentor_and_cohort_goals_roll_up_from_team_goals(): void
    {
        $admin = $this->user();
        $cohort = $this->cohort($this->register($admin), $admin);
        $lead = $this->user();
        $this->actingAs($lead)->get(route('ecosystem.cohorts.join', $cohort->invite_code));
        $this->actingAs($lead)->post(route('mentorship.teams.store'), ['name' => 'SolarCool', 'sector' => 'agriculture'])->assertSessionHasNoErrors();
        $team = Team::latest('id')->firstOrFail();

        $this->actingAs($admin)->get(route('ecosystem.cohorts.show', $cohort))->assertInertia(fn ($p) => $p->where('availableTeams.0.id', $team->id));
        $this->actingAs($admin)->post(route('ecosystem.cohorts.teams', $cohort), ['team_id' => $team->id]);

        $mentor = $this->mentor();
        $this->actingAs($admin)->post(route('ecosystem.cohorts.mentors', $cohort), ['team_id' => $team->id, 'mentor_id' => $mentor->user_id])->assertSessionHasNoErrors();
        $this->assertSame($mentor->user_id, $team->activeMentorship()?->mentor_id);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $lead->id]);

        // Mentor is now full (capacity 1).
        $other = Team::create(['name' => 'Other', 'slug' => 'other', 'invite_code' => 'ZZZZZZ', 'created_by' => $lead->id]);
        $cohort->teams()->attach($other->id);
        $this->actingAs($admin)->post(route('ecosystem.cohorts.mentors', $cohort), ['team_id' => $other->id, 'mentor_id' => $mentor->user_id])->assertSessionHasErrors('mentor_id');

        $this->actingAs($lead)->post(route('mentorship.teams.goals.store', $team), ['title' => 'Hire locals', 'metric' => 'jobs', 'target' => 5, 'current' => 2])->assertSessionHasNoErrors();
        $goal = TeamGoal::firstOrFail();
        $this->actingAs($this->user())->patch(route('mentorship.teams.goals.update', [$team, $goal]), ['current' => 9])->assertForbidden();
        $this->actingAs($mentor->user)->patch(route('mentorship.teams.goals.update', [$team, $goal]), ['current' => 4])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('ecosystem.cohorts.goals', $cohort), ['title' => '20 jobs', 'metric' => 'jobs', 'target' => 20]);
        $this->actingAs($admin)->get(route('ecosystem.cohorts.show', $cohort))->assertInertia(fn ($p) => $p
            ->where('goals.0.current', 4)->where('goals.0.progress', 20)->where('goals.0.teams', 1)
            ->where('report.mentored', 1)->where('report.jobs', 4)->where('teams.0.mentor', $mentor->user->name));

        $this->actingAs($lead)->get(route('mentorship.workspace.team', $team))->assertInertia(fn ($p) => $p->where('goals.0.progress', 80)->where('canEditGoals', true));
    }

    public function test_impact_report_exports_csv_for_org_admins_only(): void
    {
        $admin = $this->user();
        $cohort = $this->cohort($this->register($admin), $admin);
        $this->actingAs($admin)->post(route('ecosystem.cohorts.participants', $cohort), ['name' => 'Sipho Dlamini', 'mobile' => '0831112222']);

        $this->actingAs($this->user())->get(route('ecosystem.cohorts.export', $cohort))->assertForbidden();
        $response = $this->actingAs($admin)->get(route('ecosystem.cohorts.export', $cohort))->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Foundation certificate', $csv);
        $this->assertStringContainsString('Sipho Dlamini', $csv);
        $this->assertDatabaseHas('audit_events', ['action' => 'cohort.report_exported']);
    }
}
