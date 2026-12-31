<?php

namespace Tests\Feature\Ventures;

use App\Models\User;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaOffer;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IdeaBankTest extends TestCase
{
    use RefreshDatabase;

    private User $innovator;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
        $this->seed(RolesSeeder::class);
        $this->innovator = User::factory()->create(['name' => 'Lerato Zulu', 'mobile' => '+27821110000', 'mobile_verified_at' => now()]);
        $this->innovator->assignRole('student');
        $this->buyer = User::factory()->create(['name' => 'AquaCo Buyer', 'mobile' => '+27822220000', 'mobile_verified_at' => now(), 'verified_at' => now()]);
    }

    /** @return array<string, mixed> */
    private function idea(array $overrides = []): array
    {
        return array_merge(['title' => 'Solar-powered borehole pump controller', 'teaser' => 'A low-cost controller that cuts diesel use for rural boreholes.',
            'body' => str_repeat('The secret method: a pressure-sensing switch and a phone alert when the tank is full. ', 4), 'sector' => 'water_sanitation',
            'deal' => 'either', 'asking_price' => 50000], $overrides);
    }

    private function sign(User $person, LegalDocument $document): void
    {
        // A new code can be requested once a minute.
        $this->travel(2)->minutes();
        $this->actingAs($person)->post(route('investing.sign-code'), ['channel' => 'sms'])->assertSessionHasNoErrors();
        $sent = app(FakeMessaging::class)->sentTo((string) $person->mobile);
        preg_match('/(?<!\d)\d{6}(?!\d)/', json_encode(end($sent)) ?: '', $m);
        $this->actingAs($person)->post(route('platform.legal.sign', $document), ['agree' => true, 'code' => $m[0]])->assertSessionHasNoErrors();
    }

    private function register(): Idea
    {
        $this->actingAs($this->innovator)->post(route('ventures.ideas.store'), $this->idea())->assertSessionHasNoErrors();
        $idea = Idea::firstOrFail();
        $this->actingAs($this->innovator)->post(route('ventures.ideas.register', $idea), ['ownership' => 'own', 'declare' => true, 'bank_holder' => 'T Seller', 'bank_name' => 'FNB', 'bank_account' => '62001234567', 'bank_branch' => '250655', 'bank_type' => 'Cheque'])->assertSessionHasNoErrors();

        return $idea->refresh();
    }

    public function test_innovators_register_a_time_stamped_fingerprint_and_the_text_is_then_fixed(): void
    {
        $this->actingAs($this->innovator)->post(route('ventures.ideas.store'), $this->idea(['body' => 'too short']))->assertSessionHasErrors('body');
        $idea = $this->register();
        $this->assertSame('listed', $idea->status);
        $this->assertSame(hash('sha256', $idea->title."\n".$idea->teaser."\n".$idea->body), $idea->fingerprint);
        $this->assertNotNull($idea->registered_at);
        $this->actingAs($this->innovator)->put(route('ventures.ideas.update', $idea), $this->idea(['body' => str_repeat('Changed after registering. ', 10)]))->assertStatus(422);
        $this->actingAs($this->buyer)->get('/ideas/'.$idea->slug)->assertNotFound();
        $this->actingAs($this->innovator)->get('/ideas/'.$idea->slug.'/certificate')->assertInertia(fn ($p) => $p->where('idea.fingerprint', $idea->fingerprint));

        auth()->logout();
        $page = $this->get('/idea-bank/verify?fingerprint='.$idea->fingerprint)->assertInertia(fn ($p) => $p->where('found.title', 'Solar-powered borehole pump controller'));
        $this->assertStringNotContainsString('secret method', (string) $page->getContent());
        $this->get('/idea-bank/verify?fingerprint='.str_repeat('a', 64))->assertInertia(fn ($p) => $p->where('found', null));
    }

    public function test_the_full_idea_stays_hidden_until_the_nda_is_signed_and_unlocks_are_limited(): void
    {
        $idea = $this->register();

        // S55 Anyone in the ecosystem can browse teasers; while fees are off everyone gets five unlocks a month.
        $this->actingAs($this->buyer)->get('/idea-bank')->assertInertia(fn ($p) => $p->where('buyer', false)->where('browse', true)->has('ideas', 1)->where('unlocksLeft', 5)->where('plan.price', 300));
        $this->actingAs($this->buyer)->get('/idea-bank/'.$idea->slug)->assertOk();

        $this->buyer->assignRole('idea_buyer');
        $this->actingAs($this->buyer)->put(route('ventures.idea-bank.profile.update'), ['organisation' => 'AquaCo', 'interests' => ['water_sanitation']])->assertSessionHasNoErrors();
        $this->actingAs($this->buyer)->get('/idea-bank')->assertInertia(fn ($p) => $p->where('ideas.0.slug', $idea->slug)->where('ideas.0.match', true)->where('unlocksLeft', 5));
        $teaser = $this->actingAs($this->buyer)->get('/idea-bank/'.$idea->slug)->assertInertia(fn ($p) => $p->where('idea.body', null)->where('unlock', null));
        $this->assertStringNotContainsString('secret method', (string) $teaser->getContent());

        // Staff cannot read it either.
        $staff = User::factory()->create();
        $staff->assignRole('admin');
        $this->actingAs($staff)->get('/idea-bank/'.$idea->slug)->assertInertia(fn ($p) => $p->where('idea.body', null));

        // Unlocking prepares the NDA; the idea stays hidden until it is signed.
        $this->actingAs($this->buyer)->post(route('ventures.idea-bank.unlock', $idea))->assertRedirect();
        $document = LegalDocument::firstOrFail();
        $this->assertStringContainsString((string) $idea->fingerprint, $document->body);
        $this->assertStringContainsString('AquaCo', $document->body);
        $this->actingAs($this->buyer)->get('/idea-bank/'.$idea->slug)->assertInertia(fn ($p) => $p->where('idea.body', null)->where('unlock.signed', false));
        // An offer before signing is refused.
        $this->actingAs($this->buyer)->post(route('ventures.idea-bank.offer', $idea), ['deal' => 'sale', 'amount' => 40000, 'commission_seen' => true])->assertForbidden();
        $this->sign($this->buyer, $document);
        $this->actingAs($this->buyer)->get('/idea-bank/'.$idea->slug)->assertInertia(fn ($p) => $p->where('idea.body', $idea->body)->where('unlocksLeft', 4));
        $this->assertSame(1, UserNotification::where('user_id', $this->innovator->id)->where('title', 'like', '%signed the NDA%')->count());

        // Five unlocks a month.
        foreach (range(1, 4) as $i) {
            $this->actingAs($this->innovator)->post(route('ventures.ideas.store'), $this->idea(['title' => 'Idea '.$i]));
            $other = Idea::where('title', 'Idea '.$i)->firstOrFail();
            $this->actingAs($this->innovator)->post(route('ventures.ideas.register', $other), ['ownership' => 'own', 'declare' => true, 'bank_holder' => 'T Seller', 'bank_name' => 'FNB', 'bank_account' => '62001234567', 'bank_branch' => '250655', 'bank_type' => 'Cheque']);
            $this->actingAs($this->buyer)->post(route('ventures.idea-bank.unlock', $other))->assertRedirect();
        }
        $this->actingAs($this->innovator)->post(route('ventures.ideas.store'), $this->idea(['title' => 'Idea six']));
        $sixth = Idea::where('title', 'Idea six')->firstOrFail();
        $this->actingAs($this->innovator)->post(route('ventures.ideas.register', $sixth), ['ownership' => 'own', 'declare' => true, 'bank_holder' => 'T Seller', 'bank_name' => 'FNB', 'bank_account' => '62001234567', 'bank_branch' => '250655', 'bank_type' => 'Cheque']);
        $this->actingAs($this->buyer)->post(route('ventures.idea-bank.unlock', $sixth))->assertSessionHasErrors('unlock');
        $this->travel(1)->months();
        $this->actingAs($this->buyer)->post(route('ventures.idea-bank.unlock', $sixth))->assertSessionHasNoErrors();
    }

    public function test_offers_negotiation_and_a_deal_with_the_commission_shown_before_anyone_signs(): void
    {
        $idea = $this->register();
        $this->buyer->assignRole('idea_buyer');
        $this->actingAs($this->buyer)->post(route('ventures.idea-bank.unlock', $idea));
        $this->sign($this->buyer, LegalDocument::firstOrFail());

        $this->actingAs($this->buyer)->post(route('ventures.idea-bank.offer', $idea), ['deal' => 'sale', 'amount' => 40000])->assertSessionHasErrors('commission_seen');
        $this->actingAs($this->buyer)->post(route('ventures.idea-bank.offer', $idea), ['deal' => 'sale', 'amount' => 40000, 'terms' => 'Includes a handover call.', 'commission_seen' => true])->assertRedirect();
        $offer = IdeaOffer::firstOrFail();
        $this->actingAs($this->buyer)->get('/idea-offers/'.$offer->id)->assertInertia(fn ($p) => $p->where('offer.commission', 4000)->where('yourTurn', false));
        // Not the buyer's turn; strangers see nothing.
        $this->actingAs($this->buyer)->post(route('ventures.idea-offers.respond', $offer), ['action' => 'accept'])->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/idea-offers/'.$offer->id)->assertNotFound();

        $this->actingAs($this->innovator)->post(route('ventures.idea-offers.respond', $offer), ['action' => 'counter', 'amount' => 48000, 'body' => 'Fair price for the design work.'])->assertSessionHasNoErrors();
        $this->actingAs($this->buyer)->get('/idea-offers/'.$offer->id)->assertInertia(fn ($p) => $p->where('offer.amount', 48000)->where('offer.commission', 4800)
            ->where('yourTurn', true)->has('messages', 2));
        $this->actingAs($this->buyer)->post(route('ventures.idea-offers.respond', $offer), ['action' => 'message', 'body' => 'Can you include the parts list?'])->assertSessionHasNoErrors();
        $this->actingAs($this->buyer)->post(route('ventures.idea-offers.respond', $offer), ['action' => 'accept'])->assertSessionHasNoErrors();
        $offer->refresh();
        $this->assertSame('accepted', $offer->status);
        $contract = LegalDocument::findOrFail($offer->legal_document_id);
        // ★ The commission is in the agreement before either side signs.
        $this->assertStringContainsString('R48 000', $contract->body);
        $this->assertStringContainsString('R4 800 (10% of the price)', $contract->body);
        $this->assertStringContainsString('Includes a handover call.', $contract->body);
        // The agreement and its escrow payment terms must not contradict each other.
        $this->assertStringNotContainsString('No money is paid through the platform', $contract->body);
        $this->assertStringContainsString('into the escrow account', $contract->body);
        $this->actingAs($this->buyer)->get('/idea-bank/deals')->assertInertia(fn ($p) => $p->where('deals.0.commission', 4800)->where('deals.0.role', 'Buying'));
        $this->actingAs($this->innovator)->get('/idea-bank/deals')->assertInertia(fn ($p) => $p->where('deals.0.role', 'Selling'));

        $this->sign($this->innovator, $contract);
        $this->assertSame('accepted', $offer->fresh()?->status);
        $this->sign($this->buyer, $contract);
        $this->assertSame('concluded', $offer->fresh()?->status);
        // S19.4 the buyer now pays into escrow; the idea is transferred only when the funds arrive.
        $this->assertSame('listed', $idea->fresh()?->status);
        $this->assertSame('GE-IDEA-'.str_pad((string) $offer->id, 6, '0', STR_PAD_LEFT), $offer->fresh()?->escrow_reference);
        $this->assertSame(1, UserNotification::where('user_id', $this->buyer->id)->where('title', 'like', 'Signed: pay%into escrow%')->count());
        $staff = User::factory()->create();
        $staff->assignRole('moderator');
        $this->actingAs($staff)->post(route('ventures.admin.idea-deals.act', $offer), ['action' => 'released', 'note' => 'x', 'receipt' => UploadedFile::fake()->createWithContent('r.pdf', '%PDF-1.4 r')])
            ->assertSessionHasErrors(['receipt' => 'This deal has moved to its next step. Refresh the page and try again.']);
        $this->actingAs($staff)->post(route('ventures.admin.idea-deals.act', $offer), ['action' => 'received'])->assertSessionHasErrors('note');
        // The staff list names the innovator and the buyer (it failed once a deal existed, when the owner was not loaded).
        $this->actingAs($staff)->get('/admin/idea-deals')->assertOk()
            ->assertInertia(fn ($p) => $p->where('deals.0.innovator', $this->innovator->name)->where('deals.0.buyer', $this->buyer->name));
        $this->actingAs($staff)->post(route('ventures.admin.idea-deals.act', $offer), ['action' => 'received', 'note' => 'Escrow ref 4471', 'receipt' => UploadedFile::fake()->createWithContent('r.pdf', '%PDF-1.4 receipt')])->assertSessionHasNoErrors();
        $this->assertSame(['transferred', 'sold'], [$offer->fresh()?->status, $idea->fresh()?->status]);
        $this->assertSame(1, UserNotification::where('user_id', $this->buyer->id)->where('title', 'like', 'Deal complete%')->count());
        $this->actingAs($staff)->post(route('ventures.admin.idea-deals.act', $offer), ['action' => 'released', 'note' => 'Paid out', 'receipt' => UploadedFile::fake()->createWithContent('s.pdf', '%PDF-1.4 slip')])->assertSessionHasNoErrors();
        $this->assertNotNull($offer->fresh()?->released_at);
        // S64 Mohit 31 Dec: pressing it again explains what happened instead of a "409 Conflict" page, and the payout is on record.
        $this->actingAs($staff)->post(route('ventures.admin.idea-deals.act', $offer), ['action' => 'released', 'note' => 'Again', 'receipt' => UploadedFile::fake()->createWithContent('s.pdf', '%PDF-1.4 slip')])
            ->assertSessionHasErrors(['receipt' => 'The seller was already marked paid. Refresh the page to see it under Completed idea sales.']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->get('/admin/escrow')->assertInertia(fn ($p) => $p->where('ideaSalesDone.0.id', $offer->id)->where('ideaSalesDone.0.reference', 'Paid out')
            ->where('ideaSalesDone.0.files', fn ($files) => isset($files['Payout slip'], $files['Invoice'], $files['Certificate'], $files['HQ receipt'])));
        $this->actingAs($this->buyer)->get('/idea-bank')->assertInertia(fn ($p) => $p->has('ideas', 0));
    }
}
