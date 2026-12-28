<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Identity\Support\CriminalScreening;
use App\Modules\Platform\Integrations\Admin\Overrides;
use App\Modules\Platform\Integrations\Contracts\BackgroundCheckProvider;
use App\Modules\Platform\Integrations\Drivers\HuruBackgroundCheck;
use App\Modules\Platform\Integrations\Drivers\ManualBackgroundCheck;
use App\Modules\Ventures\Models\Document;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * S52 Optional automatic criminal record checks through HURU. Off: HQ records results by hand as before. On: the
 * applicant gives their SA ID, HURU is told, the check is ordered (by HQ or by itself), the result comes back by
 * postback, and a record found never rejects anyone by itself.
 */
class CriminalScreeningTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '8001015009087';

    private User $staff;

    private User $person;

    private MemberCheck $check;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
        $this->staff = User::factory()->create();
        $this->staff->assignRole('admin');
        $this->person = User::factory()->create(['name' => 'Lerato Investor']);
        $this->person->assignRole('investor');
        $this->check = MemberCheck::create(['user_id' => $this->person->id, 'role' => 'investor', 'status' => MemberCheck::IN_PROGRESS]);
    }

    private function huru(bool $automatic = false): void
    {
        config(['integrations.background.driver' => 'huru', 'services.huru.key' => 'test-key', 'services.huru.base_url' => 'https://huru.test/api',
            'services.huru.webhook_token' => 'secret-token', 'services.huru.automatic' => $automatic, 'services.huru.refresh_months' => 12]);
        $this->app->forgetInstance(BackgroundCheckProvider::class);
        $this->app->bind(BackgroundCheckProvider::class, HuruBackgroundCheck::class);
    }

    public function test_off_by_default_permission_needs_no_id_and_hq_records_by_hand(): void
    {
        Http::fake();
        $this->assertInstanceOf(ManualBackgroundCheck::class, app(BackgroundCheckProvider::class));
        $this->assertFalse(CriminalScreening::enabled());

        $this->actingAs($this->person)->post(route('identity.trust.criminal-consent'), ['accept' => true])->assertSessionHasNoErrors();
        $this->assertNotNull($this->check->fresh()?->criminal_consent_at);
        Http::assertNothingSent();

        $this->actingAs($this->staff)->post("/admin/verifications/{$this->check->id}/criminal", ['result' => 'clear', 'reference' => 'SAPS-1'])->assertSessionHasNoErrors();
        $fresh = $this->check->fresh();
        $this->assertSame(['clear', 'manual'], [$fresh?->criminal_result, $fresh?->criminal_provider]);
        $this->assertSame(now()->addMonths(12)->toDateString(), $fresh?->criminal_next_due_on?->toDateString());
    }

    public function test_on_the_applicant_gives_a_valid_sa_id_and_is_sent_to_a_store_when_not_captured(): void
    {
        $this->huru();
        Http::fake(['huru.test/api/core/search' => Http::response(['found' => false]), 'huru.test/api/core/notifyme' => Http::response(['ok' => true])]);

        $this->actingAs($this->person)->post(route('identity.trust.criminal-consent'), ['accept' => true])->assertSessionHasErrors('id_number');
        $this->actingAs($this->person)->post(route('identity.trust.criminal-consent'), ['accept' => true, 'id_number' => '8001015009088'])->assertSessionHasErrors('id_number');
        $this->actingAs($this->person)->post(route('identity.trust.criminal-consent'), ['accept' => true, 'id_number' => '800101 5009 087'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'PostNet or Jetline'));

        $check = $this->check->fresh();
        $this->assertSame([self::ID, 'awaiting_capture'], [$check?->criminal_id_number, $check?->criminal_status]);
        // Encrypted at rest.
        $this->assertStringNotContainsString(self::ID, (string) \DB::table('member_checks')->where('id', $this->check->id)->value('criminal_id_number'));
        Http::assertSent(fn (HttpRequest $r): bool => str_ends_with($r->url(), 'core/notifyme') && $r['identifier'] === self::ID && $r->hasHeader('Authorization', 'Bearer test-key'));

        // The applicant's page explains the next step; HQ sees the ID masked.
        $this->actingAs($this->person)->get('/trust-check')->assertInertia(fn (Assert $p) => $p->where('screening.status', 'awaiting_capture')
            ->where('steps', fn ($steps) => collect($steps)->firstWhere('key', 'criminal')['hint'] === 'Have your fingerprints taken, free, at any PostNet or Jetline with your ID. No booking needed.'));
        $page = $this->actingAs($this->staff)->get("/admin/verifications/{$this->check->id}");
        $page->assertInertia(fn (Assert $p) => $p->where('check.screening.idNumber', '800101****087')->where('check.screening.enabled', true));
        $this->assertStringNotContainsString(self::ID, (string) $page->getContent());
    }

    public function test_people_without_an_sa_id_are_checked_by_hand(): void
    {
        $this->huru();
        Http::fake();
        $this->actingAs($this->person)->post(route('identity.trust.criminal-consent'), ['accept' => true, 'not_sa' => true])->assertSessionHasNoErrors();
        $this->assertNull($this->check->fresh()?->criminal_id_number);
        Http::assertNothingSent();
    }

    public function test_capture_notice_then_hq_runs_the_check_and_a_clear_result_passes_with_the_report_kept(): void
    {
        $this->huru();
        $this->check->update(['criminal_consent_at' => now(), 'criminal_id_number' => self::ID, 'criminal_status' => 'awaiting_capture']);
        Http::fake(['huru.test/api/core/order' => Http::response(['reference' => 'HU-555', 'payment_url' => null])]);

        // Wrong secret: nothing happens.
        $this->postJson('/webhooks/huru/wrong', ['identifier' => self::ID, 'loaded' => true])->assertNotFound();
        $this->postJson('/webhooks/huru/secret-token', ['header' => 'notify', 'profileref' => 'P-1', 'identifier' => self::ID, 'loaded' => true])->assertOk()->assertJson(['matched' => true]);
        $this->assertSame('ready', $this->check->fresh()?->criminal_status);
        Http::assertNothingSent();

        $this->actingAs($this->staff)->post("/admin/verifications/{$this->check->id}/screening", ['action' => 'order'])->assertSessionHasNoErrors();
        $this->assertSame(['ordered', 'HU-555'], [$this->check->fresh()?->criminal_status, $this->check->fresh()?->criminal_reference]);

        $pdf = base64_encode('%PDF-1.4 '.str_repeat('x', 200));
        $this->postJson('/webhooks/huru/secret-token', ['reference' => 'HU-555', 'result' => 'No record found', 'pdf' => $pdf])->assertOk();
        $check = $this->check->fresh();
        $this->assertSame(['clear', 'done', 'huru'], [$check?->criminal_result, $check?->criminal_status, $check?->criminal_provider]);
        $this->assertNull($check?->criminal_checked_by);
        $this->assertSame(now()->addMonths(12)->toDateString(), $check?->criminal_next_due_on?->toDateString());
        $this->assertNotNull(Document::find($check?->criminal_document_id));
        $this->assertArrayNotHasKey('pdf', $check?->criminal_raw['last_report'] ?? []);
    }

    public function test_automatic_mode_orders_as_soon_as_the_fingerprints_are_on_file(): void
    {
        $this->huru(automatic: true);
        Http::fake(['huru.test/api/core/search' => Http::response(['found' => true, 'profileref' => 'P-9']), 'huru.test/api/core/order' => Http::response(['orderref' => 'HU-777'])]);
        $this->actingAs($this->person)->post(route('identity.trust.criminal-consent'), ['accept' => true, 'id_number' => self::ID])->assertSessionHasNoErrors();
        $check = $this->check->fresh();
        $this->assertSame(['ordered', 'HU-777'], [$check?->criminal_status, $check?->criminal_reference]);
        Http::assertSent(fn (HttpRequest $r): bool => str_ends_with($r->url(), 'core/order') && $r['profileref'] === 'P-9');
    }

    public function test_a_record_found_never_rejects_by_itself_it_holds_and_hq_decides(): void
    {
        $this->huru();
        $this->check->update(['status' => MemberCheck::APPROVED, 'criminal_consent_at' => now(), 'criminal_id_number' => self::ID, 'criminal_status' => 'ordered',
            'criminal_reference' => 'HU-9', 'criminal_result' => 'clear']);
        Http::fake();
        $this->postJson('/webhooks/huru/secret-token', ['reference' => 'HU-9', 'result' => 'Record found'])->assertOk();
        $check = $this->check->fresh();
        $this->assertSame([MemberCheck::APPROVED, 'record'], [$check?->status, $check?->criminal_result]);
        $this->assertNotNull($check?->criminal_hold_at);

        $this->actingAs($this->staff)->post("/admin/verifications/{$this->check->id}/screening", ['action' => 'accept'])->assertSessionHasErrors('note');
        $this->actingAs($this->staff)->post("/admin/verifications/{$this->check->id}/screening", ['action' => 'accept', 'note' => 'A 2004 traffic fine; not relevant.'])->assertSessionHasNoErrors();
        $check = $this->check->fresh();
        $this->assertNull($check?->criminal_hold_at);
        $this->actingAs($this->person)->get('/trust-check')->assertInertia(fn (Assert $p) => $p->where('steps', fn ($steps) => collect($steps)->firstWhere('key', 'criminal')['passed'] === true));
    }

    public function test_an_unreadable_report_goes_to_hq_instead_of_guessing(): void
    {
        $this->huru();
        $this->check->update(['criminal_consent_at' => now(), 'criminal_id_number' => self::ID, 'criminal_status' => 'ordered', 'criminal_reference' => 'HU-3']);
        Http::fake();
        $this->postJson('/webhooks/huru/secret-token', ['reference' => 'HU-3', 'result' => 'See attached'])->assertOk();
        $this->assertSame(['needs_review', null], [$this->check->fresh()?->criminal_status, $this->check->fresh()?->criminal_result]);
    }

    public function test_the_daily_command_orders_yearly_checks_and_collects_late_results(): void
    {
        $this->huru();
        $this->check->update(['status' => MemberCheck::APPROVED, 'criminal_consent_at' => now()->subYear(), 'criminal_id_number' => self::ID,
            'criminal_result' => 'clear', 'criminal_status' => 'done', 'criminal_next_due_on' => now()->toDateString()]);
        Http::fake(['huru.test/api/core/search' => Http::response(['loaded' => true]), 'huru.test/api/core/order' => Http::response(['reference' => 'HU-Y2'])]);
        $this->artisan('identity:criminal-checks')->expectsOutputToContain('Yearly checks ordered: 1')->assertSuccessful();
        $check = $this->check->fresh();
        // The last result stands until the new one arrives.
        $this->assertSame(['ordered', 'HU-Y2', 'clear'], [$check?->criminal_status, $check?->criminal_reference, $check?->criminal_result]);
    }

    public function test_switched_on_in_admin_integrations_and_tested_by_registering_the_postback(): void
    {
        $this->actingAs($this->staff)->put('/admin/integrations/huru', ['enabled' => true, 'values' => ['api_key' => 'huru-key-1234', 'base_url' => 'https://huru.test/api',
            'webhook_token' => 'long-random-secret', 'automatic' => 'yes', 'refresh_months' => '12']])->assertSessionHasNoErrors();
        Overrides::apply();
        $this->assertSame(['huru', true], [config('integrations.background.driver'), config('services.huru.automatic')]);
        $this->app->forgetInstance(BackgroundCheckProvider::class);
        $this->assertTrue(CriminalScreening::enabled());

        Http::fake(['huru.test/api/core/setup' => Http::response(['ok' => true])]);
        $this->actingAs($this->staff)->post('/admin/integrations/huru/test')->assertSessionHas('integrationTest', fn ($r) => $r['ok'] === true);
        Http::assertSent(fn (HttpRequest $r): bool => str_ends_with($r->url(), 'core/setup') && str_ends_with((string) $r['postback_url'], '/webhooks/huru/long-random-secret'));
    }
}
