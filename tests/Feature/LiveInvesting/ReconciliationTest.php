<?php

namespace Tests\Feature\LiveInvesting;

use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Investing\Escrow\Escrow;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Escrow\Reconciliation;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Statements\VentureStatement;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    private User $admin;

    private Venture $venture;

    private InvestmentPartner $tradesafe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->founder = User::factory()->create();
        $this->founder->assignRole('founder');
        $team = Team::create(['name' => 'Lima', 'slug' => 'lima', 'created_by' => $this->founder->id, 'invite_code' => 'LIMA01']);
        $team->members()->attach($this->founder->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->venture = Venture::create(['team_id' => $team->id, 'created_by' => $this->founder->id, 'kind' => 'market_ready', 'name' => 'Lima Water', 'slug' => 'lima-water',
            'legal_name' => 'Lima Water (Pty) Ltd', 'stage' => 'pilot', 'status' => 'live', 'listed_at' => now()]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->tradesafe = InvestmentPartner::where('key', 'tradesafe')->firstOrFail();
        $this->tradesafe->update(['enabled' => true, 'credentials' => ['client_id' => 'abc', 'client_secret' => 'secret', 'agent_token' => 'agent']]);
    }

    private function payment(string $status, string $external, ?InvestmentPartner $partner = null, int $amount = 100000): EscrowPayment
    {
        $investor = tap(User::factory()->create(['name' => 'Investor '.$external]), fn (User $u) => $u->assignRole('investor'));
        $commitment = Commitment::create(['venture_id' => $this->venture->id, 'user_id' => $investor->id, 'amount' => $amount, 'status' => 'closed']);

        return EscrowPayment::create(['commitment_id' => $commitment->id, 'partner_id' => ($partner ?? $this->tradesafe)->id, 'reference' => 'GE-'.strtoupper(str_pad($external, 8, 'X')),
            'amount' => $amount, 'fee' => 1500, 'success_fee_percent' => 5, 'success_fee' => 5000, 'status' => $status, 'external_id' => $external, 'allocation_id' => 'a-'.$external]);
    }

    public function test_daily_reconciliation_applies_progress_and_flags_disagreements_for_staff(): void
    {
        $paid = $this->payment('awaiting_payment', 'tx1');      // partner now has the money: applied
        $held = $this->payment('funds_received', 'tx2');        // agree
        $ghost = $this->payment('funds_received', 'tx3');       // partner says it never arrived: flagged
        $refunded = $this->payment('refunded', 'tx4');          // partner still holds money we recorded as refunded: flagged
        $states = ['tx1' => 'FUNDS_RECEIVED', 'tx2' => 'FUNDS_DEPOSITED', 'tx3' => 'CREATED', 'tx4' => 'FUNDS_RECEIVED'];
        Http::fake([
            'auth.tradesafe.co.za/*' => Http::response(['access_token' => 'oauth-token']),
            'api-developer.tradesafe.dev/*' => function ($request) use (&$states) {
                $id = json_decode($request->body(), true)['variables']['id'];

                return Http::response(['data' => ['transaction' => ['id' => $id, 'state' => $states[$id]]]]);
            },
        ]);

        $this->artisan('escrow:reconcile')->assertSuccessful()->expectsOutputToContain('Checked 4, flagged 2');
        $this->assertSame(['funds_received', null], [$paid->fresh()?->status, $paid->fresh()?->mismatch]);
        $this->assertNull($held->fresh()?->mismatch);
        $this->assertStringContainsString('the partner reports CREATED', (string) $ghost->fresh()?->mismatch);
        $this->assertSame('funds_received', $ghost->fresh()?->status);
        $this->assertNotNull($refunded->fresh()?->mismatch);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->admin->id, 'title' => '2 escrow payment(s) do not match the partner']);

        // Flagged payments come first for staff; the alert is not repeated for the same disagreement.
        $this->actingAs($this->admin)->get('/admin/escrow')->assertInertia(fn (Assert $page) => $page->whereNot('payments.0.mismatch', null)->whereNot('payments.1.mismatch', null));
        $this->artisan('escrow:reconcile')->assertSuccessful();
        $this->assertSame(1, UserNotification::where('user_id', $this->admin->id)->where('title', 'like', '%do not match%')->count());

        // Once they agree, the flag clears.
        $states['tx3'] = 'FUNDS_RECEIVED';
        $this->assertNull((new Reconciliation(app(Escrow::class)))->mismatch('funds_received', 'funds_received', 'FUNDS_RECEIVED'));
    }

    public function test_manual_partners_are_not_reconciled_and_an_unreachable_partner_fails_the_job(): void
    {
        $manual = InvestmentPartner::where('key', 'escrow_com')->firstOrFail();
        $this->payment('funds_received', 'm1', $manual);
        $this->payment('funds_received', 'tx9');
        Http::fake(['auth.tradesafe.co.za/*' => Http::response(['error' => 'down'], 503)]);
        $this->artisan('escrow:reconcile')->assertFailed()->expectsOutputToContain('Checked 0, flagged 0, could not reach the partner for 1');
    }

    public function test_founders_download_a_funding_statement_with_fees_and_net(): void
    {
        SiteSettings::set('billing', ['vat_registered' => false, 'invoice_prefix' => 'GE']);
        $manual = InvestmentPartner::where('key', 'escrow_com')->firstOrFail();
        $viaTradesafe = $this->payment('funds_received', 'tx5');
        $viaManual = $this->payment('funds_received', 'mm', $manual, 200000);
        app(Escrow::class)->released($viaTradesafe);
        app(Escrow::class)->released($viaManual, $this->admin);

        $data = (new VentureStatement($this->venture))->data();
        $this->assertSame(['Deducted at payout', 'Invoice GE-'.now()->format('Y').'-'.str_pad((string) $viaManual->fresh()?->success_fee_invoice_id, 6, '0', STR_PAD_LEFT)], array_column($data['payments'], 'how'));
        // TradeSafe: 100 000 − 1 500 − 5 000; manual: 200 000 − 1 500 (success fee invoiced separately).
        $this->assertSame([93500, 198500], array_column($data['payments'], 'net'));
        $this->assertSame(['released' => 300000, 'partnerFees' => 3000, 'successFees' => 10000, 'invoiced' => 5000, 'net' => 292000], $data['totals']);

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get('/ventures/lima-water/statement')->assertForbidden();
        $pdf = $this->actingAs($this->founder)->get('/ventures/lima-water/statement')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());
    }
}
