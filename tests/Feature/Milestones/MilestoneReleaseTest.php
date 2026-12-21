<?php

namespace Tests\Feature\Milestones;

use App\Models\User;
use App\Modules\Investing\Escrow\Escrow;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Escrow\EscrowRelease;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Milestones\Milestones;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Pitch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Syndicates\SyndicateFixtures;
use Tests\TestCase;

class MilestoneReleaseTest extends TestCase
{
    use RefreshDatabase;
    use SyndicateFixtures;

    private User $mentor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSyndicates();
        $this->goLive();
        Pitch::where('venture_id', $this->venture->id)->update(['amount' => 800000]);
        $this->mentor = User::factory()->create(['name' => 'Mentor Mo']);
        $this->mentor->assignRole('mentor');
        Mentorship::create(['team_id' => $this->venture->team_id, 'mentor_id' => $this->mentor->id, 'status' => 'active', 'started_at' => now()]);
        $this->actingAs($this->founder)->put('/ventures/lima-water/milestones', ['milestones' => [
            ['title' => 'Round verified', 'evidence_required' => '-', 'percent' => 40],
            ['title' => '100 paying households', 'evidence_required' => 'Customer list and bank statements', 'percent' => 35, 'due_on' => now()->addMonths(4)->toDateString()],
            ['title' => 'Second pump station', 'evidence_required' => 'Photos and municipal sign-off', 'percent' => 25, 'due_on' => now()->addMonths(9)->toDateString()],
        ], 'publish' => true])->assertSessionHasNoErrors();
    }

    /** Two investors pay into escrow and the round is verified. */
    private function verifiedRound(): FundingRound
    {
        $round = FundingRound::create(['venture_id' => $this->venture->id, 'status' => 'closed', 'price_per_share' => 1, 'holders_before' => [], 'cap_table' => [], 'total_raised' => 300000, 'closed_at' => now()]);
        foreach ([['Thandi Mokoena', 100000], ['Sipho Ndlovu', 200000]] as [$name, $amount]) {
            $c = Commitment::create(['venture_id' => $this->venture->id, 'user_id' => $this->investor($name)->id, 'amount' => $amount, 'status' => 'closed', 'round_id' => $round->id]);
            $payment = app(Escrow::class)->open($c);
            app(Escrow::class)->received($payment);
        }
        $round->update(['status' => 'verified', 'verified_at' => now()]);
        app(Escrow::class)->roundVerified($round);

        return $round;
    }

    private function milestone(int $position): Milestone
    {
        return Milestone::where('milestone_plan_id', Milestones::published($this->venture)?->id)->where('position', $position)->firstOrFail();
    }

    public function test_verification_releases_only_the_first_share_and_staff_record_manual_parts(): void
    {
        $this->verifiedRound();
        $payments = EscrowPayment::orderBy('amount')->get();
        $this->assertSame(['release_due', 'release_due'], $payments->pluck('status')->all());
        $this->assertSame([40000, 80000], EscrowRelease::orderBy('amount')->pluck('amount')->all());
        $this->assertSame([2000, 4000], EscrowRelease::orderBy('amount')->pluck('success_fee')->all());

        foreach ($payments as $p) {
            $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', $p), ['action' => 'released', 'note' => 'ESC-'.$p->id])->assertSessionHasNoErrors();
        }
        $this->assertSame(['partly_released', 'partly_released'], EscrowPayment::orderBy('amount')->pluck('status')->all());
        $this->assertSame('released', $this->milestone(1)->status);
        // A success-fee invoice per part released (manual partner).
        $this->assertSame(2, Invoice::where('description', 'like', 'Success fee 5% on R40 000%')->count() + Invoice::where('description', 'like', 'Success fee 5% on R80 000%')->count());

        $thandi = EscrowPayment::orderBy('amount')->firstOrFail();
        $this->actingAs($thandi->commitment->user)->get('/escrow/'.$thandi->reference)->assertInertia(fn (Assert $page) => $page
            ->where('payment.releasedSoFar', 40000)->where('plan.milestones.0.status', 'released')->where('parts.'.$this->milestone(1)->id, 40000));
        $this->actingAs($this->founder)->get('/ventures/lima-water/investors')->assertInertia(fn (Assert $page) => $page->where('fees.released', 120000));

        // Staff cannot record a release that is not due.
        $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', $thandi), ['action' => 'released', 'note' => 'x'])->assertSessionHasErrors('payment');
    }

    public function test_evidence_mentor_decision_and_one_appeal_to_a_different_reviewer(): void
    {
        $this->verifiedRound();
        foreach (EscrowPayment::all() as $p) {
            app(Escrow::class)->released($p, $this->admin, 'ESC');
        }
        $m2 = $this->milestone(2);
        $m3 = $this->milestone(3);
        $stranger = $this->investor('Stranger');
        $this->actingAs($stranger)->get('/milestones/'.$m2->id)->assertForbidden();
        // Milestones go in order.
        $this->actingAs($this->founder)->post('/milestones/'.$m3->id.'/evidence', ['evidence' => str_repeat('Two pump stations running. ', 3)])->assertSessionHasErrors('milestone');

        VentureUpdate::create(['venture_id' => $this->venture->id, 'period' => now()->startOfMonth(), 'revenue' => 52000, 'customers' => 104, 'jobs' => 6, 'cash' => 90000, 'highlights' => 'Grew', 'submitted_at' => now()]);
        $this->actingAs($this->founder)->post('/milestones/'.$m2->id.'/evidence', [
            'evidence' => 'We now have 104 paying households; the customer list and bank statements are attached.',
            'file' => UploadedFile::fake()->create('customers.pdf', 40, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $m2->refresh();
        $this->assertSame('submitted', $m2->status);
        $this->assertSame(104, $m2->evidence_summary['updates']['customers'] ?? null);
        $this->assertSame($this->mentor->id, $m2->mentor_id);
        $this->assertTrue(UserNotification::where('user_id', $this->mentor->id)->where('title', 'like', '%evidence for milestone 2%')->exists());
        $this->actingAs($this->mentor)->get('/milestones/'.$m2->id.'/evidence')->assertOk();

        $this->actingAs($stranger)->post('/milestones/'.$m2->id.'/recommend', ['recommends' => true, 'note' => 'yes'])->assertSessionHasErrors('milestone');
        $this->actingAs($this->mentor)->post('/milestones/'.$m2->id.'/recommend', ['recommends' => true, 'note' => 'Checked the bank statements.'])->assertSessionHasNoErrors();
        $this->assertSame('recommended', $m2->fresh()?->status);
        $this->actingAs($this->mentor)->post('/milestones/'.$m2->id.'/decide', ['approve' => true])->assertForbidden();

        $this->actingAs($this->admin)->post('/milestones/'.$m2->id.'/decide', ['approve' => false])->assertSessionHasErrors('milestone');
        $this->actingAs($this->admin)->post('/milestones/'.$m2->id.'/decide', ['approve' => false, 'note' => 'Statements cover only 80 households.'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $m2->fresh()?->status);
        $this->assertSame(0, EscrowRelease::where('milestone_id', $m2->id)->count());

        $this->actingAs($this->founder)->post('/milestones/'.$m2->id.'/appeal', ['reason' => 'The other 24 pay in cash; receipts are in the file.'])->assertSessionHasNoErrors();
        $this->actingAs($this->founder)->post('/milestones/'.$m2->id.'/appeal', ['reason' => 'Again, the other 24 pay in cash every month.'])->assertSessionHasErrors('milestone');
        $this->actingAs($this->admin)->post('/milestones/'.$m2->id.'/decide', ['approve' => true, 'note' => 'ok'])->assertSessionHasErrors(['milestone' => 'A different team member must decide the appeal.']);
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $this->actingAs($moderator)->get('/admin/milestones')->assertInertia(fn (Assert $page) => $page->where('waiting.0.status', 'appealed'));
        $this->actingAs($moderator)->post('/milestones/'.$m2->id.'/decide', ['approve' => true, 'note' => 'Cash receipts confirm 104.'])->assertSessionHasNoErrors();

        $this->assertSame('approved', $m2->fresh()?->status);
        $this->assertSame([35000, 70000], EscrowRelease::where('milestone_id', $m2->id)->orderBy('amount')->pluck('amount')->all());
        foreach (EscrowPayment::all() as $p) {
            $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', $p), ['action' => 'released', 'note' => 'ESC-2'])->assertSessionHasNoErrors();
        }
        $this->assertSame('released', $m2->fresh()?->status);
        $this->assertSame([75000, 150000], EscrowPayment::orderBy('amount')->get()->map(fn (EscrowPayment $p) => $p->load('releases')->releasedAmount())->all());
        $this->actingAs($this->founder)->get('/ventures/lima-water/statement')->assertOk();
    }

    public function test_overdue_decisions_and_late_updates_raise_alerts(): void
    {
        $this->verifiedRound();
        foreach (EscrowPayment::all() as $p) {
            app(Escrow::class)->released($p, $this->admin, 'ESC');
        }
        $m2 = $this->milestone(2);
        $this->actingAs($this->founder)->post('/milestones/'.$m2->id.'/evidence', ['evidence' => 'We now have 104 paying households, see the list attached.'])->assertSessionHasNoErrors();

        $this->travel(8)->days();
        $this->artisan('milestones:watch')->assertSuccessful();
        $this->artisan('milestones:watch')->assertSuccessful();
        $this->assertSame(1, UserNotification::where('user_id', $this->admin->id)->where('title', 'like', 'Overdue: milestone 2%')->count());
        $this->assertSame('submitted', $m2->fresh()?->status, 'Silence never releases money.');
        $this->assertSame(0, EscrowRelease::where('milestone_id', $m2->id)->count());

        // The next milestone is at risk once a monthly update is late.
        $this->actingAs($this->admin)->post('/milestones/'.$m2->id.'/decide', ['approve' => true, 'note' => 'ok'])->assertSessionHasNoErrors();
        foreach (EscrowPayment::all() as $p) {
            app(Escrow::class)->released($p, $this->admin, 'ESC');
        }
        // A fixed day well after the update due date: adding months to the 29th to 31st can land on the 1st.
        $this->travelTo(now()->startOfMonth()->addMonthsNoOverflow(2)->day(20));
        $this->artisan('milestones:watch')->assertSuccessful();
        $investor = EscrowPayment::firstOrFail()->commitment->user;
        $this->assertTrue(UserNotification::where('user_id', $investor->id)->where('title', 'Milestone 3 of Lima Water is at risk')->exists());
        $this->actingAs($this->founder)->get('/ventures/lima-water/milestones')->assertInertia(fn (Assert $page) => $page->where('plan.milestones.2.atRisk', true));
    }

    public function test_tradesafe_releases_each_milestone_allocation_on_its_own(): void
    {
        $tradesafe = InvestmentPartner::where('key', 'tradesafe')->firstOrFail();
        $tradesafe->update(['enabled' => true, 'credentials' => ['client_id' => 'abc', 'client_secret' => 'secret', 'agent_token' => 'agent']]);
        Partners::assign('escrow', $tradesafe);
        $this->venture->forceFill(['escrow_token' => 'seller'])->save();
        $released = [];
        Http::fake([
            'auth.tradesafe.co.za/*' => Http::response(['access_token' => 't']),
            'api-developer.tradesafe.dev/*' => function ($request) use (&$released) {
                $body = json_decode($request->body(), true);
                if (str_contains($body['query'], 'allocationAcceptDelivery')) {
                    $released[] = $body['variables']['id'];
                }

                return Http::response(['data' => match (true) {
                    str_contains($body['query'], 'tokenCreate') => ['tokenCreate' => ['id' => 'buyer']],
                    str_contains($body['query'], 'transactionCreate') => ['transactionCreate' => ['id' => 'tx', 'state' => 'CREATED', 'allocations' => [['id' => 'a1'], ['id' => 'a2'], ['id' => 'a3']]]],
                    default => ['allocationStartDelivery' => ['id' => 'x', 'state' => 'DELIVERED'], 'allocationAcceptDelivery' => ['id' => 'x', 'state' => 'ACCEPTED']],
                }]);
            },
        ]);
        $round = FundingRound::create(['venture_id' => $this->venture->id, 'status' => 'verified', 'price_per_share' => 1, 'holders_before' => [], 'cap_table' => [], 'total_raised' => 100000, 'closed_at' => now(), 'verified_at' => now()]);
        $c = Commitment::create(['venture_id' => $this->venture->id, 'user_id' => $this->investor('Thandi')->id, 'amount' => 100000, 'status' => 'closed', 'round_id' => $round->id]);
        $payment = app(Escrow::class)->open($c);
        app(Escrow::class)->received($payment);
        app(Escrow::class)->roundVerified($round);

        $this->assertSame(['a1'], $released);
        $this->assertSame('partly_released', $payment->fresh()?->status);
        $this->assertSame('released', $this->milestone(1)->status);
        // TradeSafe deducts the success fee itself: no invoice.
        $this->assertSame(0, Invoice::count());

        $m2 = $this->milestone(2);
        $m2->update(['status' => 'submitted', 'submitted_at' => now()]);
        $this->actingAs($this->admin)->post('/milestones/'.$m2->id.'/decide', ['approve' => true, 'note' => 'Verified.'])->assertSessionHasNoErrors();
        $this->assertSame(['a1', 'a2'], $released);
        $this->assertSame('released', $m2->fresh()?->status);
        $this->assertSame(75000, $payment->fresh()?->load('releases')->releasedAmount());
    }
}
