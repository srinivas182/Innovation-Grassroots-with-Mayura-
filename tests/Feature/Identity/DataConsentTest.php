<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\GuardianConsent;
use App\Modules\Identity\Support\DataConsent;
use App\Modules\Platform\Models\AuditEvent;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Models\UserNotification;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SignUpDetails;
use Tests\TestCase;

/** S24 POPIA permission to hold a person's personal information. */
class DataConsentTest extends TestCase
{
    use RefreshDatabase;
    use SignUpDetails;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    /** @return array<string, mixed> */
    private function signUp(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Thandi Mokoena', 'email' => 'thandi@example.com', 'mobile' => '082 123 4567',
            'date_of_birth' => now()->subYears(22)->toDateString(), 'password' => 'password', 'password_confirmation' => 'password',
            'roles' => ['student'], 'preferred_channel' => 'whatsapp', 'accept_terms' => true, 'accept_data' => true, ...self::aboutYou(),
        ], $overrides);
    }

    public function test_sign_up_asks_for_permission_on_its_own_and_records_it(): void
    {
        $this->post('/register', $this->signUp(['accept_data' => false]))->assertSessionHasErrors('accept_data');
        $this->assertSame(0, User::count());

        $this->post('/register', $this->signUp())->assertSessionHasNoErrors();
        $user = User::where('email', 'thandi@example.com')->firstOrFail();
        $consent = DataConsent::current($user);
        $this->assertNotNull($consent);
        $this->assertSame(DataConsent::VERSION, $consent->version);
        $event = AuditEvent::where('action', 'consent.granted')->where('subject_id', $consent->id)->latest('id')->firstOrFail();
        $this->assertSame('registration', $event->after['how'] ?? null);
    }

    public function test_people_without_permission_are_asked_before_using_the_platform(): void
    {
        $user = User::factory()->withoutDataConsent()->create();
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('identity.data-consent.show'));
        $this->actingAs($user)->get('/consent/data')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('identity/data-consent')->where('version', DataConsent::VERSION)->where('renewal', false)->has('statement', 6));

        $this->actingAs($user)->post('/consent/data', ['agree' => false])->assertSessionHasErrors('agree');
        $this->actingAs($user)->post('/consent/data', ['agree' => true])->assertRedirect(route('dashboard'));
        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->actingAs($user)->get('/consent/data')->assertRedirect(route('dashboard'));
    }

    public function test_a_new_statement_version_asks_everyone_again(): void
    {
        $user = User::factory()->create();
        Consent::where('user_id', $user->id)->where('purpose', DataConsent::PURPOSE)->update(['version' => '2020-01']);

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('identity.data-consent.show'));
        $this->actingAs($user)->get('/consent/data')->assertInertia(fn (Assert $p) => $p->where('renewal', true));
        $this->actingAs($user)->post('/consent/data', ['agree' => true]);
        $this->assertSame(DataConsent::VERSION, DataConsent::current($user)?->version);
    }

    public function test_withdrawing_opens_a_deletion_request_and_giving_it_again_closes_it(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole('moderator');
        $user = User::factory()->create();
        $this->actingAs($user)->get('/settings/consent')->assertInertia(fn (Assert $p) => $p->where('data.givenOn', fn ($on) => $on !== null));

        $this->actingAs($user)->post('/consent/data/withdraw', ['confirm' => false])->assertSessionHasErrors('confirm');
        $this->actingAs($user)->post('/consent/data/withdraw', ['confirm' => true, 'reason' => 'Moving on'])->assertRedirect(route('identity.data-consent.show'));
        $case = SafeguardingCase::where('reporter_id', $user->id)->where('kind', 'popia')->where('reason', 'deletion')->firstOrFail();
        $this->assertSame('consent', $case->source);
        $this->assertSame('open', $case->status);
        $this->assertNull(DataConsent::current($user));
        $this->assertTrue(UserNotification::where('user_id', $staff->id)->where('action_url', '/admin/cases/'.$case->id)->exists());
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('identity.data-consent.show'));
        $this->actingAs($user)->get('/consent/data')->assertInertia(fn (Assert $p) => $p->where('deletionRequestedOn', fn ($on) => $on !== null));

        // Withdrawing twice keeps one request.
        DataConsent::withdraw($user);
        $this->assertSame(1, SafeguardingCase::where('reporter_id', $user->id)->count());

        $this->actingAs($user)->post('/consent/data', ['agree' => true]);
        $this->assertSame('resolved', $case->fresh()?->status);
        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    public function test_a_guardian_gives_permission_for_a_child(): void
    {
        $guardian = User::factory()->create(['mobile' => '+27835551234', 'mobile_verified_at' => now()]);
        $guardian->assignRole('guardian');
        $child = User::factory()->minor()->withoutDataConsent()->create();
        $consent = GuardianConsent::create(['minor_id' => $child->id, 'guardian_name' => 'Nomsa Dube', 'guardian_mobile' => '+27835551234', 'relationship' => 'mother',
            'token_hash' => hash('sha256', 'T'.str_repeat('b', 47)), 'status' => GuardianConsent::INVITED, 'invited_at' => now()]);

        $this->actingAs($guardian)->post(route('identity.guardian.mine.consent', $consent), ['agree' => true])->assertSessionHasNoErrors();
        $this->assertNotNull(DataConsent::current($child));
        $this->assertFalse(DataConsent::needed($child->fresh() ?? $child));
        $this->actingAs($child->fresh() ?? $child)->get('/dashboard')->assertOk();
    }

    public function test_staff_see_the_consent_register_and_others_do_not(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $user = User::factory()->withoutDataConsent()->create(['name' => 'Sipho Ndlovu']);
        DataConsent::grant($user, 'sign_in');

        $this->actingAs($moderator)->get('/admin/consents')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/consents')
            ->where('totals.current', 2)->where('events.0.name', 'Sipho Ndlovu')->where('events.0.how', 'On sign-in'));
        $csv = $this->actingAs($moderator)->get('/admin/consents.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Sipho Ndlovu', $csv);
        $this->actingAs($user)->get('/admin/consents')->assertForbidden();
    }
}
