<?php

namespace Tests\Feature\LiveInvesting;

use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Investing\Escrow\Escrow;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Investing\Support\DealSettings;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SuccessFeeTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    private User $admin;

    private Venture $venture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->founder = User::factory()->create(['name' => 'Ayanda Zulu']);
        $this->founder->assignRole('founder');
        $team = Team::create(['name' => 'Lima', 'slug' => 'lima', 'created_by' => $this->founder->id, 'invite_code' => 'LIMA01']);
        $team->members()->attach($this->founder->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->venture = Venture::create(['team_id' => $team->id, 'created_by' => $this->founder->id, 'kind' => 'market_ready', 'name' => 'Lima Water',
            'slug' => 'lima-water', 'legal_name' => 'Lima Water (Pty) Ltd', 'cipc_number' => '2021/123456/07', 'stage' => 'pilot', 'status' => 'live', 'listed_at' => now()]);
        $this->venture->forceFill(['escrow_token' => 'seller-tok'])->save();
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    private function commitment(int $amount): Commitment
    {
        $investor = tap(User::factory()->create(), fn (User $u) => $u->assignRole('investor'));

        return Commitment::create(['venture_id' => $this->venture->id, 'user_id' => $investor->id, 'amount' => $amount, 'status' => 'countersigned']);
    }

    public function test_the_rate_defaults_to_five_percent_and_administrators_can_change_it(): void
    {
        $this->assertSame(5.0, DealSettings::all()['success_fee_percent']);
        $this->assertSame(5000, DealSettings::successFee(100000));
        $this->actingAs($this->admin)->put(route('investing.admin.deals.settings'), ['commitments_enabled' => false, 'minimum' => 1000, 'success_fee_percent' => 25])->assertSessionHasErrors('success_fee_percent');
        $this->actingAs($this->admin)->put(route('investing.admin.deals.settings'), ['commitments_enabled' => false, 'minimum' => 1000, 'success_fee_percent' => 4.5])->assertSessionHasNoErrors();
        $this->assertSame(4500, DealSettings::successFee(100000));
        // Saving without the field keeps the rate.
        $this->actingAs($this->admin)->put(route('investing.admin.deals.settings'), ['commitments_enabled' => false, 'minimum' => 2000])->assertSessionHasNoErrors();
        $this->assertSame(4.5, DealSettings::all()['success_fee_percent']);
    }

    public function test_a_manual_partner_release_invoices_the_venture_for_the_success_fee_with_vat(): void
    {
        SiteSettings::set('billing', ['vat_registered' => true, 'vat_rate' => 15, 'prices_include_vat' => true, 'legal_name' => 'Grassroots Enterprise (Pty) Ltd', 'invoice_prefix' => 'GE']);
        $partner = InvestmentPartner::where('key', 'escrow_com')->firstOrFail();
        $partner->update(['enabled' => true, 'payment_instructions' => 'Pay {reference}', 'fee_percent' => 1]);
        Partners::assign('escrow', $partner);

        $payment = app(Escrow::class)->open($this->commitment(200000));
        $this->assertNotNull($payment);
        $this->assertSame([2000, 10000, 188000], [$payment->fee, $payment->success_fee, $payment->net()]);
        // A later change of rate does not touch a payment already set up.
        SiteSettings::set('deals', ['success_fee_percent' => 8]);
        $payment->update(['status' => 'funds_received']);
        app(Escrow::class)->released($payment->fresh() ?? $payment, $this->admin);

        $invoice = Invoice::findOrFail($payment->fresh()?->success_fee_invoice_id);
        $this->assertSame(['success', 1000000, 130435, $this->founder->id], [$invoice->kind, $invoice->total_cents, $invoice->vat_cents, $invoice->user_id]);
        $this->assertStringStartsWith('GE-', (string) $invoice->number);
        $this->assertSame('Lima Water (Pty) Ltd', $invoice->buyer['name']);
        $this->assertStringContainsString('Success fee 5% on R200 000 released to Lima Water', $invoice->description);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->founder->id, 'title' => 'New invoice: '.$invoice->description]);

        $this->actingAs($this->founder)->get('/ventures/lima-water/investors')->assertInertia(fn (Assert $page) => $page
            ->where('fees.released', 200000)->where('fees.partnerFees', 2000)->where('fees.successFees', 10000)->where('fees.net', 188000));
    }

    public function test_tradesafe_deducts_the_success_fee_as_the_platforms_agent_fee_and_no_invoice_is_raised(): void
    {
        $partner = InvestmentPartner::where('key', 'tradesafe')->firstOrFail();
        $partner->update(['enabled' => true, 'credentials' => ['client_id' => 'abc', 'client_secret' => 'secret', 'agent_token' => 'agent-tok']]);
        Partners::assign('escrow', $partner);
        $graph = [];
        Http::fake([
            'auth.tradesafe.co.za/*' => Http::response(['access_token' => 'oauth-token']),
            'api-developer.tradesafe.dev/*' => function ($request) use (&$graph) {
                $graph[] = json_decode($request->body(), true);

                return Http::response(['data' => match (true) {
                    str_contains((string) $request['query'], 'tokenCreate') => ['tokenCreate' => ['id' => 'buyer-tok']],
                    str_contains((string) $request['query'], 'transactionCreate') => ['transactionCreate' => ['id' => 'tx-1', 'state' => 'CREATED', 'allocations' => [['id' => 'alloc-1']]]],
                    default => ['allocationAcceptDelivery' => ['id' => 'alloc-1', 'state' => 'DELIVERED']],
                }]);
            },
        ]);
        $payment = app(Escrow::class)->open($this->commitment(100000));
        $this->assertSame('awaiting_payment', $payment?->status);
        $create = collect($graph)->first(fn ($g) => str_contains($g['query'], 'transactionCreate'));
        $this->assertSame(['token' => 'agent-tok', 'role' => 'AGENT', 'fee' => 5, 'feeType' => 'PERCENT', 'feeAllocation' => 'SELLER'], $create['variables']['input']['parties']['create'][2]);

        $payment?->update(['status' => 'funds_received']);
        app(Escrow::class)->released($payment->fresh() ?? $payment);
        $this->assertNull($payment->fresh()?->success_fee_invoice_id);
        $this->assertSame(0, Invoice::count());
    }

    public function test_no_agent_party_and_no_invoice_when_the_rate_is_zero(): void
    {
        SiteSettings::set('deals', ['success_fee_percent' => 0]);
        $partner = InvestmentPartner::where('key', 'escrow_com')->firstOrFail();
        $partner->update(['enabled' => true, 'payment_instructions' => 'Pay {reference}']);
        Partners::assign('escrow', $partner);
        $payment = app(Escrow::class)->open($this->commitment(50000));
        $payment?->update(['status' => 'funds_received']);
        app(Escrow::class)->released($payment->fresh() ?? $payment, $this->admin);
        $this->assertSame([0, 0], [EscrowPayment::sole()->success_fee, Invoice::count()]);
    }
}
