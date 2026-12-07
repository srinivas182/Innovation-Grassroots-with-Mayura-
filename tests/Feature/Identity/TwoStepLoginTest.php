<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TwoStepLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function lastCode(): string
    {
        /** @var FakeMessaging $fake */
        $fake = app(WhatsAppGateway::class);
        preg_match('/(?<!\d)\d{6}(?!\d)/', json_encode(end($fake->sent)) ?: '', $m);

        return $m[0];
    }

    public function test_investors_must_enter_a_code_after_their_password(): void
    {
        $user = User::factory()->create();
        $user->assignRole('investor');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('identity.two-step.show'));
        $this->assertGuest();

        $this->get(route('identity.two-step.show'))->assertOk();

        $this->post(route('identity.two-step.verify'), ['code' => $this->lastCode()])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_code_keeps_the_person_signed_out(): void
    {
        $user = User::factory()->create();
        $user->assignRole('mentor');

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $wrong = $this->lastCode() === '000000' ? '111111' : '000000';

        $this->post(route('identity.two-step.verify'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_students_log_in_directly_unless_they_switch_it_on(): void
    {
        $user = User::factory()->create();
        $user->assignRole('student');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);

        $this->post('/logout');
        $user->forceFill(['two_step_enabled' => true])->save();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('identity.two-step.show'));
        $this->assertGuest();
    }

    public function test_the_challenge_page_needs_a_pending_login(): void
    {
        $this->get(route('identity.two-step.show'))->assertRedirect(route('login'));
    }

    public function test_required_roles_cannot_switch_two_step_off(): void
    {
        $user = User::factory()->create();
        $user->assignRole('investor');

        $this->actingAs($user)->patch(route('identity.settings.two-step'), ['enabled' => false])->assertSessionHasErrors('enabled');

        $student = User::factory()->create();
        $student->assignRole('student');
        $this->actingAs($student)->patch(route('identity.settings.two-step'), ['enabled' => true])->assertSessionHasNoErrors();
        $this->assertTrue($student->fresh()->two_step_enabled);
        $this->assertDatabaseHas('audit_events', ['action' => 'settings.two_step_changed', 'subject_id' => $student->id]);
    }
}
