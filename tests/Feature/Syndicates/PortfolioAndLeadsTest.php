<?php

namespace Tests\Feature\Syndicates;

use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\Syndicate;
use App\Modules\Investing\Models\VentureExit;
use App\Modules\Investing\Portfolio\Valuation;
use App\Modules\Investing\Support\Syndicates;
use App\Modules\Platform\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PortfolioAndLeadsTest extends TestCase
{
    use RefreshDatabase;
    use SyndicateFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSyndicates();
        $this->goLive();
    }

    private function round(float $price, int $new, ?Carbon $closed = null, array $extra = []): FundingRound
    {
        return FundingRound::create(['venture_id' => $this->venture->id, 'status' => 'verified', 'price_per_share' => $price, 'holders_before' => [], 'total_raised' => (int) ($new * $price),
            'cap_table' => $extra['cap_table'] ?? [], 'closed_at' => $closed ?? now(), 'verified_at' => now()]);
    }

    public function test_holdings_are_estimated_at_the_latest_verified_round_price_within_three_years(): void
    {
        $thandi = $this->investor('Thandi Mokoena');
        $first = $this->round(10, 5000, now()->subYears(2), ['cap_table' => [['name' => 'Thandi Mokoena', 'before' => 0, 'new' => 5000, 'total' => 5000, 'percent' => 5.0, 'investor_id' => $thandi->id, 'amount' => 50000]]]);
        Commitment::create(['venture_id' => $this->venture->id, 'user_id' => $thandi->id, 'amount' => 50000, 'status' => 'closed', 'round_id' => $first->id]);
        $this->assertSame(['value' => 50000, 'price' => 10.0, 'roundOn' => now()->subYears(2)->toFormattedDateString()], Valuation::estimate($this->venture->id, 5000));

        // A later round at R25 a share lifts the estimate; the investor sees it marked as an estimate.
        $this->round(25, 4000, now()->subMonth());
        $this->actingAs($thandi)->get('/investor/portfolio')->assertInertia(fn (Assert $page) => $page->where('holdings.0.shares', 5000)->where('holdings.0.estimate.value', 125000));

        // No verified round in the last three years: no estimate.
        $this->travel(4)->years();
        $this->assertNull(Valuation::estimate($this->venture->id, 5000));
        $this->actingAs($thandi)->get('/investor/portfolio')->assertInertia(fn (Assert $page) => $page->where('holdings.0.estimate', null));
    }

    public function test_leads_declare_conflicts_put_in_money_and_followers_hear_first(): void
    {
        $this->qualify($this->lead);
        $first = $this->open(['conflicts' => 'I advise Lima Water on water rights (unpaid).', 'lead_amount' => 10000]);
        $thandi = $this->investor('Thandi Mokoena');
        $this->actingAs($thandi)->get('/syndicates/'.$first->slug)->assertInertia(fn (Assert $page) => $page
            ->where('syndicate.leadRecord.conflicts', 'I advise Lima Water on water rights (unpaid).')->where('syndicate.leadRecord.leadAmount', 10000)
            ->where('syndicate.leadRecord.leadStake', 0)->where('following', false));
        $this->actingAs($thandi)->post(route('investing.syndicates.follow', $this->lead->id))->assertSessionHasNoErrors();
        $this->actingAs($this->lead)->post(route('investing.syndicates.follow', $this->lead->id))->assertNotFound();

        $this->open(['name' => 'Lima Angels II']);
        $this->assertTrue(UserNotification::where('user_id', $thandi->id)->where('title', 'Lerato Lead opened a syndicate: Lima Angels II')->exists());
        $this->actingAs($thandi)->post(route('investing.syndicates.follow', $this->lead->id));
        $this->actingAs($thandi)->get('/syndicates/'.$first->slug)->assertInertia(fn (Assert $page) => $page->where('following', false)->where('syndicate.leadRecord.followers', 0));
    }

    public function test_carry_is_paid_only_on_profit_at_a_checked_exit(): void
    {
        $this->qualify($this->lead);
        $syndicate = $this->open(['carry_percent' => 20]);
        $winner = $this->investor('Thandi Mokoena');
        $round = $this->round(10, 10000, now()->subYear(), ['cap_table' => [
            ['name' => 'Founders', 'before' => 90000, 'new' => 0, 'total' => 90000, 'percent' => 90.0, 'investor_id' => null, 'amount' => 0],
            ['name' => 'Lima Angels syndicate', 'before' => 0, 'new' => 10000, 'total' => 10000, 'percent' => 10.0, 'investor_id' => null, 'amount' => 100000, 'syndicate_id' => $syndicate->id],
        ]]);
        foreach ([[$winner->id, 80000], [$this->lead->id, 20000]] as [$user, $amount]) {
            Commitment::create(['venture_id' => $this->venture->id, 'user_id' => $user, 'amount' => $amount, 'status' => 'closed', 'round_id' => $round->id, 'syndicate_id' => $syndicate->id]);
        }
        $syndicate->update(['status' => 'invested']);
        $this->assertNull(Syndicates::exitProceeds($syndicate));

        // Sold for R3 million: the syndicate's 10% is R300 000; Thandi put in R80 000 and gets R240 000 before carry.
        $exit = VentureExit::create(['venture_id' => $this->venture->id, 'kind' => 'acquisition', 'exit_on' => now(), 'value' => 3000000, 'details' => 'Bought by a utility', 'status' => 'checked']);
        $p = Syndicates::exitProceeds($syndicate);
        $this->assertSame([300000, 100000, 32000], [$p['gross'] ?? null, $p['capital'] ?? null, $p['carry'] ?? null]);
        $this->assertSame(['user_id' => $winner->id, 'capital' => 80000, 'gross' => 240000, 'carry' => 32000, 'net' => 208000], $p['backers'][0] ?? null);
        $this->actingAs($winner)->get('/syndicates/'.$syndicate->slug)->assertInertia(fn (Assert $page) => $page->where('exit.mine.net', 208000));

        // Sold below cost: no carry at all.
        $exit->update(['value' => 600000]);
        $p = Syndicates::exitProceeds($syndicate);
        $this->assertSame([60000, 0, 48000], [$p['gross'] ?? null, $p['carry'] ?? null, $p['backers'][0]['net'] ?? null]);
    }
}
