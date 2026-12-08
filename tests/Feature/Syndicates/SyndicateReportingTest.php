<?php

namespace Tests\Feature\Syndicates;

use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Statements\InvestorStatement;
use App\Modules\Investing\Statements\TaxYear;
use App\Modules\Platform\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SyndicateReportingTest extends TestCase
{
    use RefreshDatabase;
    use SyndicateFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSyndicates();
    }

    public function test_backers_see_their_look_through_share_and_the_leads_updates(): void
    {
        $this->goLive();
        $this->qualify($this->lead);
        $syndicate = $this->open(['carry_percent' => 20]);
        $thandi = $this->investor('Thandi Mokoena');
        $sipho = $this->investor('Sipho Dube');
        $outsider = $this->investor('Not A Backer');
        $a = $this->backAndSign($syndicate, $thandi, 30000);
        $b = $this->backAndSign($syndicate, $sipho, 10000);
        foreach ([$a, $b] as $c) {
            $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', EscrowPayment::where('commitment_id', $c->id)->sole()), ['action' => 'received', 'note' => 'ok']);
        }

        // Carry, partners and lead record are on the page before anyone commits.
        $this->actingAs($outsider)->get('/syndicates/lima-angels')->assertInertia(fn (Assert $page) => $page
            ->where('syndicate.carry', '20%')->where('syndicate.nominee', 'GoGetta (Grovest)')->where('syndicate.escrow', 'Escrow.com')->where('syndicate.leadRecord.verifiedInvestments', 1)->has('updates', 0));

        // Updates reach backers only.
        $this->actingAs($thandi)->post(route('investing.syndicates.updates', $syndicate), ['title' => 'x', 'body' => 'Not the lead, so this is refused.'])->assertForbidden();
        $this->actingAs($this->lead)->post(route('investing.syndicates.updates', $syndicate), ['title' => 'Board seat agreed', 'body' => 'The founders agreed to an observer seat for the syndicate.'])->assertSessionHasNoErrors();
        $this->assertTrue(UserNotification::where('user_id', $thandi->id)->where('title', 'Lima Angels: Board seat agreed')->exists());
        $this->assertFalse(UserNotification::where('user_id', $outsider->id)->where('title', 'like', 'Lima Angels:%')->exists());
        $this->actingAs($sipho)->get('/syndicates/lima-angels')->assertInertia(fn (Assert $page) => $page->where('updates.0.title', 'Board seat agreed'));
        $this->actingAs($outsider)->get('/syndicates/lima-angels')->assertInertia(fn (Assert $page) => $page->has('updates', 0));

        // Round: 40 000 at R10 a share = 4 000 shares for the syndicate line, beside 96 000 founder shares.
        $this->actingAs($this->founder)->post(route('investing.founder.round', $this->venture), ['price_per_share' => 10, 'holders' => [['name' => 'Ayanda Zulu', 'shares' => 96000]]])->assertSessionHasNoErrors();
        $round = FundingRound::where('venture_id', $this->venture->id)->firstOrFail();
        $this->actingAs($this->admin)->post(route('investing.admin.deals.verify', $round), ['decision' => 'verify']);
        $this->actingAs($this->admin)->put(route('investing.admin.syndicates.nominee', $syndicate), ['nominee_reference' => 'GG-NOM-7781']);

        // Thandi paid three quarters: 3 000 shares, 3% of the company.
        $this->actingAs($thandi)->get('/investor/portfolio')->assertInertia(fn (Assert $page) => $page
            ->where('holdings.0.venture', 'Lima Water')->where('holdings.0.percent', 3)->where('holdings.0.via', 'Lima Angels syndicate (held by GoGetta (Grovest))')->where('holdings.0.nomineeReference', 'GG-NOM-7781'));
        $data = (new InvestorStatement($thandi, TaxYear::current()))->data();
        $this->assertSame([['venture' => 'Lima Water (via Lima Angels syndicate (held by GoGetta (Grovest)), ref GG-NOM-7781)', 'round' => now()->format('j M Y'), 'shares' => 3000, 'price' => 'R10', 'baseCost' => 30000, 'percent' => 3.0, 'estimate' => 30000]], $data['holdings']);
        $this->assertSame(1000, (new InvestorStatement($sipho, TaxYear::current()))->data()['holdings'][0]['shares']);
    }
}
