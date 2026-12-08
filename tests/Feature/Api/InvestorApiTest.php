<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Modules\Investing\Escrow\Escrow;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Protection\InvestorProtection;
use App\Modules\Platform\Api\Models\DeviceToken;
use App\Modules\Ventures\Models\Pitch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Syndicates\SyndicateFixtures;
use Tests\TestCase;

class InvestorApiTest extends TestCase
{
    use RefreshDatabase;
    use SyndicateFixtures;

    private User $thandi;

    /** @var array<string, string> */
    private array $h;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSyndicates();
        $this->goLive();
        $this->thandi = $this->investor('Thandi Mokoena');
        [, $plain] = DeviceToken::issue($this->thandi, 'iPhone', 'ios', '1.0.0', null);
        $this->h = ['Authorization' => 'Bearer '.$plain];
    }

    public function test_feed_pitch_and_portfolio(): void
    {
        $this->getJson('/api/v1/investing/feed', $this->h)->assertOk()->assertJsonPath('pitches.0.name', 'Lima Water');
        $this->getJson('/api/v1/investing/pitches/lima-water', $this->h)->assertOk()->assertJsonPath('paths.workspace', '/investor/pitches/lima-water/workspace')->assertJsonPath('checkNeeded', false);
        $this->getJson('/api/v1/investing/pitches/nope', $this->h)->assertNotFound();

        $round = FundingRound::create(['venture_id' => $this->venture->id, 'status' => 'verified', 'price_per_share' => 10, 'holders_before' => [], 'total_raised' => 50000, 'closed_at' => now(), 'verified_at' => now(),
            'cap_table' => [['name' => 'Thandi Mokoena', 'before' => 0, 'new' => 5000, 'total' => 5000, 'percent' => 5.0, 'investor_id' => $this->thandi->id, 'amount' => 50000]]]);
        Commitment::create(['venture_id' => $this->venture->id, 'user_id' => $this->thandi->id, 'amount' => 50000, 'status' => 'closed', 'round_id' => $round->id]);
        $this->getJson('/api/v1/investing/portfolio', $this->h)->assertOk()->assertJsonPath('invested', 50000)->assertJsonPath('estimate', 50000);
    }

    public function test_only_ready_investors(): void
    {
        $student = User::factory()->create(['mobile_verified_at' => now()]);
        $student->assignRole('student');
        [, $plain] = DeviceToken::issue($student, 'Phone', 'android', null, null);
        $this->getJson('/api/v1/investing/feed', ['Authorization' => 'Bearer '.$plain])->assertForbidden();

        InvestorProfile::where('user_id', $this->thandi->id)->update(['onboarded_at' => null]);
        $this->getJson('/api/v1/investing/feed', $this->h)->assertForbidden()->assertJsonPath('reason', 'investor_not_ready')->assertJsonPath('path', '/investor');
        // The investor check is available before onboarding is finished.
        $this->getJson('/api/v1/investing/check', $this->h)->assertOk();
    }

    public function test_the_investor_check_in_the_app(): void
    {
        InvestorProfile::where('user_id', $this->thandi->id)->update(['investor_category' => null, 'readiness_passed_at' => null]);
        $this->getJson('/api/v1/investing/check', $this->h)->assertOk()->assertJsonCount(4, 'questions')->assertJsonPath('saved.passedOn', null);
        $right = array_map(fn (array $q): int => $q[2], InvestorProtection::questions());
        $wrong = $right;
        $wrong[0] = 2;
        $this->postJson('/api/v1/investing/check', ['category' => 'everyday', 'answers' => $wrong], $this->h)->assertUnprocessable()->assertJsonPath('passed', false)->assertJsonPath('results.0.correct', false);
        $this->postJson('/api/v1/investing/check', ['category' => 'sophisticated', 'answers' => $right], $this->h)->assertJsonValidationErrors('reasons');
        $this->postJson('/api/v1/investing/check', ['category' => 'everyday', 'net_worth' => 1000000, 'answers' => $right], $this->h)->assertOk()->assertJsonPath('warnAbove', 50000);
        $this->assertTrue(InvestorProtection::ready($this->thandi));
    }

    public function test_milestone_tracker_and_a_vote_confirmed_on_the_phone(): void
    {
        Pitch::where('venture_id', $this->venture->id)->update(['amount' => 800000]);
        $this->actingAs($this->founder)->put('/ventures/lima-water/milestones', ['milestones' => [
            ['title' => 'Round verified', 'evidence_required' => '-', 'percent' => 40],
            ['title' => '100 paying households', 'evidence_required' => 'Customer list', 'percent' => 60, 'due_on' => now()->addMonth()->toDateString()],
        ], 'publish' => true]);
        $round = FundingRound::create(['venture_id' => $this->venture->id, 'status' => 'verified', 'price_per_share' => 1, 'holders_before' => [], 'cap_table' => [], 'total_raised' => 100000, 'closed_at' => now(), 'verified_at' => now()]);
        $payment = app(Escrow::class)->open(Commitment::create(['venture_id' => $this->venture->id, 'user_id' => $this->thandi->id, 'amount' => 100000, 'status' => 'closed', 'round_id' => $round->id]));
        app(Escrow::class)->received($payment);
        app(Escrow::class)->roundVerified($round);
        app(Escrow::class)->released(EscrowPayment::firstOrFail(), $this->admin, 'ESC');

        $ref = EscrowPayment::firstOrFail()->reference;
        $this->getJson('/api/v1/investing/escrow', $this->h)->assertOk()->assertJsonPath('payments.0.released', 40000)->assertJsonPath('payments.0.vote', null);
        $this->getJson('/api/v1/investing/escrow/'.$ref, $this->h)->assertOk()->assertJsonPath('plan.milestones.0.status', 'released')->assertJsonPath('parts.'.Milestone::where('position', 1)->value('id'), 40000);
        $other = $this->investor('Sipho');
        [, $plain] = DeviceToken::issue($other, 'Phone', 'android', null, null);
        $this->getJson('/api/v1/investing/escrow/'.$ref, ['Authorization' => 'Bearer '.$plain])->assertNotFound();

        $this->travelTo(now()->addMonth()->addDays(31)); // within the token's 90 idle days
        $this->artisan('milestones:watch');
        $m2 = Milestone::where('position', 2)->firstOrFail();
        $this->getJson('/api/v1/investing/escrow', $this->h)->assertJsonPath('payments.0.vote.position', 2);
        $this->postJson('/api/v1/investing/milestones/'.$m2->id.'/vote', ['choice' => 'refund'], $this->h)->assertJsonValidationErrors('confirmed');
        $this->postJson('/api/v1/investing/milestones/'.$m2->id.'/vote', ['choice' => 'refund', 'confirmed' => true], $this->h)->assertOk();
        $this->getJson('/api/v1/investing/escrow/'.$ref, $this->h)->assertJsonPath('vote.choice', 'refund');
        $this->assertDatabaseHas('audit_events', ['action' => 'mobile.vote_confirmed']);
    }
}
