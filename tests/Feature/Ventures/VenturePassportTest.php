<?php

namespace Tests\Feature\Ventures;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\PrototypeEvidence;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReview;
use App\Modules\Ventures\Support\VenturePassport;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SignUpDetails;
use Tests\TestCase;

/** S19.1 Students and innovators at sign-up, prototype evidence and the venture passport. */
class VenturePassportTest extends TestCase
{
    use RefreshDatabase;
    use SignUpDetails;

    private User $founder;

    private Venture $venture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->founder = User::factory()->create();
        $this->founder->assignRole('founder');
        $this->actingAs($this->founder)->post(route('ventures.store'), ['sector' => 'agriculture', 'province' => 'gauteng', 'kind' => 'market_ready', 'name' => 'Lima Water', 'stage' => 'pilot']);
        $this->venture = Venture::firstOrFail();
    }

    public function test_students_and_innovators_sign_up_with_one_choice(): void
    {
        auth()->logout();
        $payload = ['name' => 'Lerato Dube', 'email' => 'lerato@example.com', 'mobile' => '082 765 4321', 'date_of_birth' => now()->subYears(20)->toDateString(),
            'password' => 'password', 'password_confirmation' => 'password', 'roles' => ['innovator'], 'accept_terms' => true, 'accept_data' => true,
            'idea_summary' => 'Clean water for villages in rural Limpopo villages.', 'industries' => ['water_sanitation'], 'assistance' => ['funding'], ...self::aboutYou()];
        $this->post('/register', $payload)->assertSessionHasErrors('innovator_type');
        $this->post('/register', [...$payload, 'innovator_type' => 'university'])->assertSessionHasErrors('institution');
        $this->post('/register', [...$payload, 'innovator_type' => 'university', 'institution' => 'University of Limpopo', 'study_year' => 3])->assertRedirect();

        $user = User::where('email', 'lerato@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('student') && $user->hasRole('founder'));
        $this->assertSame(['university', 'University of Limpopo', 3], [$user->profile?->innovator_type, $user->profile?->institution, $user->profile?->study_year]);
    }

    public function test_founders_add_prototype_steps_and_staff_verify_them(): void
    {
        $this->actingAs($this->founder)->post(route('ventures.prototype.store', $this->venture), ['level' => 4, 'summary' => 'short'])->assertSessionHasErrors('summary');
        $this->actingAs($this->founder)->post(route('ventures.prototype.store', $this->venture), [
            'level' => 4, 'users_tested' => 40, 'summary' => 'Filter units ran for six weeks at two schools; 40 families used them daily.', 'media_url' => 'https://youtu.be/abc',
        ])->assertSessionHasNoErrors();
        $evidence = PrototypeEvidence::firstOrFail();

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->post(route('ventures.prototype.store', $this->venture), ['level' => 5, 'summary' => str_repeat('x', 30)])->assertForbidden();
        $this->actingAs($this->founder)->post(route('ventures.admin.prototypes.verify', $evidence), ['decision' => 'verify', 'note' => 'x'])->assertForbidden();

        $staff = User::factory()->create();
        $staff->assignRole('moderator');
        $this->actingAs($staff)->get(route('ventures.admin.prototypes'))->assertOk()->assertInertia(fn ($p) => $p->component('admin/prototypes')->where('evidence.0.verified', false));
        $this->actingAs($staff)->post(route('ventures.admin.prototypes.verify', $evidence), ['decision' => 'verify'])->assertSessionHasErrors('note');
        $this->actingAs($staff)->post(route('ventures.admin.prototypes.verify', $evidence), ['decision' => 'verify', 'note' => 'Saw it running on a call'])->assertSessionHasNoErrors();
        $this->assertNotNull($evidence->fresh()?->verified_at);
        $this->assertDatabaseHas('audit_events', ['action' => 'prototype.verify']);

        // Verified steps cannot be deleted by the founders.
        $this->actingAs($this->founder)->delete(route('ventures.prototype.destroy', [$this->venture, $evidence]))->assertNotFound();
    }

    public function test_investors_see_the_passport_and_a_one_line_summary(): void
    {
        $organisation = Organisation::create(['name' => 'Limpopo Youth Hub', 'slug' => 'limpopo-youth-hub', 'type' => 'incubator', 'created_by' => $this->founder->id]);
        $team = Team::create(['name' => 'Lima team', 'slug' => 'lima-team', 'created_by' => $this->founder->id, 'invite_code' => 'LIMA01', 'organisation_id' => $organisation->id]);
        $team->members()->attach($this->founder->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->venture->update(['team_id' => $team->id]);
        $mentor = User::factory()->create(['name' => 'Tshepang Molefe']);
        $mentorship = Mentorship::create(['team_id' => $team->id, 'mentor_id' => $mentor->id, 'status' => 'active', 'started_at' => now()->subMonths(4)]);
        Meeting::create(['team_id' => $team->id, 'mentorship_id' => $mentorship->id, 'booked_by' => $mentor->id, 'starts_at' => now()->subMonth(), 'minutes' => 90, 'join_url' => 'https://meet.jit.si/x', 'provider' => 'jitsi', 'status' => 'completed']);
        PrototypeEvidence::create(['venture_id' => $this->venture->id, 'created_by' => $this->founder->id, 'level' => 3, 'summary' => 'First working filter.', 'verified_at' => now()]);
        PrototypeEvidence::create(['venture_id' => $this->venture->id, 'created_by' => $this->founder->id, 'level' => 4, 'users_tested' => 40, 'summary' => 'Tested at two schools.']);

        $line = VenturePassport::line($this->venture->fresh() ?? $this->venture);
        $this->assertSame('Prototype level 4 of 5 · tested with 40 people · mentored by Tshepang Molefe · backed by Limpopo Youth Hub', $line);
        $passport = VenturePassport::for($this->venture);
        $this->assertContains('Mentoring started with Tshepang Molefe', array_column($passport['timeline'], 'title'));
        $this->assertSame('1 session, 1.5 hours', collect($passport['backers'])->firstWhere('kind', 'Mentor')['detail'] ?? null);
        $this->assertFalse(collect($passport['timeline'])->firstWhere('title', 'Prototype level 4: Tested with real users')['verified'] ?? true);

        // On the investor's pitch page and in the feed.
        $this->venture->update(['status' => 'live', 'listed_at' => now()]);
        $pitch = Pitch::create(['venture_id' => $this->venture->id, 'status' => 'listed', 'deal_type' => 'equity', 'amount' => 500000]);
        VentureReview::create(['venture_id' => $this->venture->id, 'pitch_id' => $pitch->id, 'round' => 1, 'status' => 'approved', 'risk_grade' => 'B',
            'thesis' => 'Good.', 'submitted_at' => now(), 'due_at' => now(), 'decided_at' => now()]);
        $investor = User::factory()->create(['verified_at' => now()]);
        $investor->assignRole('investor');
        InvestorProfile::create(['user_id' => $investor->id, 'plan' => 'member', 'onboarded_at' => now()]);
        $this->actingAs($investor)->get('/investor/pitches')->assertInertia(fn ($p) => $p->component('investing/feed')->where('pitches.data.0.passport', $line));
        $this->actingAs($investor)->post(route('investing.pitches.link', $this->venture), ['linked' => false]);
        $this->actingAs($investor)->get(route('investing.pitches.show', $this->venture))->assertInertia(fn ($p) => $p->component('investing/pitch')
            ->where('listing.passport.summary', $line)->has('listing.passport.prototype', 2));
    }
}
