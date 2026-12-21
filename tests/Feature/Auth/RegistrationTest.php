<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SignUpDetails;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;
    use SignUpDetails;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Thandi Mokoena',
            'email' => 'thandi@example.com',
            'mobile' => '082 123 4567',
            'date_of_birth' => now()->subYears(22)->toDateString(),
            'password' => 'password',
            'password_confirmation' => 'password',
            'roles' => ['innovator'], 'innovator_type' => 'community', 'idea_summary' => 'Solar fridges for spaza shops.',
            'industries' => ['energy'], 'assistance' => ['product_testing'],
            'preferred_channel' => 'whatsapp',
            'accept_terms' => true, 'accept_data' => true,
            ...self::aboutYou(),
        ], $overrides);
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('identity/register')->has('roles', 7)->where('roles.0.value', 'innovator'));
    }

    public function test_new_users_can_register_and_get_a_code(): void
    {
        $response = $this->post('/register', $this->payload());

        $this->assertAuthenticated();
        $response->assertRedirect(route('identity.mobile.show', absolute: false));

        $user = User::where('email', 'thandi@example.com')->firstOrFail();
        $this->assertSame('+27821234567', $user->mobile);
        $this->assertSame(AccountStatus::Active, $user->status);
        $this->assertSame(['founder', 'student'], collect($user->roleNames())->sort()->values()->all());
        $this->assertSame('JHB', $user->profile?->municipality_code);
        $this->assertSame('student', $user->active_role);
        $this->assertNotNull($user->profile);
        $this->assertNotNull($user->terms_accepted_at);

        /** @var FakeMessaging $messaging */
        $messaging = app(FakeMessaging::class);
        $this->assertCount(1, $messaging->sentTo('+27821234567'));
        $this->assertDatabaseHas('audit_events', ['action' => 'user.registered', 'subject_id' => $user->id]);
        // S26 Part A An email code goes out too, and the account waits for both.
        $this->assertDatabaseHas('one_time_codes', ['user_id' => $user->id, 'purpose' => 'verify_email', 'channel' => 'email']);
        $this->assertNull($user->email_verified_at);
        $this->get('/dashboard')->assertRedirect(route('identity.mobile.show'));
        $this->get(route('identity.mobile.show'))->assertInertia(fn ($page) => $page->where('emailDone', false)->where('mobileDone', false)->where('maskedEmail', 'th****@example.com'));
    }

    public function test_under_18s_wait_for_guardian_consent(): void
    {
        $this->post('/register', $this->payload(['date_of_birth' => now()->subYears(15)->toDateString()]));

        $user = User::where('email', 'thandi@example.com')->firstOrFail();
        $this->assertSame(AccountStatus::PendingGuardian, $user->status);

        $user->forceFill(['mobile_verified_at' => now(), 'email_verified_at' => now()])->save();
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('identity.guardian.pending'));
        $this->actingAs($user)->get(route('identity.guardian.pending'))->assertOk();
    }

    public function test_staff_roles_cannot_be_self_selected(): void
    {
        $this->post('/register', $this->payload(['roles' => ['admin']]))->assertSessionHasErrors('roles.0');
        $this->assertGuest();
    }

    public function test_mobile_must_be_south_african_and_terms_accepted(): void
    {
        $this->post('/register', $this->payload(['mobile' => '+44 7700 900123', 'accept_terms' => false]))
            ->assertSessionHasErrors(['mobile', 'accept_terms']);
    }

    public function test_mobile_numbers_must_be_unique_in_any_format(): void
    {
        User::factory()->create(['mobile' => '+27821234567']);

        $this->post('/register', $this->payload(['mobile' => '0821234567']))->assertSessionHasErrors('mobile');
    }
}
