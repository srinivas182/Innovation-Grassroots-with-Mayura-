<?php

namespace Tests\Feature\Syndicates;

use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Platform\Legal\Models\LegalDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SyndicateTest extends TestCase
{
    use RefreshDatabase;
    use SyndicateFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSyndicates();
    }

    public function test_only_a_qualifying_lead_can_open_a_syndicate_within_the_limits(): void
    {
        $this->goLive();
        $this->actingAs($this->lead)->get('/investor/syndicates')->assertInertia(fn (Assert $page) => $page->where('available', true)->where('cannotLead', 'Complete the Angel Investor Academy to lead a syndicate.'));
        $this->actingAs($this->lead)->post(route('investing.syndicates.store'), ['name' => 'x'])->assertForbidden();

        $this->qualify($this->lead);
        $this->actingAs($this->lead)->get('/investor/syndicates/new')->assertInertia(fn (Assert $page) => $page->component('investing/syndicate')->where('maxCarry', 20)->where('nominee', 'GoGetta (Grovest)'));
        $base = ['name' => 'Lima Angels', 'venture_id' => $this->venture->id, 'target' => 100000, 'minimum_ticket' => 5000, 'carry_percent' => 15, 'closes_at' => now()->addDays(30)->toDateString(), 'lead_amount' => 5000, 'conflicts' => 'None'];
        // S15.5 The lead puts in at least the smallest backing and declares conflicts.
        $this->actingAs($this->lead)->post(route('investing.syndicates.store'), ['lead_amount' => 1000, 'conflicts' => ''] + $base)->assertSessionHasErrors(['lead_amount', 'conflicts']);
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

        // S15.5 The lead must put in at least the smallest backing before closing.
        $this->actingAs($this->lead)->post(route('investing.syndicates.close', $syndicate))->assertSessionHasErrors('syndicate');
        $own = $this->backAndSign($syndicate, $this->lead, 5000);
        $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', EscrowPayment::where('commitment_id', $own->id)->sole()), ['action' => 'received', 'note' => 'ok']);
        $this->actingAs($this->lead)->post(route('investing.syndicates.close', $syndicate))->assertSessionHasNoErrors();
        $this->actingAs($this->investor('Too Late'))->post(route('investing.syndicates.back', $syndicate), ['amount' => 5000, 'risks' => true])->assertSessionHasErrors('amount');

        $this->actingAs($this->founder)->post(route('investing.founder.round', $this->venture), ['price_per_share' => 10, 'holders' => [['name' => 'Ayanda Zulu', 'shares' => 97000]]])->assertSessionHasNoErrors();
        $round = FundingRound::where('venture_id', $this->venture->id)->firstOrFail();
        $this->assertSame(35000, $round->total_raised); // backers' R30 000 and the lead's own R5 000
        $line = collect($round->cap_table)->firstWhere('syndicate_id', $syndicate->id);
        $this->assertSame(['Lima Angels syndicate (held by GoGetta (Grovest))', 3500, null, 35000], [$line['name'], $line['new'], $line['investor_id'], $line['amount']]);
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
