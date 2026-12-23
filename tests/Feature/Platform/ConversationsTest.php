<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Ecosystem\Models\ProviderProfile;
use App\Modules\Ecosystem\Models\QuoteRequest;
use App\Modules\Identity\Home\ActionInbox;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Models\InvestorQuestion;
use App\Modules\Platform\Support\Conversations;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\IdeaOfferMessage;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** S41d Quotes, investor questions, idea deals and milestone reviews read as one conversation with a stage bar. */
class ConversationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_quote_is_a_conversation_on_both_sides(): void
    {
        $this->seed(RolesSeeder::class);
        $founder = User::factory()->create(['name' => 'Ayanda']);
        $providerUser = User::factory()->create();
        $profile = ProviderProfile::create(['user_id' => $providerUser->id, 'business_name' => 'Naledi Legal', 'slug' => 'naledi', 'summary' => 's', 'services' => ['a'],
            'specialisms' => ['legal'], 'provinces' => ['gauteng'], 'remote' => true, 'price_guide' => 'R1']);
        $q = QuoteRequest::create(['provider_profile_id' => $profile->id, 'user_id' => $founder->id, 'need' => 'Shareholders’ agreement', 'status' => 'requested']);

        $c = Conversations::quote($q->fresh(['user', 'provider', 'review']) ?? $q, 'provider');
        $this->assertSame(1, $c['current']);
        $this->assertSame('Ayanda asks for', $c['entries'][0]['label']);
        $this->assertTrue($c['entries'][0]['waiting']);

        $q->update(['status' => 'quoted', 'amount' => 4500, 'quote_note' => 'Includes one round of changes', 'quoted_at' => now()]);
        $this->actingAs($founder)->get('/quotes')->assertInertia(fn (Assert $p) => $p
            ->where('quotes.0.conversation.current', 2)->where('quotes.0.conversation.entries.1.label', 'Quote from Naledi Legal')
            ->where('quotes.0.conversation.entries.1.side', 'them')->where('quotes.0.conversation.entries.1.waiting', true));
    }

    public function test_investor_questions_hide_the_investor_from_the_founder(): void
    {
        $investor = User::factory()->create(['name' => 'Thabo Investor']);
        $q = new InvestorQuestion(['body' => 'How many customers pay today?', 'answer' => 'Twelve shops.']);
        $q->user_id = $investor->id;
        $q->created_at = now()->subDay();
        $q->answered_at = now();

        $founder = Conversations::questions([$q], 'founder');
        $this->assertSame('An investor asked', $founder['entries'][0]['label']);
        $this->assertSame('me', $founder['entries'][1]['side']);
        $this->assertSame(2, $founder['current']);

        $mine = Conversations::questions([$q], 'investor', $investor);
        $this->assertSame(['me', 'them'], array_column($mine['entries'], 'side'));
    }

    public function test_an_idea_deal_marks_the_offer_waiting_for_the_viewer(): void
    {
        $buyer = User::factory()->create(['name' => 'Big Buyer']);
        $inventor = User::factory()->create();
        $o = new IdeaOffer(['status' => 'open', 'waiting_on' => $inventor->id, 'amount' => 20000]);
        $m = new IdeaOfferMessage(['kind' => 'offer', 'amount' => 20000, 'body' => 'We would like to license it.']);
        $m->user_id = $buyer->id;
        $m->created_at = now();
        $m->setRelation('user', $buyer);

        $c = Conversations::ideaDeal($o, [$m], $inventor);
        $this->assertSame('Big Buyer made an offer', $c['entries'][0]['label']);
        $this->assertTrue($c['entries'][0]['waiting']);
        $this->assertStringContainsString('R20 000', $c['entries'][0]['text']);
        $this->assertSame(0, $c['current']);
    }

    public function test_a_milestone_review_reads_evidence_mentor_then_decision(): void
    {
        $m = new Milestone(['evidence_required' => '50 paying customers', 'status' => 'rejected', 'evidence_text' => 'Invoices attached', 'mentor_recommends' => true,
            'mentor_note' => 'Solid progress', 'decision_note' => 'Send the bank statement too']);
        $m->submitted_at = now()->subDays(5);
        $m->recommended_at = now()->subDays(3);
        $m->decided_at = now()->subDay();

        $c = Conversations::milestone($m, 'founder');
        $this->assertSame(['event', 'me', 'them', 'them'], array_column($c['entries'], 'side'));
        $this->assertTrue($c['entries'][3]['waiting']);
        $this->assertSame(1, $c['current']);
    }

    public function test_an_answer_from_the_founders_reaches_the_investor_inbox(): void
    {
        $this->seed(RolesSeeder::class);
        $founder = User::factory()->create();
        $investor = User::factory()->create();
        $investor->assignRole('investor');
        $venture = Venture::create(['created_by' => $founder->id, 'kind' => 'market_ready', 'name' => 'Kasi Solar', 'slug' => 'kasi', 'stage' => 'pilot', 'status' => 'live', 'listed_at' => now()]);
        InvestorQuestion::create(['venture_id' => $venture->id, 'user_id' => $investor->id, 'body' => 'Margins?', 'answer' => 'About 40%.', 'answered_at' => now()]);

        $item = collect(ActionInbox::for($investor, 'investor'))->firstWhere('title', 'Kasi Solar answered your question');
        $this->assertNotNull($item);
        $this->assertSame('/investor/pitches/kasi/workspace', $item['href']);
    }
}
