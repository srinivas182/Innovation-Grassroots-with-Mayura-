<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\OrganisationJoinRequest;
use App\Modules\Identity\Support\DemographicsReport;
use App\Modules\Identity\Support\Locations;
use App\Modules\Identity\Support\ProfileSteps;
use App\Modules\Mentorship\Models\OrganisationMentor;
use App\Modules\Platform\Models\UserNotification;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SignUpDetails;
use Tests\TestCase;

/** S25 Part B Two-path sign-up: one role, role questions, gender and address, and joining an organisation. */
class SimpleSignUpTest extends TestCase
{
    use RefreshDatabase;
    use SignUpDetails;

    private Organisation $hub;

    private User $hubAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->hub = Organisation::create(['name' => 'Soweto Innovation Hub', 'slug' => 'soweto-hub', 'type' => OrganisationType::Incubator, 'verified_at' => now()]);
        $this->hubAdmin = User::factory()->create();
        $this->hub->members()->attach($this->hubAdmin->id, ['role' => 'admin']);
        Organisation::create(['name' => 'Unchecked Hub', 'slug' => 'unchecked', 'type' => OrganisationType::Incubator]);
    }

    /** @return array<string, mixed> */
    private function person(string $role, array $extra = []): array
    {
        static $n = 0;
        $n++;

        return [
            'name' => 'Person '.$n, 'email' => "person{$n}@example.co.za", 'mobile' => '08212345'.str_pad((string) $n, 2, '0', STR_PAD_LEFT),
            'date_of_birth' => now()->subYears(30)->toDateString(), 'password' => 'password', 'password_confirmation' => 'password',
            'roles' => [$role], 'accept_terms' => true, 'accept_data' => true, ...self::aboutYou(), ...$extra,
        ];
    }

    public function test_the_form_offers_industries_help_places_and_only_checked_organisations(): void
    {
        $this->get('/register')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('industries')->has('assistance.product_testing')->has('genders.prefer_not')
            ->has('municipalities.gauteng', 9)->has('municipalities.kwazulu_natal', 44)
            ->has('organisations.mentor', 1)->where('organisations.mentor.0.name', 'Soweto Innovation Hub'));
        $this->assertCount(213, Locations::MUNICIPALITIES);
        $this->assertSame('Zululand', Locations::district('KZN263'));
    }

    public function test_a_student_gives_their_idea_industry_help_and_address_and_is_not_asked_again(): void
    {
        $this->post('/register', $this->person('innovator', [
            'innovator_type' => 'community', 'idea_summary' => 'Solar fridges for spaza shops in Soweto.', 'industries' => ['energy', 'retail'],
            'assistance' => ['product_testing', 'funding'], 'organisation_id' => $this->hub->id,
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $user = User::where('email', 'like', 'person%')->latest('id')->firstOrFail();
        $profile = $user->profile;
        $this->assertSame(['energy', 'retail'], $profile?->sectors);
        $this->assertSame(['product_testing', 'funding'], $profile?->assistance);
        $this->assertSame(['ZA', 'gauteng', 'JHB', 'City of Johannesburg', '1804', 'prefer_not'], [$profile?->country, $profile?->province, $profile?->municipality_code, $profile?->city, $profile?->postal_code, $profile?->gender]);
        $this->assertContains(ProfileSteps::ROLE, $profile->completed_steps ?? []);

        // The hub is asked; nothing happens until an admin decides.
        $join = OrganisationJoinRequest::where('user_id', $user->id)->sole();
        $this->assertSame([OrganisationJoinRequest::STUDENT, OrganisationJoinRequest::REQUESTED], [$join->kind, $join->status]);
        $this->assertTrue(UserNotification::where('user_id', $this->hubAdmin->id)->where('title', 'like', '%asked to join%')->exists());
        $this->actingAs($this->hubAdmin)->get('/organisations/soweto-hub/mentors')->assertInertia(fn (Assert $p) => $p->where('joinRequests.0.kind', 'student'));
        $this->actingAs(User::factory()->create())->post("/organisations/soweto-hub/join-requests/{$join->id}", ['approve' => true])->assertForbidden();
        $this->actingAs($this->hubAdmin)->post("/organisations/soweto-hub/join-requests/{$join->id}", ['approve' => true])->assertSessionHasNoErrors();
        $this->assertTrue($this->hub->members()->whereKey($user->id)->wherePivot('role', 'member')->exists());
    }

    public function test_answers_each_role_needs_are_checked(): void
    {
        $this->post('/register', $this->person('innovator', ['innovator_type' => 'community']))
            ->assertSessionHasErrors(['idea_summary', 'industries', 'assistance']);
        $this->post('/register', $this->person('investor'))->assertSessionHasErrors('industries');
        $this->post('/register', $this->person('organisation_admin'))->assertSessionHasErrors('organisation_name');
        $this->post('/register', $this->person('mentor', ['industries' => ['health'], 'assistance' => ['research'], 'organisation_id' => Organisation::where('slug', 'unchecked')->value('id')]))
            ->assertSessionHasErrors('organisation_id');
        $this->post('/register', $this->person('idea_buyer', ['industries' => ['health'], 'municipality_code' => 'ETH']))->assertSessionHasErrors('municipality_code');
        $this->post('/register', $this->person('idea_buyer', ['industries' => ['health'], 'postal_code' => '18']))->assertSessionHasErrors('postal_code');
        $this->post('/register', $this->person('idea_buyer', ['industries' => ['health'], 'gender' => '']))->assertSessionHasErrors('gender');
        $this->post('/register', [...$this->person('mentor'), 'roles' => ['mentor', 'investor']])->assertSessionHasErrors('roles');
        $this->assertGuest();
    }

    public function test_mentors_and_investors_may_live_abroad_but_students_may_not(): void
    {
        $abroad = ['country' => 'GB', 'region' => 'England', 'city' => 'London', 'street' => '10 Fleet Street', 'postal_code' => 'EC4Y 1AA', 'province' => '', 'municipality_code' => '', 'suburb' => ''];
        $this->post('/register', $this->person('mentor', ['industries' => ['finance'], 'assistance' => ['funding'], 'mobile' => '+44 7700 900123', 'organisation_id' => $this->hub->id, ...$abroad]))
            ->assertSessionHasNoErrors();
        $mentor = User::where('mobile', '+447700900123')->firstOrFail();
        $this->assertSame(['GB', 'England', 'London', null], [$mentor->profile?->country, $mentor->profile?->region, $mentor->profile?->city, $mentor->profile?->province]);
        $this->assertNotContains(ProfileSteps::ROLE, $mentor->profile->completed_steps ?? []);
        auth()->logout();

        $this->post('/register', $this->person('innovator', ['innovator_type' => 'community', 'idea_summary' => 'An idea from abroad in rural Limpopo villages.', 'industries' => ['ict'], 'assistance' => ['design'], ...$abroad]))
            ->assertSessionHasErrors(['province', 'municipality_code', 'suburb']);

        // The organisation admin approves the mentor into its community.
        $join = OrganisationJoinRequest::where('user_id', $mentor->id)->sole();
        $this->actingAs($this->hubAdmin)->get('/organisations/soweto-hub/mentors')->assertInertia(fn (Assert $p) => $p->where('joinRequests.0.mentorStatus', 'Not applied to HQ yet'));
        $this->actingAs($this->hubAdmin)->post("/organisations/soweto-hub/join-requests/{$join->id}", ['approve' => true]);
        $this->assertSame(OrganisationMentor::ACTIVE, OrganisationMentor::where('mentor_id', $mentor->id)->value('status'));
        $this->assertTrue(UserNotification::where('user_id', $mentor->id)->where('title', 'Soweto Innovation Hub approved you')->exists());
    }

    public function test_hq_sees_gender_country_and_municipality_totals_for_every_group(): void
    {
        foreach (range(1, 5) as $i) {
            $this->post('/register', $this->person('investor', ['industries' => ['finance'], 'gender' => 'woman', 'municipality_code' => 'JHB']))->assertSessionHasNoErrors();
            auth()->logout();
        }
        $report = DemographicsReport::build([]);
        $this->assertSame(['innovators', 'mentors', 'investors', 'all'], array_keys($report));
        $rows = collect($report['investors']['dimensions']['gender']['rows'])->keyBy('label');
        $this->assertSame(5, $rows['Woman']['count']);
        $this->assertSame('City of Johannesburg', $report['investors']['dimensions']['municipality']['rows'][0]['label']);
        $this->assertSame('South Africa', $report['investors']['dimensions']['country']['rows'][0]['label']);
        $this->assertArrayNotHasKey('investors', DemographicsReport::build(['organisation' => $this->hub]));
    }
}
