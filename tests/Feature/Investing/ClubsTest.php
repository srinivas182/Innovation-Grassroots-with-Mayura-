<?php

namespace Tests\Feature\Investing;

use App\Models\User;
use App\Modules\Investing\Models\ClubProposal;
use App\Modules\Investing\Models\InvestmentClub;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\Syndicate;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ClubsTest extends TestCase
{
    use RefreshDatabase;

    private Venture $venture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $founder = User::factory()->create();
        $this->venture = Venture::create(['created_by' => $founder->id, 'kind' => 'market_ready', 'name' => 'Lima Water', 'slug' => 'lima-water', 'stage' => 'pilot', 'status' => 'live']);
        Pitch::create(['venture_id' => $this->venture->id, 'status' => 'listed', 'deal_type' => 'equity', 'amount' => 500000]);
    }

    private function investor(string $name): User
    {
        $user = User::factory()->create(['name' => $name, 'verified_at' => now()]);
        $user->assignRole('investor');
        InvestorProfile::create(['user_id' => $user->id, 'plan' => 'member', 'onboarded_at' => now()]);

        return $user;
    }

    /** @return array{0: InvestmentClub, 1: list<User>} */
    private function club(int $size): array
    {
        $chair = $this->investor('Chair Person');
        $this->actingAs($chair)->post(route('investing.clubs.store'), ['name' => 'Soweto Angels'])->assertRedirect();
        $club = InvestmentClub::firstOrFail();
        $members = [$chair];
        for ($i = 1; $i < $size; $i++) {
            $m = $this->investor('Member '.$i);
            $this->actingAs($m)->post(route('investing.clubs.join'), ['code' => strtolower($club->invite_code)])->assertRedirect('/investor/clubs/'.$club->slug);
            $members[] = $m;
        }

        return [$club, $members];
    }

    public function test_members_pledge_propose_and_vote_by_majority_with_a_quorum_and_no_money_moves(): void
    {
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get('/investor/clubs')->assertForbidden();

        [$club, $members] = $this->club(6);
        $this->actingAs($this->investor('Stranger'))->get('/investor/clubs/'.$club->slug)->assertNotFound();
        $this->actingAs($members[1])->post(route('investing.clubs.join'), ['code' => 'NOPE'])->assertSessionHasErrors('code');

        $this->actingAs($members[0])->post(route('investing.clubs.pledge', $club), ['amount' => 20000])->assertSessionHasNoErrors();
        $this->actingAs($members[1])->post(route('investing.clubs.pledge', $club), ['amount' => 5000])->assertSessionHasNoErrors();
        $this->actingAs($members[1])->post(route('investing.clubs.pledge', $club), ['amount' => 7000])->assertSessionHasNoErrors();
        $this->actingAs($members[2])->get('/investor/clubs/'.$club->slug)->assertInertia(fn ($p) => $p->component('investing/club')
            ->where('pledged', 27000)->has('members', 6)->where('club.inviteCode', null)->where('ventures.0.name', 'Lima Water')
            ->where('pooledMoney', fn ($text) => str_contains((string) $text, 'No money is pooled')));

        // Only listed ventures can be proposed.
        $other = Venture::create(['created_by' => $members[0]->id, 'kind' => 'market_ready', 'name' => 'Draft Co', 'slug' => 'draft-co', 'stage' => 'idea', 'status' => 'draft']);
        $this->actingAs($members[0])->post(route('investing.clubs.propose', $club), ['venture_id' => $other->id, 'amount' => 50000, 'rationale' => str_repeat('Strong team. ', 4), 'days' => 7])
            ->assertSessionHasErrors('venture_id');
        $this->actingAs($members[0])->post(route('investing.clubs.propose', $club), ['venture_id' => $this->venture->id, 'amount' => 50000, 'rationale' => str_repeat('Strong team. ', 4), 'days' => 7])
            ->assertSessionHasNoErrors();
        $proposal = ClubProposal::firstOrFail();

        // 2 for, 1 against: 3 of 6 voted, which meets the quorum of 3, but the vote is open until it closes.
        $this->actingAs($members[0])->post(route('investing.clubs.vote', $proposal), ['vote' => 'yes']);
        $this->actingAs($members[1])->post(route('investing.clubs.vote', $proposal), ['vote' => 'no']);
        $this->actingAs($members[2])->post(route('investing.clubs.vote', $proposal), ['vote' => 'yes']);
        $this->actingAs($members[1])->post(route('investing.clubs.vote', $proposal), ['vote' => 'abstain']);
        $this->assertSame('open', $proposal->fresh()?->status);
        $this->travel(8)->days();
        $this->artisan('clubs:close-votes')->assertSuccessful();
        $proposal->refresh();
        $this->assertSame('passed', $proposal->status);
        $this->assertSame('2 for, 0 against, 1 abstained.', $proposal->outcome_note);
        $this->actingAs($members[3])->post(route('investing.clubs.vote', $proposal), ['vote' => 'no'])->assertStatus(409);

        // A second proposal without a quorum fails.
        $this->actingAs($members[0])->post(route('investing.clubs.propose', $club), ['venture_id' => $this->venture->id, 'amount' => 20000, 'rationale' => str_repeat('Follow-on round. ', 3), 'days' => 3]);
        $second = ClubProposal::latest('id')->firstOrFail();
        $this->actingAs($members[0])->post(route('investing.clubs.vote', $second), ['vote' => 'yes']);
        $this->actingAs($members[1])->post(route('investing.clubs.vote', $second), ['vote' => 'yes']);
        $this->travel(4)->days();
        $this->artisan('clubs:close-votes');
        $this->assertSame('failed', $second->fresh()?->status);
        $this->assertStringContainsString('Not enough members voted (2 of 6; 3 needed)', (string) $second->fresh()?->outcome_note);

        // No route anywhere collects or moves club money.
        foreach (Route::getRoutes() as $route) {
            $this->assertDoesNotMatchRegularExpression('/club.*(pay|deposit|withdraw|transfer|escrow)/i', $route->uri());
        }
    }

    public function test_a_vote_closes_early_when_every_member_has_voted_and_ties_fail(): void
    {
        [$club, $members] = $this->club(2);
        $this->actingAs($members[0])->post(route('investing.clubs.propose', $club), ['venture_id' => $this->venture->id, 'amount' => 50000, 'rationale' => str_repeat('Strong team. ', 4), 'days' => 7]);
        $proposal = ClubProposal::firstOrFail();
        $this->actingAs($members[0])->post(route('investing.clubs.vote', $proposal), ['vote' => 'yes']);
        $this->actingAs($members[1])->post(route('investing.clubs.vote', $proposal), ['vote' => 'no']);
        $this->assertSame('failed', $proposal->fresh()?->status);

        // Leaving removes you from the club and its quorum.
        $this->actingAs($members[1])->post(route('investing.clubs.leave', $club))->assertRedirect('/investor/clubs');
        $this->assertFalse($club->isMember($members[1]));
        $this->actingAs($members[1])->post(route('investing.clubs.join'), ['code' => $club->invite_code]);
        $this->assertTrue($club->isMember($members[1]));
    }

    public function test_syndicate_set_up_stays_off_until_phase_two(): void
    {
        $lead = $this->investor('Lead Angel');
        $this->actingAs($lead)->get('/investor/syndicates/new')->assertNotFound();
        $this->actingAs($lead)->post(route('investing.syndicates.store'), ['venture_id' => $this->venture->id, 'target' => 100000, 'minimum_ticket' => 5000, 'carry_percent' => 20])->assertNotFound();
        $this->actingAs($lead)->get('/investor/clubs')->assertInertia(fn ($p) => $p->where('syndicates', false));

        config(['ventures.syndicates_enabled' => true]);
        $this->actingAs($lead)->get('/investor/syndicates/new')->assertInertia(fn ($p) => $p->component('investing/syndicate'));
        $this->actingAs($lead)->post(route('investing.syndicates.store'), ['venture_id' => $this->venture->id, 'target' => 100000, 'minimum_ticket' => 5000, 'carry_percent' => 20])->assertSessionHasNoErrors();
        $this->assertSame('draft', Syndicate::firstOrFail()->status);
    }
}
