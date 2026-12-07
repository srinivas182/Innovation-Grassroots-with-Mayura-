<?php

namespace Tests\Feature\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Models\Page;
use App\Modules\Ecosystem\Support\SiteSettings;
use Database\Seeders\LegalPagesSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContentAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, LegalPagesSeeder::class]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_legal_pages_are_published_at_short_addresses(): void
    {
        $this->get('/privacy')->assertOk()->assertInertia(fn ($page) => $page->component('public/page')->where('page.title', 'Privacy notice')
            ->where('page.html', fn ($html) => str_contains($html, '<h2>Your rights</h2>')));
        $this->get('/terms')->assertOk();
        $this->get('/code-of-conduct')->assertOk()->assertSee('<meta name="description"', false);
    }

    public function test_staff_can_publish_a_page_without_a_developer(): void
    {
        $staff = $this->user('moderator');

        $this->actingAs($staff)->post('/admin/pages', [
            'title' => 'About us', 'slug' => 'about-us', 'body' => "## Who we are\n\nWe help founders.", 'published' => false,
        ])->assertSessionHasNoErrors();
        $page = Page::where('slug', 'about-us')->firstOrFail();

        auth()->logout();
        $this->get('/p/about-us')->assertNotFound();
        $this->actingAs($staff)->get('/p/about-us')->assertOk()->assertInertia(fn ($p) => $p->where('page.draft', true));

        $this->actingAs($staff)->put(route('ecosystem.admin.pages.update', $page), [
            'title' => 'About us', 'slug' => 'about-us', 'body' => "## Who we are\n\nWe help founders.", 'seo_description' => 'About Grassroots Enterprise.', 'published' => true,
        ]);
        auth()->logout();

        $this->get('/p/about-us')->assertOk()->assertSee('About Grassroots Enterprise.', false);
        $this->get('/sitemap.xml')->assertSee('/p/about-us', false)->assertSee('/privacy', false);
    }

    public function test_a_page_can_be_published_straight_away(): void
    {
        $this->actingAs($this->user('moderator'))->post('/admin/pages', ['title' => 'Events', 'slug' => 'events', 'body' => 'Coming soon.', 'published' => true])
            ->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/p/events')->assertOk();
    }

    public function test_page_html_is_sanitised(): void
    {
        $page = Page::create(['slug' => 'x', 'title' => 'X', 'body' => "<script>alert(1)</script>\n\n[click](javascript:alert(1))", 'published_at' => now()]);

        $this->assertStringNotContainsString('<script', $page->html());
        $this->assertStringNotContainsString('javascript:', $page->html());
    }

    public function test_page_addresses_are_checked_and_legal_pages_cannot_be_deleted(): void
    {
        $staff = $this->user('admin');

        $this->actingAs($staff)->post('/admin/pages', ['title' => 'A', 'slug' => 'Admin Page!', 'body' => 'x'])->assertSessionHasErrors('slug');
        $this->actingAs($staff)->post('/admin/pages', ['title' => 'A', 'slug' => 'dashboard', 'body' => 'x'])->assertSessionHasErrors('slug');
        $this->actingAs($staff)->delete(route('ecosystem.admin.pages.destroy', Page::where('slug', 'terms')->firstOrFail()))->assertStatus(422);
        $this->actingAs($this->user('founder'))->get('/admin/pages')->assertForbidden();
    }

    public function test_media_library_stores_public_images_with_alt_text(): void
    {
        Storage::fake('public');
        $staff = $this->user('moderator');

        $this->actingAs($staff)->post('/admin/media', ['file' => UploadedFile::fake()->image('hero.jpg')])->assertSessionHasErrors('alt');
        $this->actingAs($staff)->post('/admin/media', ['file' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'), 'alt' => 'x'])->assertSessionHasErrors('file');
        $this->actingAs($staff)->post('/admin/media', ['file' => UploadedFile::fake()->image('hero.jpg'), 'alt' => 'Founders at a workshop'])->assertSessionHasNoErrors();

        $this->actingAs($staff)->get('/admin/media')->assertInertia(fn ($p) => $p->has('media', 1)->where('media.0.alt', 'Founders at a workshop'));
    }

    public function test_default_prices_show_on_the_landing_page_and_admins_can_change_them(): void
    {
        $this->get('/')->assertInertia(fn ($p) => $p->where('pricing.investor_monthly', 450)->where('pricing.organisation_yearly', 24000));

        $this->actingAs($this->user('moderator'))->get('/admin/settings')->assertForbidden();

        $admin = $this->user('admin');
        $this->actingAs($admin)->put('/admin/settings', ['investor_monthly' => 500, 'investor_yearly' => 5000, 'organisation_yearly' => 30000, 'organisation_growth_yearly' => 65000, 'note' => 'Excl. VAT'])
            ->assertSessionHasNoErrors();

        $this->assertSame(500, SiteSettings::get('pricing')['investor_monthly']);
        auth()->logout();
        $this->get('/')->assertInertia(fn ($p) => $p->where('pricing.investor_monthly', 500)->where('pricing.note', 'Excl. VAT'));
        $this->assertDatabaseHas('audit_events', ['action' => 'settings.pricing_changed']);
    }
}
