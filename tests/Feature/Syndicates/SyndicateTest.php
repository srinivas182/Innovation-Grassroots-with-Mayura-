<?php

namespace Tests\Feature\Syndicates;

use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\Syndicate;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\AngelAcademySeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SyndicateTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    private User $admin;

    private User $lead;

    private Venture $venture;

    private int $mobile = 100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->seed(AngelAcademySeeder::class);
        Storage::fake('documents');
        $this->founder = User::factory()->create(['name' => 'Ayanda Zulu', 'mobile' => '+27821110000', 'mobile_verified_at' => now()]);
        $this->founder->assignRole('founder');
        $team = Team::create(['name' => 'Lima', 'slug' => 'lima', 'created_by' => $this->founder->id, 'invite_code' => 'LIMA01']);
        $team->members()->attach($this->founder->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->venture = Venture::create(['team_id' => $team->id, 'created_by' => $this->founder->id, 'kind' => 'market_ready', 'name' => 'Lima Water',
            'slug' => 'lima-water', 'legal_name' => 'Lima Water (Pty) Ltd', 'stage' => 'pilot', 'status' => 'live', 'listed_at' => now()]);
        Pitch::create(['venture_id' => $this->venture->id, 'status' => 'listed', 'deal_type' => 'equity', 'amount' => 500000]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->lead = $this->investor('Lerato Lead');
    }

    private function investor(string $name, bool $fica = true): User
    {
        $user = User::factory()->create(['name' => $name, 'verified_at' => now(), 'mobile' => '+27822220'.($this->mobile++), 'mobile_verified_at' => now()]);
        $user->assignRole('investor');
        InvestorProfile::create(['user_id' => $user->id, 'plan' => 'member', 'onboarded_at' => now()]);
        if ($fica) {
            FicaCheck::create(['user_id' => $user->id, 'status' => 'verified', 'source_of_funds' => 'salary', 'source_details' => 'Engineer', 'proof_of_address_path' => 'x', 'expires_at' => now()->addYear()]);
        }

        return $user;
    }

    private function goLive(): void
    {
        SiteSettings::set('deals', ['commitments_enabled' => true, 'legal_signoff_by' => 'Example Attorneys', 'legal_signoff_on' => '2026-12-01', 'minimum' => 1000]);
        $escrow = InvestmentPartner::where('key', 'escrow_com')->firstOrFail();
        $escrow->update(['enabled' => true, 'payment_instructions' => 'Pay {reference}']);
        Partners::assign('escrow', $escrow);
        $nominee = InvestmentPartner::where('key', 'gogetta')->firstOrFail();
        $nominee->update(['enabled' => true]);
        Partners::assign('nominee', $nominee);
    }

    private function qualify(User $lead): void
    {
        app(IssueCertificate::class)->handle($lead, Course::where('slug', 'angel-investor-academy')->firstOrFail());
        $other = Venture::create(['created_by' => $this->founder->id, 'kind' => 'market_ready', 'name' => 'Earlier', 'slug' => 'earlier', 'stage' => 'pilot', 'status' => 'live']);
        $round = FundingRound::create(['venture_id' => $other->id, 'status' => 'verified', 'price_per_share' => 1, 'holders_before' => [], 'cap_table' => [], 'total_raised' => 10000, 'closed_at' => now(), 'verified_at' => now()]);
        Commitment::create(['venture_id' => $other->id, 'user_id' => $lead->id, 'amount' => 10000, 'status' => 'closed', 'round_id' => $round->id]);
    }

    private function open(array $overrides = []): Syndicate
    {
        $this->actingAs($this->lead)->post(route('investing.syndicates.store'), [
            'name' => 'Lima Angels', 'venture_id' => $this->venture->id, 'target' => 100000, 'minimum_ticket' => 5000, 'carry_percent' => 15,
            'closes_at' => now()->addDays(30)->toDateString(), 'terms' => 'Water for 10 000 homes.', ...$overrides,
        ])->assertSessionHasNoErrors();

        return Syndicate::latest('id')->firstOrFail();
    }

    /** Backs with the agreement signed by one-time code; returns the backing. */
    private function backAndSign(Syndicate $syndicate, User $backer, int $amount): Commitment
    {
        $this->actingAs($backer)->post(route('investing.syndicates.back', $syndicate), ['amount' => $amount, 'risks' => true])->assertRedirect();
        $commitment = Commitment::where('syndicate_id', $syndicate->id)->where('user_id', $backer->id)->latest('id')->firstOrFail();
        $document = LegalDocument::findOrFail($commitment->legal_document_id);
        $this->actingAs($backer)->post(route('investing.sign-code'), ['channel' => 'sms']);
        $sent = app(FakeMessaging::class)->sentTo((string) $backer->mobile);
        preg_match('/(?<!\d)\d{6}(?!\d)/', json_encode(end($sent)) ?: '', $m);
        $this->actingAs($backer)->post(route('platform.legal.sign', $document), ['agree' => true, 'code' => $m[0]])->assertSessionHasNoErrors();

        return $commitment->fresh() ?? $commitment;
    }

    public function test_only_a_qualifying_lead_can_open_a_syndicate_within_the_limits(): void
    {
        $this->goLive();
        $this->actingAs($this->lead)->get('/investor/syndicates')->assertInertia(fn (Assert $page) => $page->where('available', true)->where('cannotLead', 'Complete the Angel Investor Academy to lead a syndicate.'));
        $this->actingAs($this->lead)->post(route('investing.syndicates.store'), ['name' => 'x'])->assertForbidden();

        $this->qualify($this->lead);
        $this->actingAs($this->lead)->get('/investor/syndicates/new')->assertInertia(fn (Assert $page) => $page->component('investing/syndicate')->where('maxCarry', 20)->where('nominee', 'GoGetta (Grovest)'));
        $base = ['name' => 'Lima Angels', 'venture_id' => $this->venture->id, 'target' => 100000, 'minimum_ticket' => 5000, 'carry_percent' => 15, 'closes_at' => now()->addDays(30)->toDateString()];
        $this->actingAs($this->lead)->post(route('investing.syndicates.store'), ['carry_percent' => 25] + $base)->assertSessionHasErrors('carry_percent');
        $this->actingAs($this->lead)->post(route('investing.syndicates.store'), ['minimum_ticket' => 4000] + $base)->assertSessionHasErrors('minimum_ticket');
        $syndicate = $this->open();
        $this->assertSame(['open', 'lima-angels', 'gogetta'], [$syndicate->status, $syndicate->slug, $syndicate->nominee?->key]);
        $this->assertDatabaseHas('audit_events', ['action' => 'syndicate.opened']);
    }

    public function test_backers_pay_into_escrow_and_the_syndicate_is_one_line_held_by_the_nominee(): void
    {
        $this->goLive();
        $this->qualify($this->lead);
        $syndicate = $this->open();
        $noFica = $this->investor('No Fica', false);
        $this->actingAs($noFica)->post(route('investing.syndicates.back', $syndicate), ['amount' => 10000, 'risks' => true])->assertSessionHasErrors('amount');
        $thandi = $this->investor('Thandi Mokoena');
        $this->actingAs($thandi)->post(route('investing.syndicates.back', $syndicate), ['amount' => 3000, 'risks' => true])->assertSessionHasErrors('amount');
        $this->actingAs($thandi)->post(route('investing.syndicates.back', $syndicate), ['amount' => 200000, 'risks' => true])->assertSessionHasErrors('amount');

        $a = $this->backAndSign($syndicate, $thandi, 20000);
        $b = $this->backAndSign($syndicate, $this->investor('Sipho Dube'), 10000);
        $unpaid = $this->backAndSign($syndicate, $this->investor('Late Backer'), 5000);
        $this->assertSame('countersigned', $a->status);
        $this->assertStringContainsString('GoGetta (Grovest)', LegalDocument::findOrFail($a->legal_document_id)->body);
        $this->assertSame(3, EscrowPayment::count());
        foreach ([$a, $b] as $c) {
            $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', EscrowPayment::where('commitment_id', $c->id)->sole()), ['action' => 'received', 'note' => 'ok']);
        }
        $this->actingAs($this->lead)->get('/syndicates/lima-angels')->assertInertia(fn (Assert $page) => $page->component('investing/syndicate-show')
            ->where('syndicate.committed', 35000)->where('syndicate.inEscrow', 30000)->has('backers', 3)->where('syndicate.leadRecord.academy', true));
        $this->actingAs($thandi)->get('/syndicates/lima-angels')->assertInertia(fn (Assert $page) => $page->has('backers', 0)->where('mine.amount', 20000));

        $this->actingAs($this->lead)->post(route('investing.syndicates.close', $syndicate))->assertSessionHasNoErrors();
        $this->actingAs($this->investor('Too Late'))->post(route('investing.syndicates.back', $syndicate), ['amount' => 5000, 'risks' => true])->assertSessionHasErrors('amount');

        $this->actingAs($this->founder)->post(route('investing.founder.round', $this->venture), ['price_per_share' => 10, 'holders' => [['name' => 'Ayanda Zulu', 'shares' => 97000]]])->assertSessionHasNoErrors();
        $round = FundingRound::where('venture_id', $this->venture->id)->firstOrFail();
        $this->assertSame(30000, $round->total_raised);
        $line = collect($round->cap_table)->firstWhere('syndicate_id', $syndicate->id);
        $this->assertSame(['Lima Angels syndicate (held by GoGetta (Grovest))', 3000, null, 30000], [$line['name'], $line['new'], $line['investor_id'], $line['amount']]);
        $this->assertCount(2, $round->cap_table);
        $this->assertSame('withdrawn', $unpaid->fresh()?->status);

        $this->actingAs($this->admin)->post(route('investing.admin.deals.verify', $round), ['decision' => 'verify'])->assertSessionHasNoErrors();
        $this->assertSame('invested', $syndicate->fresh()?->status);
        $this->assertSame(['release_due', 'release_due'], EscrowPayment::whereIn('commitment_id', [$a->id, $b->id])->pluck('status')->all());
        $this->assertDatabaseHas('user_notifications', ['user_id' => $thandi->id, 'title' => 'Lima Angels is invested in Lima Water']);

        $this->actingAs($this->admin)->put(route('investing.admin.syndicates.nominee', $syndicate), ['nominee_reference' => 'GG-NOM-7781'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get('/admin/syndicates')->assertInertia(fn (Assert $page) => $page->where('syndicates.0.nomineeReference', 'GG-NOM-7781'));
    }

    public function test_cancelling_refunds_paid_backers_and_ends_unpaid_backings(): void
    {
        $this->goLive();
        $this->qualify($this->lead);
        $syndicate = $this->open();
        $paid = $this->backAndSign($syndicate, $this->investor('Paid Backer'), 10000);
        $unpaid = $this->backAndSign($syndicate, $this->investor('Unpaid Backer'), 10000);
        $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', EscrowPayment::where('commitment_id', $paid->id)->sole()), ['action' => 'received', 'note' => 'ok']);

        $stranger = $this->investor('Stranger');
        $this->actingAs($stranger)->post(route('investing.syndicates.cancel', $syndicate), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->lead)->post(route('investing.syndicates.cancel', $syndicate), ['reason' => 'The founders changed the terms.'])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 'refund_due', 'cancelled'], [$syndicate->fresh()?->status, EscrowPayment::where('commitment_id', $paid->id)->sole()->status, EscrowPayment::where('commitment_id', $unpaid->id)->sole()->status]);
        $this->assertSame(['withdrawn', 'withdrawn'], [$paid->fresh()?->status, $unpaid->fresh()?->status]);
    }
}
