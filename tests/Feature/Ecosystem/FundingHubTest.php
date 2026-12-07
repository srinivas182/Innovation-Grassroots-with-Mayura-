<?php

namespace Tests\Feature\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Models\FundingApplication;
use App\Modules\Ecosystem\Models\FundingProgramme;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use Database\Seeders\FundingProgrammesSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FundingHubTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, FundingProgrammesSeeder::class]);
    }

    private function founder(int $age = 25, ?string $province = 'limpopo'): User
    {
        $user = User::factory()->create(['date_of_birth' => now()->subYears($age)->toDateString()]);
        $user->assignRole('founder');
        $user->profile()->create(['province' => $province]);

        return $user;
    }

    private function programme(array $attributes = []): FundingProgramme
    {
        return FundingProgramme::create($attributes + [
            'slug' => 'gauteng-youth-fund', 'name' => 'Gauteng Youth Fund', 'provider' => 'Province', 'type' => 'grant',
            'summary' => 'A test programme.', 'url' => 'https://example.gov.za', 'provinces' => ['gauteng'],
            'deadline' => today()->addDays(7)->toDateString(), 'checklist' => ['ID', 'Business plan'],
        ]);
    }

    public function test_directory_lists_open_programmes_with_filters(): void
    {
        $this->programme(['slug' => 'closed', 'name' => 'Closed', 'deadline' => today()->subDay()->toDateString()]);
        $user = $this->founder();

        $this->actingAs($user)->get('/funding')->assertOk()
            ->assertInertia(fn ($page) => $page->component('funding/index')->has('programmes', 6));

        $this->actingAs($user)->get('/funding?type=loan')->assertInertia(fn ($page) => $page->has('programmes', 1)->where('programmes.0.slug', 'sefa-direct-lending'));
        $this->actingAs($user)->get('/funding?sector=technology')->assertInertia(fn ($page) => $page->where('programmes', fn ($p) => collect($p)->pluck('slug')->contains('tia-technology-funding') && ! collect($p)->pluck('slug')->contains('idc-funding')));
    }

    public function test_eligible_for_me_uses_age_and_province(): void
    {
        $this->programme();
        $older = $this->founder(40, 'limpopo');

        $this->actingAs($older)->get('/funding?eligible=1')
            ->assertInertia(fn ($page) => $page->where('programmes', fn ($p) => ! collect($p)->pluck('slug')->contains('nyda-grant-programme')
                && ! collect($p)->pluck('slug')->contains('gauteng-youth-fund')
                && collect($p)->pluck('slug')->contains('sefa-direct-lending')));

        $this->actingAs($this->founder(22, 'gauteng'))->get('/funding?eligible=1')
            ->assertInertia(fn ($page) => $page->where('programmes', fn ($p) => collect($p)->pluck('slug')->contains('nyda-grant-programme')
                && collect($p)->pluck('slug')->contains('gauteng-youth-fund')));
    }

    public function test_tracker_records_status_checklist_and_submission_date(): void
    {
        $programme = $this->programme();
        $user = $this->founder();

        $this->actingAs($user)->post(route('ecosystem.funding.track', $programme))->assertSessionHasNoErrors();
        $application = FundingApplication::firstOrFail();

        $this->actingAs($user)->patch(route('ecosystem.funding.applications.update', $application), ['checklist_done' => ['ID']])->assertSessionHasNoErrors();
        $this->actingAs($user)->patch(route('ecosystem.funding.applications.update', $application), ['checklist_done' => ['Passport']])->assertSessionHasErrors('checklist_done.0');
        $this->actingAs($user)->patch(route('ecosystem.funding.applications.update', $application), ['status' => 'submitted']);

        $application->refresh();
        $this->assertSame(['ID'], $application->checklist_done);
        $this->assertSame(today()->toDateString(), $application->submitted_on?->toDateString());

        $this->actingAs($this->founder())->patch(route('ecosystem.funding.applications.update', $application), ['status' => 'planning'])->assertForbidden();
    }

    public function test_deadline_alert_goes_once_seven_days_before_closing(): void
    {
        $programme = $this->programme();
        $later = $this->programme(['slug' => 'later', 'name' => 'Later', 'deadline' => today()->addDays(20)->toDateString()]);
        $user = $this->founder();
        $submitted = $this->founder();

        FundingApplication::create(['user_id' => $user->id, 'funding_programme_id' => $programme->id, 'status' => 'preparing']);
        FundingApplication::create(['user_id' => $user->id, 'funding_programme_id' => $later->id, 'status' => 'planning']);
        FundingApplication::create(['user_id' => $submitted->id, 'funding_programme_id' => $programme->id, 'status' => 'submitted']);

        $this->artisan('funding:deadline-alerts')->expectsOutput('Sent 1 deadline reminders.')->assertSuccessful();
        $this->artisan('funding:deadline-alerts')->expectsOutput('Sent 0 deadline reminders.');

        /** @var FakeMessaging $fake */
        $fake = app(WhatsAppGateway::class);
        $this->assertCount(1, $fake->sentTo((string) $user->mobile));
        $this->assertSame('funding_deadline', $fake->sentTo((string) $user->mobile)[0]['template']);
        $this->assertCount(0, $fake->sentTo((string) $submitted->mobile));
    }

    public function test_alert_job_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('funding:deadline-alerts');
    }

    public function test_only_staff_maintain_the_directory(): void
    {
        $this->actingAs($this->founder())->get('/admin/funding')->assertForbidden();

        $staff = User::factory()->create();
        $staff->assignRole('moderator');

        $this->actingAs($staff)->get('/admin/funding')->assertOk()->assertInertia(fn ($page) => $page->component('admin/funding/index')->has('programmes', 6));
        $this->actingAs($staff)->post('/admin/funding', [
            'name' => 'Township Innovation Prize', 'provider' => 'City', 'type' => 'competition', 'summary' => 'Prize money for township innovators.',
            'url' => 'https://example.org', 'amount_min' => 50000, 'amount_max' => 10000, 'always_open' => false, 'published' => true,
        ])->assertSessionHasErrors('amount_max');

        $this->actingAs($staff)->post('/admin/funding', [
            'name' => 'Township Innovation Prize', 'provider' => 'City', 'type' => 'competition', 'summary' => 'Prize money for township innovators.',
            'url' => 'https://example.org', 'provinces' => ['gauteng'], 'always_open' => true, 'published' => true, 'checklist' => ['Pitch video'],
        ])->assertRedirect(route('ecosystem.admin.funding.index'));

        $this->assertDatabaseHas('funding_programmes', ['slug' => 'township-innovation-prize', 'always_open' => true]);
    }
}
