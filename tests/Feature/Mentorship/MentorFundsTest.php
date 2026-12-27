<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Identity\Home\ActionInbox;
use App\Modules\Mentorship\Models\MentorFund;
use App\Modules\Mentorship\Models\MentorFundMentor;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\MoneyRequest;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\Funds;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** S44–S45 Funds back mentors; funders see the spending; any stake is held by the funder, or the mentor with their own money. */
class MentorFundsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $mentor;

    private User $lead;

    private Organisation $org;

    private Team $team;

    private Mentorship $m;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Naledi Admin']);
        $this->mentor = User::factory()->create(['name' => 'Sipho Mentor', 'email' => 'sipho@example.test']);
        $this->mentor->assignRole('mentor');
        $this->lead = User::factory()->create();
        $this->org = Organisation::create(['name' => 'Gauteng Enterprise', 'slug' => 'gep', 'type' => 'government_department', 'created_by' => $this->admin->id]);
        $this->org->members()->attach($this->admin->id, ['role' => 'admin']);
        $this->team = Team::create(['name' => 'SolarCool', 'slug' => 'solarcool', 'created_by' => $this->lead->id, 'invite_code' => 'SOLAR1']);
        $this->team->members()->attach($this->lead->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->m = Mentorship::create(['team_id' => $this->team->id, 'mentor_id' => $this->mentor->id, 'started_at' => now()]);
    }

    private function orgFund(): MentorFund
    {
        $this->actingAs($this->admin)->post('/funds', ['funder_kind' => 'organisation', 'organisation_id' => $this->org->id, 'department' => 'Enterprise development',
            'name' => 'Township prototypes', 'purpose' => 'Parts and testing', 'pledged' => 100000])->assertSessionHasNoErrors();

        return MentorFund::firstOrFail();
    }

    public function test_without_a_fund_the_mentor_holds_any_stake(): void
    {
        $this->assertSame(['name' => 'Sipho Mentor', 'kind' => 'mentor', 'fund' => null], Funds::stakeHolder($this->m));
    }

    public function test_an_organisation_fund_holds_the_stake_once_the_mentor_joins(): void
    {
        $fund = $this->orgFund();
        $this->actingAs($this->lead)->post('/funds', ['funder_kind' => 'organisation', 'organisation_id' => $this->org->id, 'name' => 'X', 'purpose' => 'Y', 'pledged' => 1])->assertForbidden();
        $this->actingAs($this->admin)->post("/funds/{$fund->id}/mentors", ['email' => 'nobody@example.test'])->assertSessionHasErrors('email');
        $this->actingAs($this->admin)->post("/funds/{$fund->id}/mentors", ['email' => 'sipho@example.test'])->assertSessionHasNoErrors();
        $invite = MentorFundMentor::firstOrFail();
        $this->assertContains('fund-'.$invite->id, array_column(ActionInbox::for($this->mentor, 'mentor'), 'key'));
        // Invited is not enough: the mentor must accept.
        $this->assertSame('mentor', Funds::stakeHolder($this->m)['kind']);

        $this->actingAs($this->mentor)->post("/fund-memberships/{$invite->id}", ['decision' => 'accept']);
        $holder = Funds::stakeHolder($this->m);
        $this->assertSame('Gauteng Enterprise (Enterprise development)', $holder['name']);
        $this->assertStringContainsString('held by Gauteng Enterprise (Enterprise development)', Funds::stakeSentence($this->m));
        $this->assertStringContainsString('not by the mentor', Funds::stakeSentence($this->m));
    }

    public function test_an_individual_funding_mentors_holds_the_stake_not_the_mentors(): void
    {
        $angel = User::factory()->create(['name' => 'Thabo Angel']);
        $this->actingAs($angel)->post('/funds', ['funder_kind' => 'individual', 'name' => 'My mentors', 'purpose' => 'Prototypes', 'pledged' => 20000]);
        $fund = MentorFund::firstOrFail();
        MentorFundMentor::create(['mentor_fund_id' => $fund->id, 'mentor_id' => $this->mentor->id, 'status' => 'active', 'joined_at' => now()]);
        $this->assertSame(['name' => 'Thabo Angel', 'kind' => 'individual', 'fund' => 'My mentors'], Funds::stakeHolder($this->m));
    }

    public function test_spending_counts_against_the_fund_and_the_funder_sees_who_spent_what_but_no_bank_details(): void
    {
        $fund = $this->orgFund();
        MentorFundMentor::create(['mentor_fund_id' => $fund->id, 'mentor_id' => $this->mentor->id, 'status' => 'active', 'joined_at' => now()]);
        $this->actingAs($this->mentor)->post('/teams/solarcool/mentor-investment', ['category' => 'prototype', 'amount' => 3000, 'spent_on' => now()->toDateString(), 'description' => 'Solar panels']);
        $this->actingAs($this->mentor)->post('/teams/solarcool/mentor-investment', ['category' => 'travel', 'amount' => 500, 'spent_on' => now()->toDateString(), 'description' => 'Taxi', 'own_money' => true]);
        $this->assertSame($fund->id, MentorInvestment::where('amount', 3000)->value('mentor_fund_id'));
        $this->assertNull(MentorInvestment::where('amount', 500)->value('mentor_fund_id'));

        // A paid money request keeps its fund when the team confirms it arrived.
        $money = MoneyRequest::create(['team_id' => $this->team->id, 'mentor_id' => $this->mentor->id, 'requested_by' => $this->lead->id, 'category' => 'prototype', 'amount' => 2000,
            'purpose' => 'Pump', 'payee' => 'student', 'bank_details' => ['bank' => 'FNB', 'holder' => 'T', 'account' => '62000000000', 'branch' => '250655'], 'status' => 'paid',
            'paid_on' => now(), 'paid_at' => now(), 'payment_reference' => 'REF1', 'mentor_fund_id' => $fund->id]);
        $this->actingAs($this->lead)->post("/teams/solarcool/money/{$money->id}/confirm", ['received' => true])->assertSessionHasNoErrors();
        $this->assertSame($fund->id, MentorInvestment::where('amount', 2000)->value('mentor_fund_id'));

        $page = $this->actingAs($this->admin)->get("/funds/{$fund->id}");
        $page->assertInertia(fn (Assert $p) => $p->component('funds/show')->where('report.spent', 5000)->where('report.left', 95000)
            ->where('report.byTeam.0.label', 'SolarCool')->where('report.byMentor.0.label', 'Sipho Mentor')->has('report.spends', 2));
        $this->assertStringNotContainsString('62000000000', (string) $page->getContent());
        $this->actingAs($this->lead)->get("/funds/{$fund->id}")->assertForbidden();
    }

    public function test_joining_a_second_fund_leaves_the_first(): void
    {
        $fund = $this->orgFund();
        MentorFundMentor::create(['mentor_fund_id' => $fund->id, 'mentor_id' => $this->mentor->id, 'status' => 'active', 'joined_at' => now()->subDay()]);
        $other = MentorFund::create(['funder_kind' => 'individual', 'owner_id' => $this->admin->id, 'name' => 'Second', 'purpose' => 'p', 'pledged' => 1, 'status' => 'active']);
        $invite = MentorFundMentor::create(['mentor_fund_id' => $other->id, 'mentor_id' => $this->mentor->id, 'status' => 'invited']);
        $this->actingAs($this->mentor)->post("/fund-memberships/{$invite->id}", ['decision' => 'accept']);
        $this->assertSame(['left', 'active'], MentorFundMentor::orderBy('id')->pluck('status')->all());
        $this->assertSame('Second', Funds::stakeHolder($this->m)['fund']);
    }

    public function test_reports_by_month_and_quarter_suppliers_csv_and_the_mentors_contribution(): void
    {
        $fund = $this->orgFund();
        MentorFundMentor::create(['mentor_fund_id' => $fund->id, 'mentor_id' => $this->mentor->id, 'status' => 'active', 'joined_at' => now()]);
        MentorInvestment::create(['mentor_id' => $this->mentor->id, 'team_id' => $this->team->id, 'category' => 'prototype', 'amount' => 3000, 'spent_on' => now(),
            'description' => '=HYPERLINK("x") parts', 'mentor_fund_id' => $fund->id]);
        MoneyRequest::create(['team_id' => $this->team->id, 'mentor_id' => $this->mentor->id, 'requested_by' => $this->lead->id, 'category' => 'prototype', 'amount' => 1500,
            'purpose' => 'Pump', 'payee' => 'supplier', 'supplier_name' => 'Joburg Pumps', 'status' => 'received', 'paid_on' => now(), 'paid_at' => now(),
            'bank_details' => ['bank' => 'FNB', 'holder' => 'Joburg Pumps', 'account' => '62000000000', 'branch' => '250655'], 'mentor_fund_id' => $fund->id]);

        // Story 27 Dec: the stake the team agreed, held in the funder's name.
        MentorshipRequest::create(['team_id' => $this->team->id, 'mentor_id' => $this->mentor->id, 'submitted_by' => $this->lead->id, 'status' => 'accepted', 'pitch' => 'x',
            'submitted_at' => now(), 'expires_at' => now(), 'responded_at' => now(), 'offer_terms' => ['ask' => 'equity', 'equityPercent' => 8, 'vestingMonths' => 24]]);

        $page = $this->actingAs($this->admin)->get("/funds/{$fund->id}");
        $page->assertInertia(fn (Assert $p) => $p->where('stakes.0.stake', '8% of the shares, vesting over 24 months')
            ->where('stakes.0.holder', $fund->funderName())->where('stakes.0.when', 'Only if the venture goes to market')
            ->has('periods.months', 12)->has('periods.quarters', 4)->where('periods.months.11.amount', 3000)
            ->where('suppliers.0.supplier', 'Joburg Pumps')->where('suppliers.0.confirmed', true));
        $this->assertStringNotContainsString('62000000000', (string) $page->getContent());

        $csv = $this->actingAs($this->admin)->get("/funds/{$fund->id}/export.csv");
        $csv->assertOk()->assertHeader('Content-Type', 'text/csv; charset=utf-8');
        $this->assertStringContainsString("'=HYPERLINK", (string) $csv->getContent());
        $this->actingAs($this->lead)->get("/funds/{$fund->id}/export.csv")->assertForbidden();

        // The mentor sees their contribution; the funder's admin can open it; an outsider cannot.
        $this->actingAs($this->mentor)->get('/mentor/contribution')->assertInertia(fn (Assert $p) => $p->component('mentorship/contribution')
            ->where('totals.funding', 3000)->where('teams.0.name', 'SolarCool')->where('own', true));
        $this->actingAs($this->admin)->get("/mentors/{$this->mentor->id}/contribution")->assertOk();
        $this->actingAs($this->lead)->get("/mentors/{$this->mentor->id}/contribution")->assertForbidden();
        $this->actingAs($this->mentor)->get('/mentor/contribution.csv')->assertOk();
    }
}
