<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Models\SocialAccount;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use Tests\Concerns\SignUpDetails;
use Tests\TestCase;

class SocialSignInTest extends TestCase
{
    use RefreshDatabase;
    use SignUpDetails;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret',
            'services.facebook.client_id' => null, 'services.facebook.client_secret' => null]);
    }

    private function fakeGoogle(string $id, string $email, string $name = 'Thandi Mokoena'): void
    {
        $user = (new SocialUser)->setRaw(['email_verified' => true])->map(['id' => $id, 'email' => $email, 'name' => $name]);
        Socialite::shouldReceive('driver->user')->andReturn($user);
    }

    public function test_providers_without_keys_are_hidden(): void
    {
        $this->get('/auth/facebook/redirect')->assertNotFound();
        $this->get('/login')->assertInertia(fn ($page) => $page->where('socialProviders', ['google']));
    }

    public function test_a_linked_account_signs_in(): void
    {
        $user = User::factory()->create();
        $user->assignRole('student');
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_id' => 'g-1', 'email' => $user->email]);
        $this->fakeGoogle('g-1', $user->email);

        $this->get('/auth/google/callback')->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_roles_that_need_two_step_still_get_a_code(): void
    {
        $user = User::factory()->create();
        $user->assignRole('investor');
        SocialAccount::create(['user_id' => $user->id, 'provider' => 'google', 'provider_id' => 'g-2', 'email' => $user->email]);
        $this->fakeGoogle('g-2', $user->email);

        $this->get('/auth/google/callback')->assertRedirect(route('identity.two-step.show'));
        $this->assertGuest();
    }

    public function test_an_existing_email_is_never_linked_automatically(): void
    {
        $user = User::factory()->create(['email' => 'thandi@example.com']);
        $this->fakeGoogle('g-3', 'thandi@example.com');

        $this->get('/auth/google/callback')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(0, SocialAccount::count());
        $this->assertSame(0, $user->socialAccounts()->count());
    }

    public function test_a_new_email_goes_to_sign_up_and_is_linked_after(): void
    {
        $this->fakeGoogle('g-4', 'new@example.com', 'New Person');

        $this->get('/auth/google/callback')->assertRedirect(route('register'));
        $this->get('/register')->assertInertia(fn ($page) => $page->where('social.email', 'new@example.com')->where('social.provider', 'Google'));

        $this->post('/register', [
            'name' => 'New Person', 'email' => 'new@example.com', 'mobile' => '082 123 4567',
            'date_of_birth' => now()->subYears(22)->toDateString(), 'password' => 'password', 'password_confirmation' => 'password',
            'roles' => ['student'], 'preferred_channel' => 'whatsapp', 'accept_terms' => true, 'accept_data' => true, ...self::aboutYou(),
        ])->assertRedirect(route('identity.mobile.show'));

        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertTrue($user->socialAccounts()->where('provider', 'google')->where('provider_id', 'g-4')->exists());
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_signed_in_people_link_and_unlink(): void
    {
        $user = User::factory()->create();
        $this->fakeGoogle('g-5', 'other@gmail.com');

        $this->actingAs($user)->get('/auth/google/callback')->assertRedirect(route('identity.settings.security'));
        $this->assertTrue($user->socialAccounts()->where('provider_id', 'g-5')->exists());

        $this->actingAs($user)->get(route('identity.settings.security'))
            ->assertInertia(fn ($page) => $page->where('social.0.linked', true)->where('social.0.linkedEmail', 'other@gmail.com'));

        $this->actingAs($user)->delete(route('identity.social.unlink', 'google'))->assertRedirect();
        $this->assertSame(0, $user->socialAccounts()->count());
    }

    public function test_an_account_linked_to_someone_else_is_refused(): void
    {
        $owner = User::factory()->create();
        SocialAccount::create(['user_id' => $owner->id, 'provider' => 'google', 'provider_id' => 'g-6', 'email' => 'x@gmail.com']);
        $other = User::factory()->create();
        $this->fakeGoogle('g-6', 'x@gmail.com');

        $this->actingAs($other)->get('/auth/google/callback')->assertSessionHasErrors('social');
        $this->assertSame(0, $other->socialAccounts()->count());
    }
}
