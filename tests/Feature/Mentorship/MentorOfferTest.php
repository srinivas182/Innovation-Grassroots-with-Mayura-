<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Identity\Models\GuardianConsent;
use App\Modules\Identity\Support\Consents;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Mentorship\Models\AdvisorAgreement;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\MentorOffers;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\VenturePassport;
use Database\Seeders\FoundationTrackSeeder;
use Database\Seeders\LegalPagesSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** S19.2 Mentor Offer cards, comparison, the investment ledger, guardian approval and conversion to shares. */
class MentorOfferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, FoundationTrackSeeder::class, LegalPagesSeeder::class]);
        Storage::fake('documents');
    }

    private function mentor(string $name = 'Tshepang Molefe'): MentorProfile
    {
        $user = User::factory()->create(['name' => $name, 'verified_at' => now()]);
        $user->assignRole('mentor');
        Consents::set($user, Consents::conductPurpose('mentor'), true);
        MentorApplication::create([
            'user_id' => $user->id, 'status' => 'approved', 'motivation' => 'x', 'experience' => 'x', 'years_experience' => 10,
            'expertise' => ['x'], 'sectors' => ['agriculture'], 'background_check_consent_at' => now(), 'background_check' => 'passed', 'submitted_at' => now(),
        ]);
        app(IssueCertificate::class)->handle($user, Course::where('slug', 'mentor-onboarding')->firstOrFail());

        return MentorProfile::create(['user_id' => $user->id, 'bio' => str_repeat('Builds prototypes. ', 6), 'capacity' => 5,
            'availability' => ['tue' => ['evening']], 'languages' => ['English'], 'sectors' => ['agriculture'], 'stages' => ['prototype'], 'province' => 'gauteng']);
    }

    private function lead(?User $user = null): array
    {
        $user ??= User::factory()->create();
        $user->assignRole('student');
        app(IssueCertificate::class)->handle($user, Course::where('track', 'foundation')->firstOrFail());
        $this->actingAs($user)->post(route('mentorship.teams.store'), ['name' => 'SolarCool '.$user->id, 'sector' => 'agriculture', 'province' => 'gauteng',
            'stage' => 'prototype', 'languages' => ['English']])->assertSessionHasNoErrors();

        return [$user, Team::latest('id')->firstOrFail()];
    }

    private function builderOffer(MentorProfile $mentor, array $overrides = []): TestResponse
    {
        return $this->actingAs($mentor->user)->put(route('mentorship.offer.save'), $overrides + [
            'kind' => 'builder', 'hours_per_month' => 12, 'cash_min' => 20000, 'cash_max' => 80000, 'services' => ['design', 'prototype'],
            'ask' => 'equity', 'equity_percent' => 8, 'vesting_months' => 24, 'publish' => true,
        ]);
    }

    public function test_offers_follow_the_fair_terms_rules_and_show_a_calculated_track_record(): void
    {
        $mentor = $this->mentor();
        $this->builderOffer($mentor, ['equity_percent' => 15])->assertSessionHasErrors('equity_percent');
        $this->builderOffer($mentor, ['vesting_months' => 6])->assertSessionHasErrors('vesting_months');
        $this->builderOffer($mentor, ['kind' => 'adviser'])->assertSessionHasErrors('kind');
        $this->builderOffer($mentor)->assertSessionHasNoErrors();

        $card = MentorOffers::card($mentor->user_id);
        $this->assertSame('Puts in 12 hours a month, R20 000–R80 000 towards the prototype. Asks 8% of the shares if the venture goes to market, vesting over 24 months.', $card['summary'] ?? null);
        $this->assertSame(0, $card['track']['teams'] ?? null);

        // The admin can tighten the rules (from the lawyer); existing published offers stay as they are until re-saved.
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->put(route('mentorship.admin.terms'), ['equity_cap' => 5, 'min_vesting_months' => 36, 'revenue_share_cap_percent' => 3])->assertSessionHasNoErrors();
        $this->builderOffer($mentor)->assertSessionHasErrors(['equity_percent', 'vesting_months']);

        // Shown on the profile and in comparisons.
        $this->get('/mentors/'.$mentor->id)->assertInertia(fn ($p) => $p->where('offer.ask', 'equity'));
        [$student] = $this->lead();
        $other = $this->mentor('Lindiwe Khumalo');
        $this->actingAs($student)->get(route('mentorship.compare', ['mentors' => [$mentor->id, $other->id]]))
            ->assertInertia(fn ($p) => $p->component('mentorship/compare')->has('mentors', 2));
    }

    public function test_applying_accepts_the_terms_and_an_under_18_needs_a_guardian_first(): void
    {
        $mentor = $this->mentor();
        $this->builderOffer($mentor)->assertSessionHasNoErrors();
        $pitch = str_repeat('Farmers lose produce without cold storage. ', 3);

        // An adult accepts the terms when applying.
        [$adult, $team] = $this->lead();
        $this->actingAs($adult)->post(route('mentorship.requests.store', [$team, $mentor]), ['pitch' => $pitch])->assertSessionHasErrors('accept_terms');
        $this->actingAs($adult)->post(route('mentorship.requests.store', [$team, $mentor]), ['pitch' => $pitch, 'accept_terms' => true, 'accept_data' => true])->assertSessionHasNoErrors();
        $request = MentorshipRequest::latest('id')->firstOrFail();
        $this->assertEquals(8, $request->offer_terms['equityPercent'] ?? null);
        $this->assertFalse($request->guardian_required);

        // An under-18 with a consenting guardian: the mentor must wait for the guardian.
        $minor = User::factory()->minor()->create(['name' => 'Lerato Dube', 'status' => 'active']);
        $token = 'T'.str_repeat('a', 47);
        $consent = GuardianConsent::create(['minor_id' => $minor->id, 'guardian_name' => 'Nomsa Dube', 'guardian_mobile' => '+27835551234', 'relationship' => 'mother',
            'token_hash' => hash('sha256', $token), 'status' => GuardianConsent::CONSENTED, 'invited_at' => now(), 'consented_at' => now()]);
        [$minor, $minorTeam] = $this->lead($minor);
        $this->actingAs($minor)->post(route('mentorship.requests.store', [$minorTeam, $mentor]), ['pitch' => $pitch, 'accept_terms' => true, 'accept_data' => true])->assertSessionHasNoErrors();
        $minorRequest = MentorshipRequest::latest('id')->firstOrFail();
        $this->assertTrue($minorRequest->guardian_required);
        $this->actingAs($mentor->user)->post(route('mentorship.inbox.decide', $minorRequest), ['decision' => 'accept'])->assertSessionHasErrors('decision');

        // The guardian gets a fresh link, confirms their mobile and approves.
        /** @var FakeMessaging $fake */
        $fake = app(FakeMessaging::class);
        preg_match('/guardian\/([A-Za-z0-9]{48})/', json_encode($fake->sent, JSON_UNESCAPED_SLASHES) ?: '', $m);
        $fresh = $m[1];
        auth()->logout();
        $this->post(route('identity.guardian.offers.decide', [$fresh, $minorRequest]), ['decision' => 'approve'])->assertForbidden();
        $this->post(route('identity.guardian.code', $fresh))->assertSessionHasNoErrors();
        preg_match('/(?<!\d)(\d{6})(?!\d)/', json_encode(end($fake->sent)) ?: '', $c);
        $this->post(route('identity.guardian.verify', $fresh), ['code' => $c[1]])->assertSessionHasNoErrors();
        $this->get(route('identity.guardian.show', $fresh))->assertInertia(fn ($p) => $p->where('approvals.0.mentor', 'Tshepang Molefe'));
        $this->post(route('identity.guardian.offers.decide', [$fresh, $minorRequest]), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertNotNull($minorRequest->fresh()?->guardian_approved_at);
        $this->assertSame($consent->id, GuardianConsent::findByToken($fresh)?->id);
        $this->actingAs($mentor->user)->post(route('mentorship.inbox.decide', $minorRequest), ['decision' => 'accept'])->assertSessionHasNoErrors();
    }

    public function test_the_ledger_receipts_and_consent_feed_the_passport_and_going_to_market_proposes_the_shares(): void
    {
        $mentor = $this->mentor();
        $this->builderOffer($mentor)->assertSessionHasNoErrors();
        [$lead, $team] = $this->lead();
        $this->actingAs($lead)->post(route('mentorship.requests.store', [$team, $mentor]), ['pitch' => str_repeat('Cold storage for farmers. ', 4), 'accept_terms' => true, 'accept_data' => true]);
        $this->actingAs($mentor->user)->post(route('mentorship.inbox.decide', MentorshipRequest::latest('id')->firstOrFail()), ['decision' => 'accept'])->assertSessionHasNoErrors();

        // The mentor records spending; the team sees it; a stranger does not.
        $this->actingAs($mentor->user)->post(route('mentorship.ledger.record', $team), ['category' => 'prototype', 'amount' => 35000, 'spent_on' => now()->subWeek()->toDateString(),
            'description' => 'Solar panels and a fridge for the first unit', 'receipt' => UploadedFile::fake()->create('receipt.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
        $this->actingAs($mentor->user)->post(route('mentorship.ledger.record', $team), ['category' => 'design', 'amount' => 5000, 'spent_on' => now()->toDateString(), 'description' => 'Designer'])->assertSessionHasNoErrors();
        $this->actingAs($lead)->get(route('mentorship.ledger', $team))->assertInertia(fn ($p) => $p->where('total', 40000)->where('verified', 0));
        $this->actingAs(User::factory()->create())->get(route('mentorship.ledger', $team))->assertForbidden();
        $this->actingAs($lead)->post(route('mentorship.ledger.record', $team), ['category' => 'design', 'amount' => 1, 'spent_on' => now()->toDateString(), 'description' => 'x'])->assertForbidden();

        // Staff check the receipt; an entry without one cannot be checked.
        $staff = User::factory()->create();
        $staff->assignRole('moderator');
        $withReceipt = MentorInvestment::where('amount', 35000)->firstOrFail();
        $without = MentorInvestment::where('amount', 5000)->firstOrFail();
        $this->actingAs($staff)->post(route('mentorship.admin.investments.verify', $without), ['verify' => true])->assertSessionHasErrors('verify');
        $this->actingAs($staff)->post(route('mentorship.admin.investments.verify', $withReceipt), ['verify' => true])->assertSessionHasNoErrors();
        $this->actingAs($staff)->get(route('mentorship.admin.investments.receipt', $withReceipt))->assertOk();
        $this->assertSame(35000, MentorOffers::trackRecord($mentor->user_id)['investedVerified']);

        // The passport shows the total only after the team lead agrees.
        $lead->assignRole('founder');
        $this->actingAs($lead)->post(route('ventures.store'), ['sector' => 'agriculture', 'province' => 'gauteng', 'kind' => 'market_ready', 'name' => 'SolarCool', 'stage' => 'prototype'])->assertSessionHasNoErrors();
        $venture = Venture::latest('id')->firstOrFail();
        $venture->update(['team_id' => $team->id]);
        $this->assertNull(collect(VenturePassport::for($venture->fresh() ?? $venture)['backers'])->firstWhere('kind', 'Mentor investment'));
        $this->actingAs($lead)->post(route('mentorship.ledger.share', $team), ['share' => true]);
        $backer = collect(VenturePassport::for($venture->fresh() ?? $venture)['backers'])->firstWhere('kind', 'Mentor investment');
        $this->assertSame(['R40 000 put in by mentors', 'R35 000 checked against receipts'], [$backer['name'] ?? null, $backer['detail'] ?? null]);

        // Before going to market nothing is proposed; once the venture is live, the accepted terms become an agreement to sign.
        $this->artisan('mentor-offers:convert')->expectsOutputToContain('Proposed 0')->assertSuccessful();
        $venture->update(['status' => 'live', 'listed_at' => now()]);
        $this->artisan('mentor-offers:convert')->expectsOutputToContain('Proposed 1')->assertSuccessful();
        $agreement = AdvisorAgreement::firstOrFail();
        $this->assertSame([8.0, 24, 'awaiting_signatures'], [(float) $agreement->equity_percent, $agreement->term_months, $agreement->status]);
        $this->artisan('mentor-offers:convert')->expectsOutputToContain('Proposed 0');
        $this->assertSame(1, MentorOffers::trackRecord($mentor->user_id)['reachedMarket']);
    }
}
