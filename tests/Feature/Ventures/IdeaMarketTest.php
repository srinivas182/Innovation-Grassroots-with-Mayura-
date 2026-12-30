<?php

namespace Tests\Feature\Ventures;

use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Platform\Billing\Billing;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Ventures\Http\Controllers\IdeaController;
use App\Modules\Ventures\IdeaBank\IdeaMarket;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaBuyerProfile;
use App\Modules\Ventures\Models\IdeaFee;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** S55 The idea marketplace: public shelf, seller declaration and fees, featured spots, buyer unlocks and matching. */
class IdeaMarketTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
        $this->seller = User::factory()->create(['name' => 'Thabo Seller', 'date_of_birth' => now()->subYears(41)->toDateString()]);
        $this->seller->assignRole('founder');
        $this->buyer = User::factory()->create(['name' => 'Ubuntu Partners', 'date_of_birth' => now()->subYears(45)->toDateString(), 'verified_at' => now()]);
        $this->buyer->assignRole('mentor');
    }

    private function fees(bool $on, array $more = []): void
    {
        SiteSettings::set('idea_market', array_merge(IdeaMarket::DEFAULTS, ['fees_on' => $on], $more));
    }

    private function draft(array $overrides = []): Idea
    {
        $this->actingAs($this->seller)->post(route('ventures.ideas.store'), array_merge([
            'title' => 'Greywater garden kit', 'teaser' => 'A R900 kit that sends bath water to a food garden, from hardware-store parts.',
            'problem' => 'Gardens die in dry months while bath water goes down the drain.',
            'body' => str_repeat('The secret: a two-valve diverter and a sand filter in a 25 litre drum. ', 5), 'sector' => 'water_sanitation', 'deal' => 'either',
            'asking_price' => 120000,
        ], $overrides))->assertSessionHasNoErrors();

        return Idea::latest('id')->firstOrFail();
    }

    private function list(Idea $idea, array $data = ['ownership' => 'own', 'declare' => true]): TestResponse
    {
        $bank = ['bank_holder' => 'T Seller', 'bank_name' => 'FNB', 'bank_account' => '62001234567', 'bank_branch' => '250655', 'bank_type' => 'Cheque'];

        return $this->actingAs($this->seller)->post(route('ventures.ideas.register', $idea), $data + $bank);
    }

    public function test_anyone_can_browse_the_public_marketplace_without_seeing_the_seller_or_the_full_idea(): void
    {
        $idea = $this->draft();
        $this->list($idea)->assertSessionHasNoErrors();
        $other = $this->draft(['title' => 'Spaza group buying', 'sector' => 'retail', 'teaser' => 'Spaza shops order together on WhatsApp for wholesale prices.']);
        $this->list($other);
        $other->forceFill(['featured_until' => now()->addDays(5)])->save();
        auth()->logout();

        $page = $this->get('/idea-market')->assertOk()->assertInertia(fn (Assert $p) => $p->component('public/idea-market')
            ->has('ideas', 2)->where('ideas.0.title', 'Spaza group buying')->where('ideas.0.featured', true)
            ->has('featured', 1)->where('totals.ideas', 2)->where('signedIn', false));
        $this->assertStringNotContainsString('Thabo Seller', (string) $page->getContent());
        $this->assertStringNotContainsString('two-valve diverter', (string) $page->getContent());
        $this->get('/idea-market?sector=water_sanitation')->assertInertia(fn (Assert $p) => $p->has('ideas', 1)->where('ideas.0.title', 'Greywater garden kit'));
        $show = $this->get('/idea-market/'.$idea->slug)->assertInertia(fn (Assert $p) => $p->where('idea.problem', 'Gardens die in dry months while bath water goes down the drain.'));
        $this->assertStringNotContainsString('two-valve diverter', (string) $show->getContent());
    }

    public function test_the_seller_declares_ownership_and_a_prototype_needs_proof_and_hq_covers_the_fee_in_the_pilot(): void
    {
        $idea = $this->draft(['readiness' => 'prototype']);
        $this->list($idea, [])->assertSessionHasErrors(['ownership', 'declare', 'proof']);
        $this->list($idea, ['ownership' => 'own', 'declare' => true, 'proof' => UploadedFile::fake()->create('test-report.pdf', 50, 'application/pdf')])
            ->assertSessionHas('status', 'Registered and listed. Covered by Grassroots Enterprise during the pilot.');
        $idea->refresh();
        $this->assertSame('listed', $idea->status);
        $this->assertSame('covered', $idea->listing_fee);
        $this->assertSame('own', $idea->ownership);
        $this->assertSame(hash('sha256', IdeaController::DECLARATION), $idea->declaration['hash'] ?? null);
        $this->assertNotNull($idea->proof_document_id);

        // HQ checks the proof: buyers see the badge.
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->post(route('ventures.admin.idea-deals.idea', $idea->id), ['action' => 'verify'])->assertSessionHas('status', 'Prototype checked. The seller was told.');
        $this->actingAs($this->buyer)->get('/idea-bank')->assertInertia(fn (Assert $p) => $p->where('ideas.0.prototypeChecked', true)->where('ideas.0.kind', 'prototype'));
    }

    public function test_with_fees_on_a_listing_waits_for_payment_unless_a_cover_rule_applies(): void
    {
        $this->fees(true, ['cover_first_listing' => true, 'cover_youth' => true, 'cover_certified' => false]);
        $first = $this->draft();
        $this->list($first)->assertSessionHas('status', 'Registered and listed. Your first listing is covered by Grassroots Enterprise.');

        $second = $this->draft(['title' => 'Clinic queue SMS', 'sector' => 'health']);
        $this->list($second)->assertRedirect();
        $second->refresh();
        $this->assertSame('awaiting_fee', $second->status);
        $fee = IdeaFee::where('idea_id', $second->id)->firstOrFail();
        $this->assertSame(9900, $fee->amount_cents);
        // Not visible to buyers until paid.
        $this->actingAs($this->buyer)->get('/idea-bank/'.$second->slug)->assertNotFound();

        app(Billing::class)->paid(Invoice::findOrFail($fee->invoice_id), 'eft');
        $this->assertSame('listed', $second->fresh()?->status);
        $this->assertSame('paid', $second->fresh()?->listing_fee);
    }

    public function test_a_seller_buys_a_featured_spot_and_spots_per_category_are_limited(): void
    {
        $this->fees(true, ['featured_max' => 1, 'cover_first_listing' => false]);
        $idea = $this->draft();
        $this->list($idea);
        app(Billing::class)->paid(Invoice::latest('id')->firstOrFail(), 'eft');

        $this->actingAs($this->seller)->post(route('ventures.ideas.feature', $idea), ['fee' => 'featured_7'])->assertRedirect();
        app(Billing::class)->paid(Invoice::latest('id')->firstOrFail(), 'eft');
        $this->assertTrue($idea->fresh()?->isFeatured());
        $this->assertSame(now()->addDays(7)->toDateString(), $idea->fresh()?->featured_until?->toDateString());

        $rival = User::factory()->create(['date_of_birth' => now()->subYears(50)->toDateString()]);
        $other = Idea::create(['owner_id' => $rival->id, 'slug' => 'rival', 'title' => 'Rival', 'teaser' => str_repeat('t', 50), 'body' => str_repeat('b', 210),
            'sector' => 'water_sanitation', 'deal' => 'sale', 'status' => 'listed', 'registered_at' => now()]);
        $this->actingAs($rival)->post(route('ventures.ideas.feature', $other), ['fee' => 'featured_7'])->assertSessionHasErrors('fee');
    }

    public function test_buyers_get_matches_and_buy_extra_unlocks_when_fees_are_on(): void
    {
        $idea = $this->draft();
        $this->list($idea);
        $this->actingAs($this->buyer)->put(route('ventures.idea-bank.profile.update'), ['interests' => ['water_sanitation'], 'kinds' => ['idea'], 'deals' => ['licence'], 'budget_max' => 150000])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->buyer)->get('/idea-bank')->assertInertia(fn (Assert $p) => $p->has('forYou', 1)
            ->where('forYou.0.reasons', ['In a sector you follow', 'An idea to build yourself, as you asked', 'Offered as sale or licence', 'Within your budget']));

        $this->fees(true);
        $this->actingAs($this->buyer)->get('/idea-bank')->assertInertia(fn (Assert $p) => $p->where('unlocksLeft', 0)->where('feesOn', true));
        $this->actingAs($this->buyer)->post(route('ventures.idea-bank.unlock', $idea))->assertSessionHasErrors('unlock');
        $this->actingAs($this->buyer)->post('/idea-bank/unlocks', ['quantity' => 2])->assertRedirect();
        app(Billing::class)->paid(Invoice::latest('id')->firstOrFail(), 'eft');
        $this->assertSame(2, IdeaBuyerProfile::where('user_id', $this->buyer->id)->value('extra_unlocks'));
        $this->actingAs($this->buyer)->post(route('ventures.idea-bank.unlock', $idea))->assertRedirect();
        $this->assertSame(1, IdeaBuyerProfile::where('user_id', $this->buyer->id)->value('extra_unlocks'));
    }

    public function test_hq_sets_the_fees(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->post(route('ventures.admin.idea-deals.market'), array_merge(IdeaMarket::DEFAULTS, ['fees_on' => true, 'listing_idea' => 5000]))
            ->assertSessionHas('status', 'Idea Bank fees saved.');
        $this->assertSame(5000, IdeaMarket::quote($this->seller, 'listing')['cents']);
        $this->actingAs($this->seller)->post(route('ventures.admin.idea-deals.market'), IdeaMarket::DEFAULTS)->assertForbidden();
    }
}
