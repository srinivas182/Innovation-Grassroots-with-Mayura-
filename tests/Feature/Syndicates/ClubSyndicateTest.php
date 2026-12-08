<?php

namespace Tests\Feature\Syndicates;

use App\Models\User;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Models\ClubProposal;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\InvestmentClub;
use App\Modules\Investing\Models\Syndicate;
use App\Modules\Investing\Support\ClubVoting;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClubSyndicateTest extends TestCase
{
    use RefreshDatabase;
    use SyndicateFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSyndicates();
    }

    /** @return array{0: InvestmentClub, 1: list<User>, 2: ClubProposal} a club of the lead and four members with a passed proposal */
    private function passedProposal(): array
    {
        $this->actingAs($this->lead)->post(route('investing.clubs.store'), ['name' => 'Soweto Angels'])->assertRedirect();
        $club = InvestmentClub::firstOrFail();
        $members = [];
        foreach (['Yes One', 'Yes Two', 'No Three', 'Abstain Four'] as $name) {
            $m = $this->investor($name);
            $this->actingAs($m)->post(route('investing.clubs.join'), ['code' => $club->invite_code]);
            $members[] = $m;
        }
        $this->actingAs($members[0])->post(route('investing.clubs.pledge', $club), ['amount' => 15000]);
        $this->actingAs($members[1])->post(route('investing.clubs.pledge', $club), ['amount' => 2000]);
        $this->actingAs($members[2])->post(route('investing.clubs.pledge', $club), ['amount' => 50000]);
        $this->actingAs($this->lead)->post(route('investing.clubs.propose', $club), ['venture_id' => $this->venture->id, 'amount' => 60000, 'rationale' => 'Clean water for Limpopo, strong pilot results.', 'days' => 3])->assertSessionHasNoErrors();
        $proposal = ClubProposal::firstOrFail();
        foreach ([[$this->lead, 'yes'], [$members[0], 'yes'], [$members[1], 'yes'], [$members[2], 'no'], [$members[3], 'abstain']] as [$voter, $vote]) {
            $this->actingAs($voter)->post(route('investing.clubs.vote', $proposal), ['vote' => $vote])->assertSessionHasNoErrors();
        }
        ClubVoting::closeIfDue($proposal->fresh() ?? $proposal);
        $this->assertSame('passed', $proposal->fresh()?->status);

        return [$club, $members, $proposal->fresh() ?? $proposal];
    }

    public function test_the_proposer_turns_a_passed_vote_into_a_syndicate_and_only_yes_voters_are_invited(): void
    {
        $this->goLive();
        $this->qualify($this->lead);
        [$club, $members, $proposal] = $this->passedProposal();
        $this->assertDatabaseHas('user_notifications', ['user_id' => $members[0]->id, 'body' => '3 for, 1 against, 1 abstained. The proposer can turn it into a syndicate; you will be invited to back it with your pledge. Nobody is committed automatically.']);
        $this->actingAs($members[0])->get('/investor/clubs/'.$club->slug)->assertInertia(fn (Assert $page) => $page->where('proposals.0.canConvert', false));
        $this->actingAs($this->lead)->get('/investor/clubs/'.$club->slug)->assertInertia(fn (Assert $page) => $page->where('proposals.0.canConvert', true));

        $form = ['name' => 'Soweto Angels in Lima Water', 'venture_id' => $this->venture->id, 'target' => 60000, 'minimum_ticket' => 5000, 'carry_percent' => 0, 'closes_at' => now()->addDays(14)->toDateString(), 'club_proposal_id' => $proposal->id, 'lead_amount' => 5000, 'conflicts' => 'None'];
        // Only the proposer can convert it.
        $this->qualify($members[0]);
        $this->actingAs($members[0])->post(route('investing.syndicates.store'), $form)->assertSessionHasErrors('club_proposal_id');
        $other = Venture::create(['created_by' => $this->founder->id, 'kind' => 'market_ready', 'name' => 'Other', 'slug' => 'other', 'stage' => 'pilot', 'status' => 'live', 'listed_at' => now()]);
        Pitch::create(['venture_id' => $other->id, 'status' => 'listed', 'deal_type' => 'equity', 'amount' => 1]);
        $this->actingAs($this->lead)->post(route('investing.syndicates.store'), ['venture_id' => $other->id] + $form)->assertSessionHasErrors('venture_id');

        $this->actingAs($this->lead)->post(route('investing.syndicates.store'), $form)->assertSessionHasNoErrors();
        $syndicate = Syndicate::sole();
        $this->assertSame($proposal->id, $syndicate->club_proposal_id);
        $this->actingAs($this->lead)->post(route('investing.syndicates.store'), $form)->assertSessionHasErrors('club_proposal_id');

        // Yes-voters are invited with their pledge (at least the smallest backing); no and abstain are not; nobody is committed.
        $invite = fn (User $u) => UserNotification::where('user_id', $u->id)->where('title', 'Soweto Angels: back the Lima Water syndicate')->first();
        $this->assertSame('/syndicates/soweto-angels-in-lima-water?amount=15000', $invite($members[0])?->action_url);
        $this->assertSame('/syndicates/soweto-angels-in-lima-water?amount=5000', $invite($members[1])?->action_url);
        $this->assertNull($invite($members[2]));
        $this->assertNull($invite($members[3]));
        $this->assertSame(0, Commitment::whereNotNull('syndicate_id')->count());

        $this->actingAs($members[0])->get('/syndicates/soweto-angels-in-lima-water?amount=15000')->assertInertia(fn (Assert $page) => $page->where('suggested', 15000)->where('syndicate.fromClub', true));
        $backing = $this->backAndSign($syndicate, $members[0], 15000);
        $this->assertSame(1, EscrowPayment::where('commitment_id', $backing->id)->count());
        $this->actingAs($members[2])->get('/investor/clubs/'.$club->slug)->assertInertia(fn (Assert $page) => $page
            ->where('proposals.0.syndicate.committed', 15000)->where('proposals.0.syndicate.backers', 1)->where('proposals.0.canConvert', false));
    }
}
