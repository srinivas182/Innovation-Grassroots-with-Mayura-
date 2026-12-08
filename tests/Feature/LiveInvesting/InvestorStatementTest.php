<?php

namespace Tests\Feature\LiveInvesting;

use App\Models\User;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Statements\InvestorStatement;
use App\Modules\Investing\Statements\TaxYear;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InvestorStatementTest extends TestCase
{
    use RefreshDatabase;

    private User $investor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->investor = User::factory()->create(['name' => 'Thandi Mokoena', 'email' => 'thandi@example.test']);
        $this->investor->assignRole('investor');
    }

    public function test_tax_years_run_from_march_to_february(): void
    {
        $this->assertSame(2027, TaxYear::containing(Carbon::parse('2026-03-01 00:30', 'Africa/Johannesburg'))->year);
        $this->assertSame(2026, TaxYear::containing(Carbon::parse('2026-02-28 23:00', 'Africa/Johannesburg'))->year);
        $this->assertSame('2028-02-29', (new TaxYear(2028))->end()->toDateString());
        $this->assertSame('Tax year 2027 (1 March 2026 to 28 February 2027)', (new TaxYear(2027))->label());
    }

    public function test_the_statement_lists_commitments_escrow_and_holdings_with_base_cost(): void
    {
        $this->travelTo(Carbon::parse('2026-06-10 10:00', 'Africa/Johannesburg'));
        $founder = User::factory()->create();
        $team = Team::create(['name' => 'Lima', 'slug' => 'lima', 'created_by' => $founder->id, 'invite_code' => 'LIMA01']);
        $venture = Venture::create(['team_id' => $team->id, 'created_by' => $founder->id, 'kind' => 'market_ready', 'name' => 'Lima Water', 'slug' => 'lima-water', 'stage' => 'pilot', 'status' => 'live']);
        $commitment = Commitment::create(['venture_id' => $venture->id, 'user_id' => $this->investor->id, 'amount' => 100000, 'status' => 'closed']);
        $round = FundingRound::create(['venture_id' => $venture->id, 'status' => 'verified', 'price_per_share' => 10, 'holders_before' => [], 'cap_table' => [
            ['name' => 'Ayanda', 'before' => 90000, 'new' => 0, 'total' => 90000, 'percent' => 90.0, 'investor_id' => null, 'amount' => 0],
            ['name' => 'Thandi Mokoena', 'before' => 0, 'new' => 10000, 'total' => 10000, 'percent' => 10.0, 'investor_id' => $this->investor->id, 'amount' => 100000],
        ], 'total_raised' => 100000, 'closed_at' => now()->addMonth(), 'verified_at' => now()->addMonth()]);
        $commitment->update(['round_id' => $round->id]);
        EscrowPayment::create(['commitment_id' => $commitment->id, 'partner_id' => InvestmentPartner::where('key', 'tradesafe')->value('id'), 'reference' => 'GE-STATEMNT',
            'amount' => 100000, 'status' => 'released', 'paid_at' => now()->addDays(3), 'released_at' => now()->addMonth()]);
        // Someone else's commitment never appears.
        Commitment::create(['venture_id' => $venture->id, 'user_id' => User::factory()->create()->id, 'amount' => 999, 'status' => 'closed']);

        $this->assertSame([2027], InvestorStatement::years($this->investor));
        $data = (new InvestorStatement($this->investor, new TaxYear(2027)))->data();
        $this->assertSame([100000, 100000, 0, 100000, 100000], array_values($data['totals']));
        $this->assertSame(['Paid into escrow (TradeSafe)', 'Released to the venture'], array_column($data['escrow'], 'what'));
        $this->assertSame([['venture' => 'Lima Water', 'round' => '10 Jul 2026', 'shares' => 10000, 'price' => 'R10', 'baseCost' => 100000, 'percent' => 10.0, 'estimate' => 100000]], $data['holdings']);

        $this->actingAs($this->investor)->get('/investor/statements')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('investing/statements')->where('years.0.year', 2027)->where('years.0.complete', false)->where('current.paidIn', 100000));
        $pdf = $this->actingAs($this->investor)->get('/investor/statements/2027')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());
        $this->actingAs($this->investor)->get('/investor/statements/2025')->assertNotFound();
        $this->assertDatabaseHas('audit_events', ['action' => 'statement.downloaded']);

        // On 1 March investors with activity in the year just ended are told.
        $this->travelTo(Carbon::parse('2027-03-01 09:30', 'Africa/Johannesburg'));
        $this->artisan('statements:annual')->assertSuccessful()->expectsOutputToContain('Told 1 investors.');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->investor->id, 'title' => 'Your investment statement for tax year 2027 is ready']);
    }
}
