<?php

namespace Tests\Feature\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Models\Story;
use App\Modules\Ecosystem\Support\ImpactMetrics;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_landing_page_shows_only_published_stories(): void
    {
        $this->get('/')->assertInertia(fn ($page) => $page->has('stories', 0));

        Story::create(['kind' => 'story', 'slug' => 'live-one', 'title' => 'Live story', 'summary' => 'S', 'body' => 'B', 'published_at' => now()]);
        Story::create(['kind' => 'story', 'slug' => 'draft-one', 'title' => 'Draft story', 'summary' => 'S', 'body' => 'B']);

        $this->get('/')->assertInertia(fn ($page) => $page->has('stories', 1)->where('stories.0.slug', 'live-one'));
    }

    public function test_landing_page_renders_with_live_figures_and_faqs(): void
    {
        $this->get('/')->assertOk()
            ->assertInertia(fn ($page) => $page->component('public/landing')
                ->where('impact.learners', 0)
                ->where('impact.investmentRaised', 0)
                ->has('faqs', 7));
    }

    public function test_landing_page_has_search_and_answer_engine_metadata(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringContainsString('<title inertia>Grassroots Enterprise</title>', $html);
        $this->assertStringContainsString('<meta name="description"', $html);
        $this->assertStringContainsString('<link rel="canonical" href="http://localhost"', $html);
        $this->assertStringContainsString('property="og:title"', $html);
        $this->assertStringContainsString('"@type":"Organization"', $html);
        $this->assertStringContainsString('"@type":"WebSite"', $html);
        $this->assertStringContainsString('"@type":"FAQPage"', $html);
        $this->assertStringContainsString('When can a team pitch to investors?', $html);
    }

    public function test_private_pages_do_not_get_public_metadata(): void
    {
        $user = User::factory()->create();
        $user->assignRole('student');

        $html = $this->actingAs($user)->get('/dashboard')->getContent();
        $this->assertStringNotContainsString('application/ld+json', $html);
    }

    public function test_impact_shows_totals_only_and_filters_ventures(): void
    {
        $founder = User::factory()->create();
        Venture::create(['name' => 'A', 'slug' => 'a', 'created_by' => $founder->id, 'province' => 'gauteng', 'sector' => 'retail', 'status' => 'in_review']);
        Venture::create(['name' => 'B', 'slug' => 'b', 'created_by' => $founder->id, 'province' => 'limpopo', 'sector' => 'agriculture', 'status' => 'live']);
        Venture::create(['name' => 'C', 'slug' => 'c', 'created_by' => $founder->id, 'province' => 'limpopo', 'sector' => 'agriculture', 'status' => 'draft']);

        $this->get('/impact')->assertOk()
            ->assertInertia(fn ($page) => $page->component('public/impact')
                ->where('impact.venturesRegistered', 2)
                ->where('impact.vettedMentors', 0)
                ->has('provinces', 9)
                ->missing('ventures'));

        $this->get('/impact?province=limpopo')->assertInertia(fn ($page) => $page->where('impact.venturesRegistered', 1));
        $this->get('/impact?province=gauteng&sector=agriculture')->assertInertia(fn ($page) => $page->where('impact.venturesRegistered', 0));
        $this->get('/impact?province=texas')->assertSessionHasErrors('province');
    }

    public function test_figures_are_cached_for_ten_minutes(): void
    {
        $this->get('/impact');
        $this->assertTrue(Cache::has('impact:v3:0:all:all'));

        $founder = User::factory()->create();
        Venture::create(['name' => 'A', 'slug' => 'a', 'created_by' => $founder->id, 'status' => 'live']);

        $this->assertSame(0, app(ImpactMetrics::class)->totals()['venturesRegistered']);
        $this->travel(11)->minutes();
        $this->assertSame(1, app(ImpactMetrics::class)->totals()['venturesRegistered']);
    }

    public function test_robots_blocks_everything_outside_production(): void
    {
        $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertSee('Disallow: /', false);
    }

    public function test_robots_in_production_allows_public_pages_and_lists_the_sitemap(): void
    {
        // Indexing follows SEARCH_INDEXING (on by default in production; off on the test domain until go-live).
        config(['app.search_indexing' => false]);
        $this->assertSame("User-agent: *\nDisallow: /\n", $this->get('/robots.txt')->getContent());
        $this->get('/')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        config(['app.search_indexing' => true]);
        $this->assertFalse($this->get('/')->headers->has('X-Robots-Tag'));

        $body = $this->get('/robots.txt')->getContent();
        $this->assertStringContainsString('Allow: /', $body);
        $this->assertStringContainsString('Disallow: /ventures', $body);
        $this->assertStringContainsString('Sitemap: http://localhost/sitemap.xml', $body);
    }

    public function test_sitemap_lists_public_pages(): void
    {
        $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>http://localhost/impact</loc>', false)
            ->assertDontSee('/dashboard', false);
    }
}
