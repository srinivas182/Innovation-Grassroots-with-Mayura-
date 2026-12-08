<?php

namespace Tests\Feature\Partners;

use App\Models\User;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Listeners\UpdateCommitmentOnSigning;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Legal\Events\LegalDocumentSigned;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Platform\Legal\Models\LegalTemplate;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EscrowTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    private User $investor;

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
            'slug' => 'lima-water', 'legal_name' => 'Lima Water (Pty) Ltd', 'stage' => 'pilot', 'status' => 'live', 'listed_at' => now()]);
        $this->investor = User::factory()->create(['name' => 'Thandi Mokoena', 'mobile' => '+27822220000', 'verified_at' => now()]);
        $this->investor->assignRole('investor');
        InvestorProfile::create(['user_id' => $this->investor->id, 'plan' => 'member', 'onboarded_at' => now()]);
        FicaCheck::create(['user_id' => $this->investor->id, 'status' => 'verified', 'source_of_funds' => 'salary', 'source_details' => 'Engineer at a mine', 'proof_of_address_path' => 'x', 'expires_at' => now()->addYear()]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    private function activate(string $key, array $settings): InvestmentPartner
    {
        $partner = InvestmentPartner::where('key', $key)->firstOrFail();
        $partner->fill(['enabled' => true, ...$settings])->save();
        Partners::assign('escrow', $partner);

        return $partner;
    }

    /** The founders countersign: the listener sets up escrow. */
    private function countersigned(int $amount = 100000, ?User $investor = null): Commitment
    {
        $investor ??= $this->investor;
        $document = LegalDocument::create(['legal_template_version_id' => LegalTemplate::currentFor('commitment_letter')->id, 'venture_id' => $this->venture->id, 'title' => 'Commitment letter', 'body' => 'x', 'body_hash' => 'x', 'parties' => [], 'status' => 'signed']);
        $commitment = Commitment::create(['venture_id' => $this->venture->id, 'user_id' => $investor->id, 'amount' => $amount, 'status' => 'signed', 'legal_document_id' => $document->id]);
        (new UpdateCommitmentOnSigning)->handle(new LegalDocumentSigned($document, $this->founder, true));

        return $commitment->fresh() ?? $commitment;
    }

    private function close(): FundingRound
    {
        $this->actingAs($this->founder)->post(route('investing.founder.round', $this->venture), [
            'price_per_share' => 10, 'holders' => [['name' => 'Ayanda Zulu', 'shares' => 60000]],
        ])->assertSessionHasNoErrors();

        return FundingRound::latest('id')->firstOrFail();
    }

    public function test_without_an_escrow_partner_nothing_changes(): void
    {
        $commitment = $this->countersigned();
        $this->assertSame('countersigned', $commitment->status);
        $this->assertSame(0, EscrowPayment::count());
        $this->close();
        $this->assertSame('closed', $commitment->fresh()?->status);
    }

    public function test_manual_escrow_from_payment_to_release_after_the_round_is_verified(): void
    {
        $this->activate('escrow_com', ['payment_instructions' => "Pay into the Escrow.com trust account 123.\nReference: {reference}", 'fee_percent' => 1]);
        $paid = $this->countersigned(100000);
        $late = $this->countersigned(20000, tap(User::factory()->create(), fn (User $u) => $u->assignRole('investor')));

        $payment = EscrowPayment::where('commitment_id', $paid->id)->sole();
        $this->assertSame(['awaiting_payment', 1000], [$payment->status, $payment->fee]);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->investor->id, 'title' => 'Pay your investment in Lima Water into escrow']);
        $this->actingAs($this->investor)->get('/escrow/'.$payment->reference)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('investing/escrow')->where('payment.instructions', "Pay into the Escrow.com trust account 123.\nReference: {$payment->reference}"));
        $this->actingAs($this->founder)->get('/escrow/'.$payment->reference)->assertNotFound();

        // Staff record what the partner's portal shows.
        $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', $payment), ['action' => 'received'])->assertSessionHasErrors('note');
        $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', $payment), ['action' => 'received', 'note' => 'GE-portal 991'])->assertSessionHasNoErrors();
        $this->assertSame('funds_received', $payment->fresh()?->status);

        // Only the paid commitment counts; the unpaid one lapses and its escrow is cancelled.
        $round = $this->close();
        $this->assertSame(100000, $round->total_raised);
        $this->assertSame(['closed', 'withdrawn'], [$paid->fresh()?->status, $late->fresh()?->status]);
        $this->assertSame('cancelled', EscrowPayment::where('commitment_id', $late->id)->sole()->status);

        // Verification makes the release due; a manual partner's release is recorded by staff.
        $this->actingAs($this->admin)->post(route('investing.admin.deals.verify', $round), ['decision' => 'verify'])->assertSessionHasNoErrors();
        $this->assertSame('release_due', $payment->fresh()?->status);
        $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', $payment), ['action' => 'released', 'note' => 'Paid out 4 Mar'])->assertSessionHasNoErrors();
        $this->assertSame('released', $payment->fresh()?->status);
        $this->assertDatabaseHas('audit_events', ['action' => 'escrow.released']);
        $this->actingAs($this->admin)->get('/admin/escrow')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/escrow')->has('payments', 2));
        $this->actingAs($this->admin)->get('/admin/escrow/export')->assertOk();
    }

    public function test_withdrawing_after_payment_makes_a_refund_due_recorded_from_the_partners_portal(): void
    {
        $this->activate('escrow_com', ['payment_instructions' => 'Pay {reference}']);
        $commitment = $this->countersigned();
        $payment = EscrowPayment::sole();
        $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', $payment), ['action' => 'received', 'note' => 'ok']);

        $this->actingAs($this->investor)->post(route('investing.commitments.withdraw', $commitment))->assertRedirect();
        $this->assertSame('refund_due', $payment->fresh()?->status);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->admin->id, 'title' => 'Escrow refund due: '.$payment->reference]);
        $moderator = tap(User::factory()->create(), fn (User $u) => $u->assignRole('moderator'));
        $this->actingAs($moderator)->post(route('investing.admin.escrow.act', $payment), ['action' => 'refunded', 'note' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', $payment), ['action' => 'refunded', 'note' => 'Escrow.com refund R-55'])->assertSessionHasNoErrors();
        $this->assertSame('refunded', $payment->fresh()?->status);
    }

    public function test_tradesafe_escrow_checkout_unsigned_callbacks_are_checked_and_release_on_verification(): void
    {
        $tradesafe = $this->activate('tradesafe', ['credentials' => ['client_id' => 'abc', 'client_secret' => 'secret', 'agent_token' => 'agent-tok']]);
        $states = ['CREATED', 'FUNDS_RECEIVED', 'FUNDS_RELEASED'];
        $graph = [];
        Http::fake([
            'auth.tradesafe.co.za/*' => Http::response(['access_token' => 'oauth-token']),
            'api-developer.tradesafe.dev/*' => function ($request) use (&$graph, &$states) {
                $query = (string) $request['query'];
                $graph[] = json_decode($request->body(), true);

                return Http::response(['data' => match (true) {
                    str_contains($query, 'tokenCreate') => ['tokenCreate' => ['id' => 'buyer-tok']],
                    str_contains($query, 'transactionCreate') => ['transactionCreate' => ['id' => 'tx-1', 'state' => 'CREATED', 'allocations' => [['id' => 'alloc-1']]]],
                    str_contains($query, 'checkoutLink') => ['checkoutLink' => 'https://pay-sandbox.tradesafe.dev/checkout/abc'],
                    str_contains($query, 'transaction(') => ['transaction' => ['id' => 'tx-1', 'state' => $states[0]]],
                    default => ['allocationStartDelivery' => ['id' => 'alloc-1', 'state' => 'INITIATED']],
                }]);
            },
        ]);

        // No payout account for the venture yet: set-up fails and administrators are told.
        $first = $this->countersigned();
        $payment = EscrowPayment::sole();
        $this->assertSame('setup_failed', $payment->status);
        $this->assertStringContainsString('TradeSafe token', (string) $payment->note);
        $this->actingAs($this->admin)->put(route('investing.admin.escrow.venture', $this->venture), ['escrow_token' => 'seller-tok'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', $payment), ['action' => 'retry'])->assertSessionHasNoErrors();
        $payment->refresh();
        $this->assertSame(['awaiting_payment', 'tx-1', 'alloc-1', 'buyer-tok'], [$payment->status, $payment->external_id, $payment->allocation_id, $payment->buyer_token]);
        $create = collect($graph)->first(fn ($g) => str_contains($g['query'], 'transactionCreate'));
        $this->assertSame([['token' => 'buyer-tok', 'role' => 'BUYER'], ['token' => 'seller-tok', 'role' => 'SELLER']], array_slice($create['variables']['input']['parties']['create'], 0, 2));
        $this->assertSame('AGENT', $create['variables']['input']['parties']['create'][2]['role']);
        $this->assertSame(['ZAR', 100000, $payment->reference], [$create['variables']['input']['currency'], $create['variables']['input']['allocations']['create'][0]['value'], $create['variables']['input']['reference']]);

        // The investor goes to TradeSafe's hosted checkout.
        $this->actingAs($this->investor)->post(route('investing.escrow.pay', $payment->reference))->assertRedirect('https://pay-sandbox.tradesafe.dev/checkout/abc');
        // Staff cannot mark TradeSafe payments received by hand.
        $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', $payment), ['action' => 'received', 'note' => 'x'])->assertSessionHasErrors('payment');

        // A callback claiming funds arrived is checked with the API: still CREATED, so nothing changes.
        $this->post('/webhooks/escrow/tradesafe', ['id' => 'tx-1', 'reference' => $payment->reference, 'state' => 'FUNDS_RECEIVED'])->assertOk();
        $this->assertSame('awaiting_payment', $payment->fresh()?->status);
        array_shift($states);
        $this->post('/webhooks/escrow/tradesafe', ['id' => 'tx-1', 'state' => 'FUNDS_RECEIVED'])->assertOk();
        $this->assertSame('funds_received', $payment->fresh()?->status);
        // Unknown transactions and manual partners are ignored.
        $this->post('/webhooks/escrow/tradesafe', ['id' => 'tx-unknown'])->assertOk();
        $this->post('/webhooks/escrow/escrow_com', ['id' => 'tx-1'])->assertNotFound();

        $round = $this->close();
        $this->assertSame('closed', $first->fresh()?->status);
        $this->actingAs($this->admin)->post(route('investing.admin.deals.verify', $round), ['decision' => 'verify'])->assertSessionHasNoErrors();
        $this->assertSame('released', $payment->fresh()?->status);
        $this->assertTrue(collect($graph)->contains(fn ($g) => str_contains($g['query'], 'allocationAcceptDelivery') && $g['variables']['id'] === 'alloc-1'));
        $this->assertSame($tradesafe->id, $payment->partner_id);
    }
}
