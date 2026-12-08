<?php

namespace Tests\Feature\Investing;

use App\Models\User;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\VentureExit;
use App\Modules\Investing\Models\VenturePlan;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Investing\PostInvestment\Updates;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PostInvestmentTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    private User $investor;

    private User $mentor;

    private Venture $venture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->travelTo(Carbon::parse('2027-03-02 10:00', 'Africa/Johannesburg'));
        $this->founder = User::factory()->create(['name' => 'Ayanda Zulu']);
        $this->founder->assignRole('founder');
        $team = Team::create(['name' => 'Lima', 'slug' => 'lima', 'created_by' => $this->founder->id, 'invite_code' => 'LIMA01']);
        $team->members()->attach($this->founder->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->venture = Venture::create(['team_id' => $team->id, 'created_by' => $this->founder->id, 'kind' => 'market_ready', 'name' => 'Lima Water',
            'slug' => 'lima-water', 'stage' => 'pilot', 'status' => 'live', 'sector' => 'agriculture', 'listed_at' => now()]);
        $this->mentor = User::factory()->create(['verified_at' => now()]);
        $this->mentor->assignRole('mentor');
        Mentorship::create(['team_id' => $team->id, 'mentor_id' => $this->mentor->id, 'status' => 'active', 'started_at' => now()]);
        $this->investor = User::factory()->create(['name' => 'Thandi Mokoena', 'verified_at' => now()]);
        $this->investor->assignRole('investor');
        InvestorProfile::create(['user_id' => $this->investor->id, 'plan' => 'member', 'onboarded_at' => now()]);
        $round = FundingRound::create(['venture_id' => $this->venture->id, 'status' => 'verified', 'price_per_share' => '10', 'holders_before' => [['name' => 'Ayanda Zulu', 'shares' => 90000]],
            'cap_table' => [
                ['name' => 'Ayanda Zulu', 'before' => 90000, 'new' => 0, 'total' => 90000, 'percent' => 90.0, 'investor_id' => null, 'amount' => 0],
                ['name' => 'Thandi Mokoena', 'before' => 0, 'new' => 10000, 'total' => 10000, 'percent' => 10.0, 'investor_id' => $this->investor->id, 'amount' => 100000],
            ],
            'total_raised' => 100000, 'closed_by' => $this->founder->id, 'closed_at' => Carbon::parse('2027-01-15'), 'verified_at' => Carbon::parse('2027-01-20')]);
        Commitment::create(['venture_id' => $this->venture->id, 'user_id' => $this->investor->id, 'amount' => 100000, 'status' => 'closed', 'round_id' => $round->id]);
    }

    /** @return array<string, mixed> */
    private function update(string $period, int $revenue, int $customers): array
    {
        return ['period' => $period, 'revenue' => $revenue, 'customers' => $customers, 'jobs' => 4, 'cash' => 250000,
            'highlights' => 'Two new farm co-ops signed; one pump failed in the field.', 'asks' => 'Introductions to municipal buyers'];
    }

    private function notices(User $user, string $contains): int
    {
        return UserNotification::where('user_id', $user->id)->where('title', 'like', '%'.$contains.'%')->count();
    }

    public function test_monthly_updates_streaks_late_alerts_and_the_25_percent_gap_alert(): void
    {
        $this->actingAs($this->founder)->get('/ventures/lima-water/updates')->assertInertia(fn ($p) => $p->component('investing/founder-updates')
            ->where('funded', true)->where('period.value', '2027-02')->where('period.owed', true)->where('plan.0.period', '2027-01'));
        $this->actingAs($this->founder)->put(route('investing.updates.plan', $this->venture), ['plan' => [
            ['period' => '2027-02', 'metric' => 'revenue', 'target' => 100000], ['period' => '2027-02', 'metric' => 'customers', 'target' => 50],
            ['period' => '2027-03', 'metric' => 'revenue', 'target' => 120000],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(3, VenturePlan::count());

        // A reminder from the 5th, then a late alert after the 10th, each once.
        $this->travelTo(Carbon::parse('2027-03-05 08:15', 'Africa/Johannesburg'));
        $this->artisan('ventures:update-reminders')->assertSuccessful();
        $this->artisan('ventures:update-reminders')->assertSuccessful();
        $this->assertSame(1, $this->notices($this->founder, 'due by the 10th'));
        $this->assertSame(0, $this->notices($this->investor, 'has not sent'));
        $this->travelTo(Carbon::parse('2027-03-11 08:15', 'Africa/Johannesburg'));
        $this->artisan('ventures:update-reminders')->assertSuccessful();
        $this->artisan('ventures:update-reminders')->assertSuccessful();
        $this->assertSame(1, $this->notices($this->founder, 'is late'));
        $this->assertSame([1, 1], [$this->notices($this->investor, 'has not sent the February 2027'), $this->notices($this->mentor, 'has not sent the February 2027')]);

        // Only founders send updates; months before funding are refused.
        $this->actingAs($this->investor)->post(route('investing.updates.store', $this->venture), $this->update('2027-02', 60000, 48))->assertForbidden();
        $this->actingAs($this->founder)->post(route('investing.updates.store', $this->venture), $this->update('2026-11', 60000, 48))->assertSessionHasErrors('period');
        // Revenue 40% behind, customers 4% behind: one alert, about revenue only.
        $this->actingAs($this->founder)->post(route('investing.updates.store', $this->venture), $this->update('2027-02', 60000, 48))->assertSessionHasNoErrors();
        $this->assertSame([1, 1], [$this->notices($this->investor, 'behind plan for February 2027'), $this->notices($this->mentor, 'behind plan for February 2027')]);
        $alert = UserNotification::where('user_id', $this->investor->id)->where('title', 'like', '%behind plan%')->firstOrFail();
        $this->assertStringContainsString('Revenue (R) 40% behind plan', (string) $alert->body);
        $this->assertStringNotContainsString('Customers', (string) $alert->body);
        $this->assertSame(1, $this->notices($this->investor, 'Lima Water sent the February 2027'));
        // Editing does not alert again.
        $this->actingAs($this->founder)->post(route('investing.updates.store', $this->venture), $this->update('2027-02', 55000, 48))->assertSessionHasNoErrors();
        $this->assertSame(1, VentureUpdate::count());
        $this->assertSame(1, $this->notices($this->investor, 'behind plan'));
        $this->assertSame(0, Updates::streak($this->venture));

        // March on time starts a streak.
        $this->travelTo(Carbon::parse('2027-04-08 09:00', 'Africa/Johannesburg'));
        $this->actingAs($this->founder)->post(route('investing.updates.store', $this->venture), $this->update('2027-03', 118000, 60))->assertSessionHasNoErrors();
        $this->assertSame(1, Updates::streak($this->venture));
        $this->assertSame(1, $this->notices($this->investor, 'behind plan'));

        // The investor's page for this investment.
        $this->actingAs($this->investor)->get('/investor/portfolio/lima-water')->assertInertia(fn ($p) => $p->component('investing/investment')
            ->where('invested', 100000)->where('position.percent', 10)->where('streak', 1)->has('updates', 2)
            ->where('planVsActual.0.period', '2027-03')->where('planVsActual.0.behind', false)
            ->where('planVsActual.1.metric', 'customers')->where('planVsActual.1.behind', false)
            ->where('planVsActual.2.metric', 'revenue')->where('planVsActual.2.gapPercent', 45)->where('planVsActual.2.behind', true));
        $this->actingAs(User::factory()->create())->get('/investor/portfolio/lima-water')->assertForbidden();
        $this->actingAs($this->founder)->get('/ventures/lima-water/cap-table')->assertInertia(fn ($p) => $p->where('rounds.0.rows.1.percent', 10)->where('funded', true));
    }

    public function test_goals_public_portfolio_privacy_exits_and_alumni_invitations(): void
    {
        $this->actingAs($this->investor)->put(route('investing.goals.update'), ['goal_investments' => 4, 'goal_amount' => 400000, 'goal_sectors' => ['agriculture']])->assertSessionHasNoErrors();
        $this->actingAs($this->investor)->get('/investor/portfolio')->assertInertia(fn ($p) => $p->component('investing/my-portfolio')
            ->where('goals.madeThisYear', 1)->where('goals.investedThisYear', 100000)->where('goals.inFocus', 1)->where('holdings.0.percent', 10));

        $this->actingAs($this->investor)->put(route('investing.portfolio.update'), ['portfolio_public' => true, 'portfolio_amounts' => false, 'portfolio_stakes' => false]);
        auth()->logout();
        $this->get('/investors/'.$this->investor->id)->assertInertia(fn ($p) => $p->where('holdings.0.venture', 'Lima Water')
            ->where('holdings.0.amount', null)->where('holdings.0.percent', null)->where('holdings.0.exit', null));
        $this->actingAs($this->investor)->put(route('investing.portfolio.update'), ['portfolio_public' => true, 'portfolio_amounts' => false, 'portfolio_stakes' => true]);
        auth()->logout();
        $this->get('/investors/'.$this->investor->id)->assertInertia(fn ($p) => $p->where('holdings.0.amount', null)->where('holdings.0.percent', 10));

        // Founders record; staff check.
        $this->actingAs($this->investor)->post(route('investing.exit.store', $this->venture), ['kind' => 'acquisition', 'exit_on' => '2027-02-28', 'details' => str_repeat('Bought by AquaCo. ', 3)])->assertForbidden();
        $this->actingAs($this->founder)->post(route('investing.exit.store', $this->venture), ['kind' => 'acquisition', 'exit_on' => '2027-02-28', 'value' => 2000000, 'details' => str_repeat('Bought by AquaCo. ', 3)])->assertSessionHasNoErrors();
        $this->actingAs($this->founder)->post(route('investing.exit.store', $this->venture), ['kind' => 'buyback', 'exit_on' => '2027-02-28', 'details' => str_repeat('Second try here. ', 3)])->assertSessionHasErrors('kind');
        $exit = VentureExit::firstOrFail();
        auth()->logout();
        $this->get('/investors/'.$this->investor->id)->assertInertia(fn ($p) => $p->where('holdings.0.exit', null));

        $this->actingAs($this->founder)->post(route('investing.admin.exits.decide', $exit), ['decision' => 'checked'])->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->get('/admin/exits')->assertInertia(fn ($p) => $p->where('exits.0.status', 'pending'));
        $this->actingAs($admin)->post(route('investing.admin.exits.decide', $exit), ['decision' => 'checked'])->assertSessionHasNoErrors();
        $this->assertSame('checked', $exit->fresh()?->status);
        auth()->logout();
        $this->get('/investors/'.$this->investor->id)->assertInertia(fn ($p) => $p->where('holdings.0.exit', 'Acquired Feb 2027'));
        $this->assertSame(1, $this->notices($this->investor, 'exit confirmed'));
        $invite = UserNotification::where('user_id', $this->founder->id)->where('title', 'like', '%help the next founders%')->firstOrFail();
        $this->assertSame('/mentor/apply', $invite->action_url);
        // An exited venture no longer owes updates.
        $this->assertFalse(Updates::owes($this->venture, Carbon::parse('2027-03-01')));
    }
}
