<?php

namespace Tests\Feature\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Models\FundingReportEdition;
use App\Modules\Ecosystem\Models\Story;
use App\Modules\Ecosystem\Support\FundingReport;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Platform\Billing\Models\Plan;
use App\Modules\Platform\Billing\Models\Subscription;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StoriesAndFundingReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->travelTo(Carbon::parse('2027-04-15 10:00', 'Africa/Johannesburg'));
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    private function venture(string $name, string $status = 'live', string $province = 'gauteng', string $sector = 'agriculture'): Venture
    {
        $founder = User::factory()->create();

        return Venture::create(['created_by' => $founder->id, 'kind' => 'market_ready', 'name' => $name, 'slug' => str($name)->slug()->value(),
            'tagline' => $name.' does good things', 'description' => 'What '.$name.' does.', 'stage' => 'pilot', 'status' => $status,
            'province' => $province, 'sector' => $sector]);
    }

    private function round(Venture $venture, int $raised, string $closed = '2027-02-10'): void
    {
        FundingRound::create(['venture_id' => $venture->id, 'status' => 'verified', 'price_per_share' => '10', 'holders_before' => [], 'cap_table' => [],
            'total_raised' => $raised, 'closed_at' => Carbon::parse($closed), 'verified_at' => Carbon::parse($closed)->addDay()]);
    }

    /** @return array<string, mixed> */
    private function story(array $overrides = []): array
    {
        return array_merge(['kind' => 'story', 'title' => 'How Lima Water reached 40 farms', 'slug' => 'lima-water-40-farms',
            'summary' => 'A pump, a mentor and a co-op.', 'body' => "## The start\n\nIt began with one farm.<script>alert(1)</script>",
            'venture_id' => null, 'people' => '', 'consent' => false, 'published' => true,
            'faqs' => [['question' => 'How did Lima Water find its first customers?', 'answer' => 'Through a farmers\' co-op its mentor knew.']]], $overrides);
    }

    public function test_stories_link_to_the_live_venture_page_with_structured_data_and_sitemap(): void
    {
        $lima = $this->venture('Lima Water');
        Pitch::create(['venture_id' => $lima->id, 'status' => 'listed', 'deal_type' => 'equity', 'amount' => 987654]);
        $draftVenture = $this->venture('Secret Draft', 'draft');
        $ayanda = User::factory()->create(['name' => 'Ayanda Zulu', 'email' => 'ayanda@example.co.za']);

        $this->actingAs(User::factory()->create())->get('/admin/stories')->assertForbidden();
        $this->actingAs($this->admin)->post(route('ecosystem.admin.stories.store'), $this->story(['venture_id' => $draftVenture->id]))->assertSessionHasErrors('venture_id');
        $this->actingAs($this->admin)->post(route('ecosystem.admin.stories.store'), $this->story(['venture_id' => $lima->id, 'people' => 'nobody@example.co.za']))->assertSessionHasErrors('people');
        $this->actingAs($this->admin)->post(route('ecosystem.admin.stories.store'), $this->story(['venture_id' => $lima->id, 'people' => 'ayanda@example.co.za']))->assertSessionHasErrors('consent');
        $this->actingAs($this->admin)->post(route('ecosystem.admin.stories.store'), $this->story(['venture_id' => $lima->id, 'people' => 'ayanda@example.co.za', 'consent' => true]))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('ecosystem.admin.stories.store'), $this->story(['kind' => 'podcast', 'slug' => 'episode-1', 'title' => 'Episode 1', 'faqs' => []]))->assertSessionHasErrors('audio_url');
        $this->actingAs($this->admin)->post(route('ecosystem.admin.stories.store'), $this->story(['kind' => 'podcast', 'slug' => 'episode-1', 'title' => 'Episode 1', 'faqs' => [],
            'audio_url' => 'https://cdn.example.co.za/ep1.mp3', 'duration_minutes' => 32]))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('ecosystem.admin.stories.store'), $this->story(['slug' => 'draft-story', 'published' => false]))->assertSessionHasNoErrors();
        $this->assertSame([$ayanda->id], Story::where('slug', 'lima-water-40-farms')->firstOrFail()->people);
        auth()->logout();

        $page = $this->get('/stories/lima-water-40-farms')->assertOk()->assertInertia(fn ($p) => $p->component('public/story')
            ->where('venture.slug', 'lima-water')->where('story.people', ['Ayanda Zulu'])->where('story.faqs.0.question', 'How did Lima Water find its first customers?'));
        $html = (string) $page->getContent();
        $this->assertStringContainsString('"@type":"Article"', $html);
        $this->assertStringContainsString('"@type":"FAQPage"', $html);
        $this->assertStringContainsString('/startups/lima-water', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('"@type":"PodcastEpisode"', (string) $this->get('/stories/episode-1')->getContent());
        $this->get('/stories/draft-story')->assertNotFound();
        $this->get('/stories?kind=podcast')->assertInertia(fn ($p) => $p->has('stories', 1)->where('stories.0.slug', 'episode-1'));

        // The live venture page: what it does and its stories, never the pitch.
        $venturePage = $this->get('/startups/lima-water')->assertInertia(fn ($p) => $p->component('public/startup')->where('venture.name', 'Lima Water')->where('stories.0.slug', 'lima-water-40-farms'));
        $this->assertStringNotContainsString('987654', (string) $venturePage->getContent());
        $this->get('/startups/secret-draft')->assertNotFound();

        $sitemap = (string) $this->get('/sitemap.xml')->assertOk()->getContent();
        foreach (['/stories/lima-water-40-farms', '/stories/episode-1', '/startups/lima-water', '/funding-report'] as $path) {
            $this->assertStringContainsString($path, $sitemap);
        }
        $this->assertStringNotContainsString('draft-story', $sitemap);
        $this->assertStringNotContainsString('secret-draft', $sitemap);
    }

    public function test_the_funding_report_merges_small_groups_has_no_names_and_premium_is_sold_after_30_rounds(): void
    {
        // 12 funded ventures: Gauteng 6, Western Cape 3, KwaZulu-Natal 2, Limpopo 1.
        $provinces = array_merge(array_fill(0, 6, 'gauteng'), array_fill(0, 3, 'western_cape'), array_fill(0, 2, 'kwazulu_natal'), ['limpopo']);
        $sectors = array_merge(array_fill(0, 5, 'agriculture'), array_fill(0, 4, 'technology'), array_fill(0, 3, 'health'));
        foreach ($provinces as $i => $province) {
            $this->round($this->venture('Venture Zeta '.$i, 'live', $province, $sectors[$i]), 100000 * ($i + 1));
        }
        $this->round($this->venture('Lonely Q4', 'live'), 50000, '2026-11-01');

        $data = FundingReport::build('2027-q1');
        $this->assertSame([12, 12, 7800000], [$data['totals']['rounds'], $data['totals']['ventures'], $data['totals']['raised']]);
        $this->assertSame([['Gauteng', 6], ['Other', 6]], array_map(fn ($g) => [$g['label'], $g['ventures']], $data['byProvince']));
        $this->assertSame([['Agriculture and farming', 5], ['Other', 7]], array_map(fn ($g) => [$g['label'], $g['ventures']], $data['bySector']));
        foreach (['byProvince', 'bySector', 'byStage'] as $key) {
            foreach ($data[$key] as $g) {
                $this->assertGreaterThanOrEqual(5, $g['ventures']);
            }
        }
        // A quarter with one venture: no breakdowns, no money totals.
        $small = FundingReport::build('2026-q4');
        $this->assertSame([1, null, []], [$small['totals']['rounds'], $small['totals']['raised'], $small['byProvince']]);

        $this->actingAs(User::factory()->create())->post(route('ecosystem.admin.report.publish'), ['quarter' => '2027-q1'])->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/funding-report?quarter=2027-q1')->assertInertia(fn ($p) => $p->where('preview.totals.rounds', 12)->where('verifiedRounds', 13));
        $this->actingAs($this->admin)->post(route('ecosystem.admin.report.publish'), ['quarter' => '2027-q1', 'commentary' => 'A strong first quarter.'])->assertSessionHasNoErrors();
        $this->assertSame(1, FundingReportEdition::count());
        auth()->logout();

        // Free summary: headline figures and provinces only. No names anywhere.
        $page = $this->get('/funding-report')->assertInertia(fn ($p) => $p->component('public/funding-report')->where('edition.label', 'Q1 2027')
            ->where('edition.totals.raised', 7800000)->missing('edition.bySector')->where('premium', false)->where('onSale', false));
        $this->assertStringNotContainsString('Venture Zeta', (string) $page->getContent());
        $this->assertStringContainsString('"@type":"Report"', (string) $page->getContent());
        $buyer = User::factory()->create();
        $this->actingAs($buyer)->get('/funding-report/2027-q1.csv')->assertForbidden();
        // Not on sale before 30 checked rounds (decision 3).
        $this->actingAs($buyer)->get('/billing/checkout/funding_report')->assertNotFound();

        foreach (range(1, 17) as $i) {
            $this->round($this->venture('Later '.$i), 10000, '2027-04-01');
        }
        $this->assertTrue(FundingReport::onSale());
        $this->actingAs($buyer)->get('/funding-report')->assertInertia(fn ($p) => $p->where('onSale', true)->where('price', 250000));
        $this->assertNotSame(404, $this->actingAs($buyer)->get('/billing/checkout/funding_report')->status());

        Subscription::forceCreate(['user_id' => $buyer->id, 'plan_id' => Plan::where('key', 'funding_report')->value('id'), 'status' => 'active',
            'current_period_start' => now(), 'current_period_end' => now()->addMonths(3)]);
        $this->actingAs($buyer)->get('/funding-report/2027-q1')->assertInertia(fn ($p) => $p->where('premium', true)->has('edition.bySector', 2)->has('edition.byStage', 1));
        $csv = $this->actingAs($buyer)->get('/funding-report/2027-q1.csv')->assertOk()->getContent();
        $this->assertStringContainsString('"Q1 2027",Province,Gauteng,6,6,2100000', (string) $csv);
        $this->assertStringNotContainsString('Venture Zeta', (string) $csv);
        // The edition is frozen: later rounds do not change it.
        $this->assertSame(12, FundingReportEdition::firstOrFail()->data['totals']['rounds']);
        $this->travel(4)->months();
        $this->actingAs($buyer)->get('/funding-report/2027-q1.csv')->assertForbidden();
    }
}
