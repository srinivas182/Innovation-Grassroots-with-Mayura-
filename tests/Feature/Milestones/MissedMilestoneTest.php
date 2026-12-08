<?php

namespace Tests\Feature\Milestones;

use App\Models\User;
use App\Modules\Investing\Escrow\Escrow;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Escrow\EscrowRelease;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Milestones\MilestonePlan;
use App\Modules\Investing\Milestones\MilestoneVote;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Pitch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Syndicates\SyndicateFixtures;
use Tests\TestCase;

class MissedMilestoneTest extends TestCase
{
    use RefreshDatabase;
    use SyndicateFixtures;

    /** @var array<string, User> */
    private array $investors = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSyndicates();
        $this->goLive();
        Pitch::where('venture_id', $this->venture->id)->update(['amount' => 800000]);
        $this->actingAs($this->founder)->put('/ventures/lima-water/milestones', ['milestones' => [
            ['title' => 'Round verified', 'evidence_required' => '-', 'percent' => 40],
            ['title' => '100 paying households', 'evidence_required' => 'Customer list', 'percent' => 35, 'due_on' => now()->addMonths(2)->toDateString()],
            ['title' => 'Second pump station', 'evidence_required' => 'Photos', 'percent' => 25, 'due_on' => now()->addMonths(6)->toDateString()],
        ], 'publish' => true])->assertSessionHasNoErrors();
        $round = FundingRound::create(['venture_id' => $this->venture->id, 'status' => 'verified', 'price_per_share' => 1, 'holders_before' => [], 'cap_table' => [], 'total_raised' => 300000, 'closed_at' => now(), 'verified_at' => now()]);
        foreach ([['Thandi', 100000], ['Sipho', 200000]] as [$name, $amount]) {
            $this->investors[$name] = $this->investor($name);
            $payment = app(Escrow::class)->open(Commitment::create(['venture_id' => $this->venture->id, 'user_id' => $this->investors[$name]->id, 'amount' => $amount, 'status' => 'closed', 'round_id' => $round->id]));
            app(Escrow::class)->received($payment);
        }
        app(Escrow::class)->roundVerified($round);
        foreach (EscrowPayment::all() as $p) {
            app(Escrow::class)->released($p, $this->admin, 'ESC');
        }
    }

    private function m2(): Milestone
    {
        return Milestone::where('position', 2)->firstOrFail();
    }

    private function payment(string $name): EscrowPayment
    {
        return EscrowPayment::whereHas('commitment', fn ($q) => $q->where('user_id', $this->investors[$name]->id))->firstOrFail();
    }

    public function test_a_vote_opens_after_the_grace_period_and_money_in_escrow_decides(): void
    {
        $this->travelTo(now()->addMonths(2)->addDays(29));
        $this->artisan('milestones:watch')->assertSuccessful();
        $this->assertSame('pending', $this->m2()->status);

        $this->travel(2)->days();
        $this->artisan('milestones:watch')->assertSuccessful();
        $this->assertSame('voting', $this->m2()->status);
        $this->assertTrue(UserNotification::where('user_id', $this->investors['Thandi']->id)->where('title', 'Vote: Lima Water missed milestone 2')->exists());
        $this->actingAs($this->investors['Thandi'])->get('/escrow/'.$this->payment('Thandi')->reference)->assertInertia(fn (Assert $page) => $page
            ->where('vote.position', 2)->where('vote.ballot', 1)->where('vote.choice', null));

        // Thandi (R60 000 still in escrow) votes to extend, Sipho (R120 000) to refund: refund wins.
        $this->actingAs($this->investors['Thandi'])->post('/milestones/'.$this->m2()->id.'/vote', ['choice' => 'extend'])->assertSessionHasNoErrors();
        $this->actingAs($this->investors['Sipho'])->post('/milestones/'.$this->m2()->id.'/vote', ['choice' => 'refund'])->assertSessionHasNoErrors();
        $this->actingAs($this->investor('Outsider'))->post('/milestones/'.$this->m2()->id.'/vote', ['choice' => 'extend'])->assertSessionHasErrors('vote');
        $this->assertSame([60000, 120000], MilestoneVote::orderBy('weight')->pluck('weight')->all());

        $this->travel(15)->days();
        $this->artisan('milestones:watch')->assertSuccessful();
        $this->actingAs($this->investors['Sipho'])->post('/milestones/'.$this->m2()->id.'/vote', ['choice' => 'extend'])->assertSessionHasErrors('vote');
        $this->assertSame('refund', $this->m2()->vote_result);
        $this->assertSame(['refunded', 'refunded'], Milestone::where('position', '>', 1)->orderBy('position')->pluck('status')->all());
        $this->assertSame('ended', MilestonePlan::firstOrFail()->status);
        $this->assertSame([60000, 120000], EscrowRelease::where('kind', 'refund')->orderBy('amount')->pluck('amount')->all());
        $this->assertSame(['refund_due', 'refund_due'], EscrowPayment::pluck('status')->all());

        // Staff make the refunds in the partner's portal and record them.
        foreach (EscrowPayment::all() as $p) {
            $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', $p), ['action' => 'refunded', 'note' => 'REF-'.$p->id])->assertSessionHasNoErrors();
        }
        $thandi = $this->payment('Thandi')->load('releases');
        $this->assertSame('refunded', $thandi->status);
        $this->assertSame(40000, $thandi->releasedAmount(), 'Shares already released stay invested.');
    }

    public function test_no_votes_extend_the_first_time_and_refund_the_second(): void
    {
        $due = $this->m2()->due_on;
        $this->travelTo(now()->addMonths(2)->addDays(31));
        $this->artisan('milestones:watch')->assertSuccessful();
        $this->travel(15)->days();
        $this->artisan('milestones:watch')->assertSuccessful();
        $m2 = $this->m2();
        $this->assertSame('pending', $m2->status);
        $this->assertTrue($m2->extended);
        $this->assertSame($due?->copy()->addDays(60)->toDateString(), $m2->due_on?->toDateString());
        $this->assertSame(0, EscrowRelease::where('kind', 'refund')->count());

        // Missed again: a tie now refunds.
        $this->travelTo($m2->due_on->copy()->addDays(31));
        $this->artisan('milestones:watch')->assertSuccessful();
        $this->assertSame('voting', $this->m2()->status);
        $this->actingAs($this->investors['Thandi'])->get('/escrow/'.$this->payment('Thandi')->reference)->assertInertia(fn (Assert $page) => $page->where('vote.ballot', 2));
        $this->travel(15)->days();
        $this->artisan('milestones:watch')->assertSuccessful();
        $this->assertSame('refund', $this->m2()->vote_result);
        $this->assertSame(2, EscrowRelease::where('kind', 'refund')->count());
    }

    public function test_a_milestone_under_review_is_not_put_to_a_vote(): void
    {
        $this->actingAs($this->founder)->post('/milestones/'.$this->m2()->id.'/evidence', ['evidence' => 'We now have 104 paying households, see the list attached.'])->assertSessionHasNoErrors();
        $this->travelTo(now()->addMonths(3)->addDays(5));
        $this->artisan('milestones:watch')->assertSuccessful();
        $this->assertSame('submitted', $this->m2()->status);
    }
}
