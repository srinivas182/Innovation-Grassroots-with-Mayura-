<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Models\GuardianConsent;
use App\Modules\Identity\Support\Consents;
use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsentAndGuardianTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function messages(): FakeMessaging
    {
        /** @var FakeMessaging $fake */
        $fake = app(WhatsAppGateway::class);

        return $fake;
    }

    private function lastNumber(string $pattern): string
    {
        preg_match($pattern, json_encode(end($this->messages()->sent), JSON_UNESCAPED_SLASHES) ?: '', $m);

        return $m[1];
    }

    private function minorWithInvitation(): array
    {
        $minor = User::factory()->minor()->create(['name' => 'Lerato Dube']);
        $minor->assignRole('student');

        $this->actingAs($minor)->post(route('identity.guardian.invite'), [
            'guardian_name' => 'Nomsa Dube', 'guardian_mobile' => '083 555 1234', 'relationship' => 'mother',
        ])->assertSessionHasNoErrors();

        $token = $this->lastNumber('/([A-Za-z0-9]{48})/');
        auth()->logout();

        return [$minor, $token];
    }

    private function verifyGuardian(string $token): void
    {
        $this->post(route('identity.guardian.code', $token))->assertSessionHasNoErrors();
        $code = $this->lastNumber('/(?<!\d)(\d{6})(?!\d)/');
        $this->post(route('identity.guardian.verify', $token), ['code' => $code])->assertSessionHasNoErrors();
    }

    public function test_sign_up_records_terms_and_privacy_consent(): void
    {
        $this->post('/register', [
            'name' => 'Thandi M', 'email' => 't@example.com', 'mobile' => '0821234567', 'date_of_birth' => now()->subYears(22)->toDateString(),
            'password' => 'password', 'password_confirmation' => 'password', 'roles' => ['student'], 'accept_terms' => true,
        ]);
        $user = User::where('email', 't@example.com')->firstOrFail();

        $this->assertTrue(Consents::hasAccepted($user, 'terms'));
        $this->assertTrue(Consents::hasAccepted($user, 'privacy'));
    }

    public function test_optional_consents_can_be_granted_and_withdrawn_with_history(): void
    {
        $user = User::factory()->create();
        $user->assignRole('founder');

        $this->actingAs($user)->patch(route('identity.settings.consent.update'), ['purpose' => 'marketing', 'granted' => true]);
        $this->assertTrue(Consents::hasAccepted($user, 'marketing'));

        $this->actingAs($user)->patch(route('identity.settings.consent.update'), ['purpose' => 'marketing', 'granted' => false]);
        $this->assertFalse(Consents::hasAccepted($user, 'marketing'));
        $this->assertDatabaseHas('consents', ['purpose' => 'marketing', 'version' => Consents::VERSION]);
        $this->assertDatabaseHas('audit_events', ['action' => 'consent.withdrawn']);

        $this->actingAs($user)->patch(route('identity.settings.consent.update'), ['purpose' => 'sell_my_data', 'granted' => true])->assertSessionHasErrors('purpose');
    }

    public function test_per_field_privacy_and_code_of_conduct_per_role(): void
    {
        $user = User::factory()->create();
        $user->assignRole(['mentor', 'founder']);

        $fields = array_fill_keys(Consents::PROFILE_FIELDS, 'members');
        $fields['bio'] = 'private';
        $this->actingAs($user)->patch(route('identity.settings.privacy-fields'), ['fields' => $fields])->assertSessionHasNoErrors();
        $this->assertSame('private', $user->profile()->first()->privacy['bio']);

        $this->actingAs($user)->post(route('identity.settings.conduct'), ['role' => 'mentor']);
        $this->actingAs($user)->post(route('identity.settings.conduct'), ['role' => 'investor'])->assertSessionHasErrors('role');

        $this->actingAs($user)->get(route('identity.settings.consent'))
            ->assertInertia(fn ($page) => $page->component('settings/consent')->has('conduct', 2)
                ->where('conduct', fn ($c) => collect($c)->firstWhere('role', 'mentor')['accepted'] === true));
    }

    public function test_under_18_account_stays_inactive_until_a_guardian_consents(): void
    {
        [$minor, $token] = $this->minorWithInvitation();

        $this->actingAs($minor)->get('/dashboard')->assertRedirect(route('identity.guardian.pending'));
        auth()->logout();

        // PG-01: the link works without an account, but nothing about the child is shown until verified.
        $this->get(route('identity.guardian.show', $token))->assertOk()
            ->assertInertia(fn ($page) => $page->component('guardian/show')->where('verified', false)->where('learner', null)->where('learnerFirstName', 'Lerato'));

        // Consent without verifying the guardian's mobile is refused.
        $this->post(route('identity.guardian.consent', $token), ['agree' => true])->assertForbidden();

        // PG-02: verify, then consent.
        $this->verifyGuardian($token);
        $this->post(route('identity.guardian.consent', $token), ['agree' => true])->assertSessionHasNoErrors();

        $this->assertSame(AccountStatus::Active, $minor->fresh()->status);
        $this->actingAs($minor->fresh())->get('/dashboard')->assertOk();
        auth()->logout();

        // PG-03: guardian view.
        $this->get(route('identity.guardian.show', $token))
            ->assertInertia(fn ($page) => $page->where('status', 'consented')->where('learner.name', 'Lerato Dube'));
    }

    public function test_withdrawing_consent_pauses_the_account(): void
    {
        [$minor, $token] = $this->minorWithInvitation();
        $this->verifyGuardian($token);
        $this->post(route('identity.guardian.consent', $token), ['agree' => true]);

        $this->post(route('identity.guardian.withdraw', $token))->assertSessionHasNoErrors();

        $this->assertSame(AccountStatus::PendingGuardian, $minor->fresh()->status);
        $this->assertSame(GuardianConsent::WITHDRAWN, GuardianConsent::firstOrFail()->status);
        $this->actingAs($minor->fresh())->get('/dashboard')->assertRedirect(route('identity.guardian.pending'));
        $this->actingAs($minor->fresh())->get(route('identity.guardian.pending'))
            ->assertInertia(fn ($page) => $page->where('invitation.status', 'withdrawn'));
    }

    public function test_wrong_guardian_codes_lock_after_five_tries_and_tokens_are_secret(): void
    {
        [, $token] = $this->minorWithInvitation();
        $this->post(route('identity.guardian.code', $token));

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('identity.guardian.verify', $token), ['code' => '000000']);
        }
        $code = $this->lastNumber('/(?<!\d)(\d{6})(?!\d)/');
        $this->post(route('identity.guardian.verify', $token), ['code' => $code])->assertSessionHasErrors('code');

        $this->get(route('identity.guardian.show', 'not-a-real-token'))->assertNotFound();
        $this->assertNotSame($token, GuardianConsent::firstOrFail()->token_hash);
    }

    public function test_guardian_must_use_their_own_number(): void
    {
        $minor = User::factory()->minor()->create(['mobile' => '+27821112222']);
        $minor->assignRole('student');

        $this->actingAs($minor)->post(route('identity.guardian.invite'), [
            'guardian_name' => 'X', 'guardian_mobile' => '082 111 2222', 'relationship' => 'mother',
        ])->assertSessionHasErrors('guardian_mobile');
    }

    public function test_sms_invitations_are_supported(): void
    {
        $minor = User::factory()->minor()->create();
        $minor->assignRole('student');

        $this->actingAs($minor)->post(route('identity.guardian.invite'), [
            'guardian_name' => 'Sipho', 'guardian_mobile' => '0735550000', 'relationship' => 'father', 'channel' => 'sms',
        ]);

        /** @var FakeMessaging $sms */
        $sms = app(SmsGateway::class);
        $this->assertCount(1, $sms->sentTo('+27735550000'));
    }
}
