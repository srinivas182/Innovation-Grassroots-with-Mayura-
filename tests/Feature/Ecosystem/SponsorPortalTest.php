<?php

namespace Tests\Feature\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Rewards\ChapterReward;
use App\Modules\Ecosystem\Rewards\FakePayoutDriver;
use App\Modules\Ecosystem\Rewards\PayoutDetail;
use App\Modules\Ecosystem\Rewards\PayoutDriver;
use App\Modules\Ecosystem\Rewards\PayoutRun;
use App\Modules\Ecosystem\Sponsors\SponsorProfile;
use App\Modules\Identity\Support\TwoStep;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Investing\Partners\TradeSafeClient;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** S23.2 Sponsor organisations: linked by staff, fund chapters, see ambassadors who agreed, and set their profile. */
class SponsorPortalTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $chapter;

    private Organisation $department;

    private User $admin;

    private User $chair;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->chapter = Organisation::create(['name' => 'Wits Enactus', 'slug' => 'wits-enactus', 'type' => 'campus_chapter', 'verified_at' => now()]);
        $this->department = Organisation::create(['name' => 'Gauteng Department of Economic Development', 'slug' => 'gauteng-ded', 'type' => 'government_department', 'verified_at' => now()]);
        $this->chair = User::factory()->create();
        $this->chapter->members()->attach($this->chair->id, ['role' => 'admin']);
        $this->officer = User::factory()->create(['name' => 'Thandi Officer']);
        $this->department->members()->attach($this->officer->id, ['role' => 'admin']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->app->instance(PayoutDriver::class, new FakePayoutDriver);
    }

    private function ambassador(string $name, int $verifiedLastMonth): User
    {
        $person = User::factory()->create(['name' => $name, 'mobile' => '+2782'.random_int(1000000, 9999999), 'mobile_verified_at' => now()]);
        $person->assignRole('campus_ambassador');
        ReferralCode::create(['user_id' => $person->id, 'organisation_id' => $this->chapter->id, 'code' => strtolower(substr($name, 0, 4)).random_int(1000, 9999)]);
        foreach (range(1, $verifiedLastMonth) as $i) {
            User::factory()->create(['referred_by' => $person->id, 'referred_organisation_id' => $this->chapter->id, 'mobile_verified_at' => now()->subMonthNoOverflow()->startOfMonth()->addDays(2)]);
        }

        return $person;
    }

    public function test_staff_link_a_sponsor_who_funds_the_chapter_and_sees_ambassadors_who_agreed(): void
    {
        $this->assertFalse(TwoStep::isRequiredFor(User::factory()->create()));
        $this->actingAs($this->officer)->get('/sponsor')->assertForbidden();
        $this->actingAs($this->chair)->post('/admin/ambassador-sponsors', ['chapter' => 'wits-enactus', 'sponsor' => 'gauteng-ded'])->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/ambassador-sponsors', ['chapter' => 'wits-enactus', 'sponsor' => 'gauteng-ded'])->assertSessionHasNoErrors();
        $this->assertSame($this->department->id, ChapterReward::where('organisation_id', $this->chapter->id)->value('sponsor_organisation_id'));
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->officer->id]);

        // The department's officer now has the sponsor portal and two-step login.
        $this->assertTrue(TwoStep::isRequiredFor($this->officer));
        $this->actingAs($this->officer)->put('/sponsor/gauteng-ded/chapters/wits-enactus', ['enabled' => true, 'rand_per_point' => 2, 'monthly_cap' => 100])->assertSessionHasNoErrors();
        $this->assertTrue(ChapterReward::where('organisation_id', $this->chapter->id)->value('enabled'));

        // The chapter keeps only its default payout once a sponsor organisation sets the funding.
        $this->actingAs($this->chair)->put('/organisations/wits-enactus/rewards', ['enabled' => false, 'rand_per_point' => 9, 'monthly_cap' => 9, 'default_method' => 'eft'])->assertSessionHasNoErrors();
        $settings = ChapterReward::where('organisation_id', $this->chapter->id)->sole();
        $this->assertSame([true, 200, 100, 'eft'], [$settings->enabled, $settings->cents_per_point, $settings->monthly_cap, $settings->default_method]);

        $kamo = $this->ambassador('Kamo Agreed', 3);
        $this->ambassador('Lindi Private', 4);
        $this->actingAs($kamo)->put('/ambassador/payout-details', ['method' => 'eft', 'holder' => 'K M', 'bank' => 'FNB', 'account' => '62000000001', 'branch' => '250655',
            'share_with_sponsor' => true])->assertSessionHasNoErrors();
        $this->assertNotNull(PayoutDetail::where('user_id', $kamo->id)->value('share_with_sponsor_at'));

        $this->artisan('ambassadors:payout-runs')->assertSuccessful();
        $run = PayoutRun::sole();
        $this->assertSame($this->department->id, $run->sponsor_organisation_id);
        $this->assertSame('Gauteng Department of Economic Development', $run->sponsor_name);
        $lines = $run->lines()->with('user')->get()->keyBy(fn ($l) => $l->user->name);
        $this->assertSame('pending', $lines['Kamo Agreed']->status);
        $this->assertSame('held', $lines['Lindi Private']->status);

        $this->actingAs($this->officer)->get('/sponsor')->assertOk()->assertInertia(fn ($page) => $page->component('sponsor/portal')
            ->where('sponsor.isAdmin', true)
            ->where('chapters.0.ambassadors', fn ($a) => collect($a)->pluck('name')->filter()->values()->all() === ['Kamo Agreed'] && count($a) === 2)
            ->where('chapters.0.totals.signups', 7)
            ->where('impact.total', 'under 5')
            ->where('runs.0.id', $run->id));
        // Names only, never contact or bank details.
        $page = $this->actingAs($this->officer)->get('/sponsor')->getContent();
        $this->assertStringNotContainsString((string) $kamo->mobile, (string) $page);
        $this->assertStringNotContainsString('62000000001', (string) $page);
        $this->actingAs($this->officer)->get('/admin/ambassador-payouts/'.$run->id.'/statement.xlsx')->assertOk();

        $this->actingAs($this->officer)->put('/sponsor/gauteng-ded/profile', ['auto_approve' => true, 'finance_email' => 'finance@ded.gov.za', 'monthly_budget' => 5000])->assertSessionHasNoErrors();
        $this->assertTrue(SponsorProfile::where('organisation_id', $this->department->id)->value('auto_approve'));

        // Other organisations' staff see nothing.
        $other = User::factory()->create();
        $this->actingAs($other)->get('/sponsor?o=gauteng-ded')->assertForbidden();
        $this->actingAs($other)->put('/sponsor/gauteng-ded/profile', ['auto_approve' => false])->assertForbidden();
        $this->actingAs($other)->get('/admin/ambassador-payouts/'.$run->id.'/statement.xlsx')->assertForbidden();
    }

    /** A linked, funded chapter with one ambassador who agreed and gave bank details, and last month's run drafted. */
    private function fundedRun(string $bank = 'Capitec', bool $autoApprove = false): PayoutRun
    {
        $this->actingAs($this->admin)->post('/admin/ambassador-sponsors', ['chapter' => 'wits-enactus', 'sponsor' => 'gauteng-ded']);
        $this->actingAs($this->officer)->put('/sponsor/gauteng-ded/chapters/wits-enactus', ['enabled' => true, 'rand_per_point' => 2, 'monthly_cap' => 100]);
        $this->actingAs($this->officer)->put('/sponsor/gauteng-ded/profile', ['auto_approve' => $autoApprove, 'finance_email' => 'finance@ded.gov.za']);
        $kamo = $this->ambassador('Kamo Agreed', 3);
        $this->actingAs($kamo)->put('/ambassador/payout-details', ['method' => 'airtime', 'share_with_sponsor' => true]);
        $this->actingAs($kamo)->put('/ambassador/payout-details', ['method' => 'eft', 'holder' => 'K M', 'bank' => $bank, 'account' => '62000000001', 'branch' => '250655']);
        $this->ambassador('Sipho NoBank', 2);
        PayoutDetail::updateOrCreate(['user_id' => User::where('name', 'Sipho NoBank')->value('id')], ['method' => 'airtime', 'share_with_sponsor_at' => now()]);
        $this->artisan('ambassadors:payout-runs')->assertSuccessful();

        return PayoutRun::sole();
    }

    public function test_staff_check_the_sponsor_approves_pays_into_escrow_and_staff_release(): void
    {
        $run = $this->fundedRun();
        // First key: staff. Escrow pays by bank transfer, so the ambassador without bank details is held now.
        $this->actingAs($this->admin)->post('/admin/ambassador-payouts/'.$run->id.'/approve')->assertSessionHasNoErrors();
        $run->refresh();
        $this->assertSame(['awaiting_sponsor', 'escrow', 60], [$run->status, $run->funding, $run->total]);
        $lines = $run->lines()->with('user')->get()->keyBy(fn ($l) => $l->user->name);
        $this->assertSame(['pending', 'eft'], [$lines['Kamo Agreed']->status, $lines['Kamo Agreed']->method]);
        $this->assertSame('held', $lines['Sipho NoBank']->status);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->officer->id, 'action_url' => '/sponsor?o=gauteng-ded']);

        // Second key: only the sponsor's administrators, never platform staff or the chapter.
        $this->actingAs($this->admin)->post('/sponsor/runs/'.$run->id.'/approve')->assertForbidden();
        $this->actingAs($this->chair)->post('/sponsor/runs/'.$run->id.'/approve')->assertForbidden();
        $this->actingAs($this->officer)->get('/sponsor')->assertInertia(fn ($page) => $page->where('runs.0.payees.0.name', 'Kamo Agreed')->where('runs.0.payees.0.amount', 60));
        $this->actingAs($this->officer)->post('/sponsor/runs/'.$run->id.'/approve')->assertSessionHasNoErrors();
        $run->refresh();
        $this->assertSame(['awaiting_funds', $this->officer->id], [$run->status, $run->sponsor_approved_by]);
        $this->assertStringStartsWith('FAKE-', (string) $run->escrow_external_id);
        $this->assertSame('GE-AMB-'.str_pad((string) $run->id, 6, '0', STR_PAD_LEFT), $run->escrow_reference);

        // No payment yet; then the test payment (outside production only) and the scheduled check.
        $this->actingAs($this->officer)->post('/sponsor/runs/'.$run->id.'/check-payment')->assertSessionHas('status', fn ($m) => str_contains($m, 'not received'));
        $this->actingAs($this->admin)->post('/admin/ambassador-payouts/'.$run->id.'/release')->assertStatus(409);
        $this->actingAs($this->officer)->post('/sponsor/runs/'.$run->id.'/test-payment')->assertSessionHasNoErrors();
        $this->assertSame('funded', $run->fresh()?->status);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->admin->id, 'title' => 'Gauteng Department of Economic Development paid R60 into escrow']);

        $this->actingAs($this->admin)->post('/admin/ambassador-payouts/'.$run->id.'/release')->assertSessionHasNoErrors();
        $run->refresh();
        $this->assertSame(['completed', $this->admin->id], [$run->status, $run->released_by]);
        $this->assertSame(['paid', $run->escrow_reference], [$lines['Kamo Agreed']->fresh()?->status, $lines['Kamo Agreed']->fresh()?->reference]);
        $this->assertSame('held', $lines['Sipho NoBank']->fresh()?->status);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $lines['Kamo Agreed']->user_id, 'title' => 'Your ambassador reward: R60 paid']);
        $this->assertSame(4, DB::table('audit_events')->where('subject_id', $run->id)->whereIn('action', ['ambassador_payouts.checked', 'ambassador_payouts.sponsor_approved', 'ambassador_payouts.funded', 'ambassador_payouts.released'])->count());
    }

    public function test_the_sponsor_declines_staff_reopen_and_auto_approval_skips_the_wait(): void
    {
        $run = $this->fundedRun();
        $this->actingAs($this->admin)->post('/admin/ambassador-payouts/'.$run->id.'/approve');
        $this->actingAs($this->officer)->post('/sponsor/runs/'.$run->id.'/decline', ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->officer)->post('/sponsor/runs/'.$run->id.'/decline', ['reason' => 'Kamo is also paid by another bursary'])->assertSessionHasNoErrors();
        $this->assertSame(['sponsor_declined', 'Kamo is also paid by another bursary'], [$run->fresh()?->status, $run->fresh()?->declined_reason]);
        $this->actingAs($this->admin)->post('/admin/ambassador-payouts/'.$run->id.'/reopen')->assertSessionHasNoErrors();
        $this->assertSame('draft', $run->fresh()?->status);

        $this->actingAs($this->officer)->put('/sponsor/gauteng-ded/profile', ['auto_approve' => true]);
        $this->actingAs($this->admin)->post('/admin/ambassador-payouts/'.$run->id.'/approve')->assertSessionHas('status', fn ($m) => str_contains($m, 'automatically'));
        $run->refresh();
        $this->assertSame(['awaiting_funds', true, null], [$run->status, $run->auto_approved, $run->sponsor_approved_by]);
    }

    public function test_tradesafe_holds_the_sponsors_payment_and_pays_each_ambassador_a_fixed_amount(): void
    {
        $partner = InvestmentPartner::where('key', 'tradesafe')->firstOrFail();
        $partner->credentials = ['client_id' => 'cid', 'client_secret' => 'secret', 'agent_token' => 'tok-platform'];
        $partner->forceFill(['enabled' => true])->save();
        Partners::assign('payouts', $partner);
        Http::fake(function (HttpRequest $request) {
            if ($request->url() === TradeSafeClient::AUTH_URL) {
                return Http::response(['access_token' => 'oauth']);
            }
            $query = (string) ($request->data()['query'] ?? '');

            return Http::response(['data' => match (true) {
                str_contains($query, 'tokenCreate') => ['tokenCreate' => ['id' => isset(json_decode($request->body(), true)['variables']['input']['bankAccount']) ? 'tok-kamo' : 'tok-ded']],
                str_contains($query, 'transactionCreate') => ['transactionCreate' => ['id' => 'tx-1', 'state' => 'CREATED', 'allocations' => [['id' => 'al-1']]]],
                str_contains($query, 'checkoutLink') => ['checkoutLink' => 'https://pay.tradesafe.dev/tx-1'],
                str_contains($query, 'allocations { id }') => ['transaction' => ['id' => 'tx-1', 'allocations' => [['id' => 'al-1']]]],
                str_contains($query, 'transaction(id') => ['transaction' => ['id' => 'tx-1', 'state' => 'FUNDS_RECEIVED']],
                default => ['allocationAcceptDelivery' => ['id' => 'al-1', 'state' => 'ACCEPTED']],
            }]);
        });

        $run = $this->fundedRun();
        $this->actingAs($this->admin)->post('/admin/ambassador-payouts/'.$run->id.'/approve');
        $this->actingAs($this->officer)->post('/sponsor/runs/'.$run->id.'/approve')->assertSessionHasNoErrors();
        $run->refresh();
        $this->assertSame(['awaiting_funds', 'tx-1', 'https://pay.tradesafe.dev/tx-1', $partner->id], [$run->status, $run->escrow_external_id, $run->checkout_url, $run->escrow_partner_id]);
        Http::assertSent(function (HttpRequest $r): bool {
            if (! str_contains((string) ($r->data()['query'] ?? ''), 'transactionCreate')) {
                return false;
            }
            $input = json_decode($r->body(), true)['variables']['input'];
            $parties = collect($input['parties']['create']);

            return (float) $input['allocations']['create'][0]['value'] === 60.0 && $input['feeAllocation'] === 'BUYER'
                && $parties->firstWhere('role', 'BUYER')['token'] === 'tok-ded' && $parties->firstWhere('role', 'SELLER')['token'] === 'tok-platform'
                && (float) $parties->firstWhere('token', 'tok-kamo')['fee'] === 60.0 && $parties->firstWhere('token', 'tok-kamo')['feeType'] === 'FLAT';
        });
        // Bank details reach TradeSafe's token, never our logs; the token is kept for next month.
        $this->assertSame('tok-kamo', PayoutDetail::whereNotNull('escrow_token')->value('escrow_token'));

        $this->artisan('ambassadors:payout-status')->assertSuccessful();
        $this->assertSame('funded', $run->fresh()?->status);
        $this->actingAs($this->admin)->post('/admin/ambassador-payouts/'.$run->id.'/release')->assertSessionHasNoErrors();
        $this->assertSame('completed', $run->fresh()?->status);
        Http::assertSent(fn (HttpRequest $r): bool => str_contains((string) ($r->data()['query'] ?? ''), 'allocationAcceptDelivery'));
        // No test payments with a real partner.
        $this->actingAs($this->officer)->post('/sponsor/runs/'.$run->id.'/test-payment')->assertNotFound();
    }

    public function test_a_bank_the_escrow_partner_does_not_pay_into_is_held_before_the_sponsor_sees_the_total(): void
    {
        $partner = InvestmentPartner::where('key', 'tradesafe')->firstOrFail();
        $partner->credentials = ['client_id' => 'cid', 'client_secret' => 'secret', 'agent_token' => 'tok-platform'];
        $partner->forceFill(['enabled' => true])->save();
        Partners::assign('payouts', $partner);
        $run = $this->fundedRun(bank: 'Mutual Savings Co-op');
        $this->actingAs($this->admin)->post('/admin/ambassador-payouts/'.$run->id.'/approve');
        $run->refresh();
        $this->assertSame(0, $run->total);
        $this->assertStringContainsString('does not pay into Mutual Savings Co-op', (string) $run->lines()->whereHas('user', fn ($q) => $q->where('name', 'Kamo Agreed'))->value('note'));
    }
}
