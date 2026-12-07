<?php

namespace Tests\Feature\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Ecosystem\Models\EventRegistration;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ProviderProfile;
use App\Modules\Ecosystem\Models\QuoteRequest;
use App\Modules\Platform\Billing\Billing;
use App\Modules\Platform\Billing\Models\Plan;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProvidersAndEventsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
        $this->travelTo(Carbon::parse('2027-04-05 09:00'));
    }

    /** @return array<string, mixed> */
    private function profile(array $override = []): array
    {
        return $override + [
            'business_name' => 'Ubuntu Bookkeepers', 'summary' => 'Bookkeeping, payroll and SARS returns for small businesses in Gauteng since 2015.',
            'services' => ['Bookkeeping', 'Payroll', 'VAT returns'], 'specialisms' => ['bookkeeping', 'sars'], 'provinces' => ['gauteng'], 'remote' => true,
            'price_guide' => 'From R1 200 a month', 'perk' => 'First month half price', 'professional_body' => 'SAIPA', 'membership_number' => '12345',
            'proof' => UploadedFile::fake()->create('saipa.pdf', 20, 'application/pdf'),
        ];
    }

    public function test_providers_are_listed_after_checks_and_the_plan_and_founders_get_quotes_in_two_taps(): void
    {
        $provider = User::factory()->create(['name' => 'Kabelo Mokoena']);
        $this->actingAs($provider)->post(route('ecosystem.provider.save'), array_diff_key($this->profile(), ['proof' => 1]))->assertSessionHasErrors('proof');
        $this->actingAs($provider)->post(route('ecosystem.provider.save'), $this->profile())->assertSessionHasNoErrors();
        $profile = ProviderProfile::firstOrFail();
        $this->actingAs($provider)->get('/provider')->assertInertia(fn ($p) => $p->where('status', 'checking'));

        $founder = User::factory()->create(['name' => 'Ayanda Zulu']);
        $founder->assignRole('founder');
        $this->actingAs($founder)->get('/providers')->assertInertia(fn ($p) => $p->has('providers.data', 0));

        // Staff check the credentials; the proof is for the provider and staff only.
        $staff = User::factory()->create();
        $staff->assignRole('moderator');
        $proof = $this->actingAs($staff)->get('/admin/providers')->assertInertia(fn ($p) => $p->has('pending', 1))->viewData('page')['props']['pending'][0]['proof'];
        $this->actingAs($staff)->get($proof)->assertOk();
        $this->actingAs($founder)->get($proof)->assertForbidden();
        $this->actingAs($founder)->post(route('ecosystem.providers.verify', $profile), ['decision' => 'verify'])->assertForbidden();
        $this->actingAs($staff)->post(route('ecosystem.providers.verify', $profile), ['decision' => 'verify']);
        $this->actingAs($provider)->get('/provider')->assertInertia(fn ($p) => $p->where('status', 'needs_plan'));

        // The provider plan lists them.
        $billing = app(Billing::class);
        $billing->paid($billing->start($provider, Plan::where('key', 'service_provider')->firstOrFail(), null, null), 'eft');
        $this->actingAs($founder)->get('/providers?specialism=sars&province=gauteng')->assertInertia(fn ($p) => $p->has('providers.data', 1)->where('providers.data.0.perk', 'First month half price'));
        $this->actingAs($founder)->get('/providers?specialism=ip')->assertInertia(fn ($p) => $p->has('providers.data', 0));

        // Two taps: the request is pre-filled, then sent.
        $need = $this->actingAs($founder)->get('/providers/'.$profile->slug)->viewData('page')['props']['provider']['services'][0];
        $this->assertSame('Bookkeeping', $need);
        $this->actingAs($founder)->post(route('ecosystem.providers.request', $profile), ['need' => 'Hi Ubuntu Bookkeepers, please send me a quote for help with bookkeeping.'])->assertSessionHasNoErrors();
        $this->assertTrue(UserNotification::where('user_id', $provider->id)->where('title', 'New quote request')->exists());
        $quote = QuoteRequest::firstOrFail();

        // Reviews only after an accepted quote.
        $this->actingAs($founder)->post(route('ecosystem.quotes.review', $quote), ['rating' => 5])->assertForbidden();
        $this->actingAs($founder)->post(route('ecosystem.quotes.quote', $quote), ['amount' => 1, 'quote_note' => 'xxxxxxxxxxxx', 'valid_until' => '2027-04-30'])->assertForbidden();
        $this->actingAs($provider)->post(route('ecosystem.quotes.quote', $quote), ['amount' => 1500, 'quote_note' => 'Monthly bookkeeping and VAT.', 'valid_until' => '2027-04-30'])->assertSessionHasNoErrors();
        $this->actingAs($founder)->post(route('ecosystem.quotes.respond', $quote), ['decision' => 'accept'])->assertSessionHasNoErrors();
        $this->actingAs($founder)->post(route('ecosystem.quotes.review', $quote), ['rating' => 4, 'body' => 'Quick and clear.'])->assertSessionHasNoErrors();
        $this->actingAs($founder)->post(route('ecosystem.quotes.review', $quote), ['rating' => 5])->assertStatus(422);
        $this->actingAs($founder)->get('/providers')->assertInertia(fn ($p) => $p->where('providers.data.0.rating', 4)->where('providers.data.0.reviews', 1));

        // Changing credentials needs a new check.
        $this->actingAs($provider)->post(route('ecosystem.provider.save'), array_diff_key($this->profile(['membership_number' => '99999']), ['proof' => 1]))->assertSessionHasNoErrors();
        $this->assertNull($profile->fresh()?->verified_at);
    }

    public function test_events_with_a_waiting_list_reminders_and_a_recording_on_the_pitch_page(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('corporate_admin');
        $organisation = Organisation::create(['name' => 'Joburg Innovation Hub', 'slug' => 'jih', 'type' => 'corporate', 'verified_at' => now()]);
        $organisation->members()->attach($admin->id, ['role' => 'admin']);
        $founder = User::factory()->create();
        $founder->assignRole('founder');
        $venture = Venture::create(['created_by' => $founder->id, 'kind' => 'market_ready', 'name' => 'Lima Water', 'slug' => 'lima-water', 'stage' => 'pilot', 'status' => 'live', 'listed_at' => now()]);
        Pitch::create(['venture_id' => $venture->id, 'status' => 'listed']);
        $draft = Venture::create(['created_by' => $founder->id, 'kind' => 'market_ready', 'name' => 'Draft Co', 'slug' => 'draft-co', 'stage' => 'idea', 'status' => 'draft']);

        $event = [
            'title' => 'Water demo day', 'kind' => 'demo_day', 'description' => 'Five checked water ventures pitch to investors.',
            'starts_at' => '2027-04-10T14:00', 'ends_at' => '2027-04-10T16:00', 'location' => 'Braamfontein', 'online' => false, 'capacity' => 1,
            'organisation_id' => $organisation->id, 'publish' => true,
        ];
        $this->actingAs($founder)->post(route('ecosystem.events.store'), $event)->assertSessionHasErrors('organisation_id');
        $this->actingAs($admin)->post(route('ecosystem.events.store'), $event)->assertSessionHasNoErrors();
        $model = Event::firstOrFail();
        $this->assertSame('2027-04-10 14:00', $model->starts_at->setTimezone('Africa/Johannesburg')->format('Y-m-d H:i'));

        auth()->logout();
        $this->get('/events')->assertInertia(fn ($p) => $p->component('events/index')->where('upcoming.0.title', 'Water demo day')->where('upcoming.0.spaces', 1));

        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->actingAs($first)->post(route('ecosystem.events.register', $model));
        $this->actingAs($second)->post(route('ecosystem.events.register', $model))->assertSessionHas('status', 'event-waitlist');
        $this->actingAs($first)->delete(route('ecosystem.events.cancel', $model));
        $this->assertSame('registered', EventRegistration::where('user_id', $second->id)->value('status'));
        $this->assertTrue(UserNotification::where('user_id', $second->id)->where('title', 'like', 'A place opened%')->exists());

        // Reminders a day and an hour before, once each.
        $this->travelTo(Carbon::parse('2027-04-09 15:00', 'Africa/Johannesburg'));
        $this->artisan('events:reminders');
        $this->artisan('events:reminders');
        $this->travelTo(Carbon::parse('2027-04-10 13:10', 'Africa/Johannesburg'));
        $this->artisan('events:reminders');
        $this->assertSame(['Tomorrow: Water demo day', 'In an hour: Water demo day'],
            UserNotification::where('user_id', $second->id)->where('title', 'like', '%: Water demo day')->orderBy('id')->pluck('title')->all());

        // Pitching ventures (listed only), then the recording link after the event.
        $this->actingAs($admin)->put(route('ecosystem.events.pitches', $model), ['ventures' => [$draft->id]])->assertSessionHasErrors('ventures.0');
        $this->actingAs($admin)->put(route('ecosystem.events.pitches', $model), ['ventures' => [$venture->id]])->assertSessionHasNoErrors();
        $update = array_merge($event, ['starts_at' => '2027-04-10T14:00', 'ends_at' => '2027-04-10T16:00']);
        $this->actingAs($admin)->put(route('ecosystem.events.update', $model), $update + ['recording_url' => 'https://example.com/video'])->assertSessionHasErrors('recording_url');
        $this->actingAs($admin)->put(route('ecosystem.events.update', $model), $update + ['recording_url' => 'https://youtu.be/abc123XYZ'])->assertSessionHasNoErrors();
        $this->assertTrue(UserNotification::where('user_id', $founder->id)->where('title', 'like', 'The Water demo day recording%')->exists());

        $this->actingAs($founder)->get(route('ventures.preview', $venture))->assertInertia(fn ($p) => $p->where('listing.recordings.0.url', 'https://youtu.be/abc123XYZ'));

        $registration = EventRegistration::where('user_id', $second->id)->firstOrFail();
        $this->actingAs($admin)->put(route('ecosystem.events.attendance', $model), ['attended' => [$registration->id]]);
        $this->assertNotNull($registration->fresh()?->attended_at);
        $this->actingAs($first)->put(route('ecosystem.events.attendance', $model), ['attended' => []])->assertForbidden();
    }
}
