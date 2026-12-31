<?php

namespace Tests\Feature\Investing;

use App\Models\User;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Support\InvestorAccess;
use App\Modules\Investing\Support\InvestorOptions;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InvestorOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function investor(bool $verified = false): User
    {
        $u = User::factory()->create(['verified_at' => $verified ? now() : null, 'active_role' => 'investor']);
        $u->assignRole('investor');

        return $u;
    }

    /** @return array<string, mixed> */
    private function checks(array $overrides = []): array
    {
        return array_merge([
            'income_band' => '750k_1_5m', 'net_worth_band' => '1m_5m', 'experience' => 'some',
            'quiz_answers' => array_map(fn ($q) => $q[2], InvestorOptions::quiz()),
            'source_of_funds' => 'salary', 'source_of_funds_detail' => 'Savings from my salary over five years.',
            'conflicts' => ['mentor' => false, 'related' => false, 'competitor' => false], 'risk_acknowledged' => true,
        ], $overrides);
    }

    private function onboard(User $u): void
    {
        $this->actingAs($u)->put(route('investing.onboarding.update', 'type'), ['investor_type' => 'angel'])->assertSessionHasNoErrors();
        $this->actingAs($u)->put(route('investing.onboarding.update', 'checks'), $this->checks())->assertSessionHasNoErrors();
        $this->actingAs($u)->put(route('investing.onboarding.update', 'preferences'), [
            'sectors' => ['agriculture'], 'stages' => ['pilot'], 'deal_types' => ['equity'], 'ticket_min' => 10000, 'ticket_max' => 100000,
        ])->assertRedirect(route('investing.membership'));
    }

    public function test_only_investors_can_onboard(): void
    {
        $founder = User::factory()->create();
        $founder->assignRole('founder');
        $this->actingAs($founder)->get('/investor/onboarding')->assertForbidden();
        $this->actingAs($this->investor())->get('/investor/onboarding')->assertOk()->assertInertia(fn ($p) => $p->component('investing/onboarding')->where('step', 'type'));
    }

    public function test_institutional_types_need_an_entity_name_and_get_no_personal_limit(): void
    {
        $u = $this->investor();
        $this->actingAs($u)->put(route('investing.onboarding.update', 'type'), ['investor_type' => 'fund'])->assertSessionHasErrors('entity_name');
        $this->actingAs($u)->put(route('investing.onboarding.update', 'type'), ['investor_type' => 'fund', 'entity_name' => 'Ubuntu Seed Fund']);
        $this->actingAs($u)->put(route('investing.onboarding.update', 'checks'), $this->checks());

        $this->assertNull(InvestorProfile::firstOrFail()->suggested_limit);
    }

    public function test_checks_score_the_risk_quiz_and_suggest_a_limit(): void
    {
        $u = $this->investor();
        $this->actingAs($u)->put(route('investing.onboarding.update', 'type'), ['investor_type' => 'angel']);

        $wrong = $this->checks(['quiz_answers' => [0, 0, 0, 1, 0]]);
        $this->actingAs($u)->put(route('investing.onboarding.update', 'checks'), $wrong)->assertSessionHas('quizResult', fn ($r) => $r['score'] === 0);

        $profile = InvestorProfile::firstOrFail();
        $this->assertSame(0, $profile->quiz_score);
        // max(10% of R1.1m income, 5% of R3m net worth) = R150 000
        $this->assertSame(150000, $profile->suggested_limit);

        $this->actingAs($u)->put(route('investing.onboarding.update', 'checks'), $this->checks(['risk_acknowledged' => false, 'source_of_funds_detail' => 'x']))
            ->assertSessionHasErrors(['risk_acknowledged', 'source_of_funds_detail']);
        $this->actingAs($u)->put(route('investing.onboarding.update', 'checks'), $this->checks(['conflicts' => ['mentor' => false, 'related' => true, 'competitor' => false]]))
            ->assertSessionHasErrors('conflicts.details');
    }

    public function test_preferences_show_a_live_count_of_matching_ventures(): void
    {
        $founder = User::factory()->create();
        Venture::create(['name' => 'A', 'slug' => 'a', 'created_by' => $founder->id, 'sector' => 'agriculture', 'stage' => 'pilot', 'status' => 'in_review']);
        Venture::create(['name' => 'B', 'slug' => 'b', 'created_by' => $founder->id, 'sector' => 'retail', 'stage' => 'pilot', 'status' => 'live']);
        Venture::create(['name' => 'C', 'slug' => 'c', 'created_by' => $founder->id, 'sector' => 'agriculture', 'stage' => 'pilot', 'status' => 'draft']);
        $u = $this->investor();

        $this->actingAs($u)->get('/investor/onboarding/preferences')->assertInertia(fn ($p) => $p->where('matchCount', 2));
        $this->actingAs($u)->get('/investor/onboarding/preferences?sectors[]=agriculture')->assertInertia(fn ($p) => $p->where('matchCount', 1));
    }

    public function test_plan_choice_is_saved_and_shows_the_yearly_saving(): void
    {
        $u = $this->investor();
        $this->actingAs($u)->get('/investor/membership')->assertInertia(fn ($p) => $p->component('investing/membership')->where('prices.monthly', 450)->where('saving', 900)->where('plan', 'free'));

        $this->actingAs($u)->put(route('investing.membership.update'), ['plan' => 'member'])->assertSessionHasErrors('period');
        // Choosing membership goes to checkout; membership starts when the payment is confirmed (S5-A2).
        $this->actingAs($u)->put(route('investing.membership.update'), ['plan' => 'member', 'period' => 'yearly'])
            ->assertSessionHasNoErrors()->assertRedirect(route('platform.billing.checkout', 'investor_yearly'));

        $profile = InvestorProfile::firstOrFail();
        $this->assertFalse($profile->isMember());
        $this->assertSame('due', $profile->payment_status);
        $this->assertDatabaseHas('audit_events', ['action' => 'investor.plan_chosen']);
    }

    public function test_data_rooms_stay_locked_until_verification_passes(): void
    {
        Storage::fake('documents');
        $founder = User::factory()->create();
        $founder->assignRole('founder');
        $this->actingAs($founder)->post(route('ventures.store'), ['sector' => 'agriculture', 'province' => 'gauteng', 'kind' => 'market_ready', 'name' => 'Lima', 'stage' => 'pilot', 'cipc_number' => '2021/123456/07']);
        $venture = Venture::firstOrFail();
        $this->actingAs($founder)->post(route('ventures.documents.store', $venture), ['file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'), 'folder_id' => $venture->folders()->firstOrFail()->id]);
        // Only ventures that passed due diligence (S4-C1) are open to investors.
        Pitch::create(['venture_id' => $venture->id, 'status' => 'listed']);
        $venture->update(['status' => 'live']);
        $document = $venture->documents()->firstOrFail();

        $u = $this->investor();
        $this->onboard($u);
        $this->actingAs($u)->put(route('investing.membership.update'), ['plan' => 'member', 'period' => 'monthly']);
        InvestorProfile::where('user_id', $u->id)->update(['plan' => 'member', 'payment_status' => 'paid']); // paid at checkout (covered in BillingTest)

        $this->assertFalse(InvestorAccess::canOpenDataRooms($u), 'Identity check not approved yet.');
        $this->assertFalse($u->can('download', $document));
        $this->assertSame('Your identity check must be approved first.', InvestorAccess::lockedReason($u));

        $u->forceFill(['verified_at' => now()])->save();
        $this->assertTrue(InvestorAccess::canOpenDataRooms($u->fresh()));
        $this->assertTrue($u->fresh()->can('download', $document));

        $this->actingAs($u)->put(route('investing.membership.update'), ['plan' => 'free']);
        $this->assertFalse($u->fresh()->can('download', $document), 'Data rooms are a member feature.');
    }

    public function test_investors_cannot_see_ventures_that_are_not_ready_to_pitch(): void
    {
        $founder = User::factory()->create();
        $venture = Venture::create(['name' => 'X', 'slug' => 'x', 'created_by' => $founder->id, 'status' => 'live']);
        $u = $this->investor(true);
        $this->onboard($u);
        $this->actingAs($u)->put(route('investing.membership.update'), ['plan' => 'member', 'period' => 'monthly']);

        $this->assertFalse($u->fresh()->can('view', $venture));
    }
}
