<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Actions\SendOneTimeCode;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileVerificationTest extends TestCase
{
    use RefreshDatabase;

    /** Sends a code and returns it by reading the fake gateway. */
    private function sendCode(User $user, string $purpose = OneTimeCode::VERIFY_MOBILE, ?string $channel = null): string
    {
        app(SendOneTimeCode::class)->handle($user, $purpose, $channel);

        /** @var FakeMessaging $fake */
        $fake = $channel === 'sms' ? app(SmsGateway::class) : app(WhatsAppGateway::class);
        $last = end($fake->sent);
        preg_match('/(?<!\d)\d{6}(?!\d)/', json_encode($last) ?: '', $m);

        return $m[0];
    }

    public function test_numbers_are_normalised_and_masked(): void
    {
        $this->assertSame('+27821234567', MobileNumber::normalise('082 123 4567'));
        $this->assertSame('+27731234567', MobileNumber::normalise('+27 73 123 4567'));
        $this->assertNull(MobileNumber::normalise('0123456789'));
        $this->assertNull(MobileNumber::normalise('12345'));
        $this->assertSame('+27 82 *** 4567', MobileNumber::mask('+27821234567'));
    }

    public function test_unverified_people_only_see_the_verify_screen(): void
    {
        $user = User::factory()->mobileUnverified()->create();

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('identity.mobile.show'));
        $this->actingAs($user)->get('/settings/profile')->assertRedirect(route('identity.mobile.show'));
        $this->actingAs($user)->get(route('identity.mobile.show'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('identity/verify-mobile')->where('maskedMobile', MobileNumber::mask($user->mobile)));
    }

    public function test_a_correct_code_verifies_the_number(): void
    {
        $user = User::factory()->mobileUnverified()->create();
        $code = $this->sendCode($user);

        $this->actingAs($user)->post(route('identity.mobile.verify'), ['code' => $code])->assertRedirect(route('dashboard'));

        $this->assertNotNull($user->fresh()->mobile_verified_at);
        $this->assertDatabaseHas('audit_events', ['action' => 'user.mobile_verified']);
    }

    public function test_codes_are_stored_hashed(): void
    {
        $user = User::factory()->mobileUnverified()->create();
        $code = $this->sendCode($user);

        $this->assertNotSame($code, OneTimeCode::firstOrFail()->code_hash);
    }

    public function test_a_wrong_code_counts_attempts_and_locks_after_five(): void
    {
        $user = User::factory()->mobileUnverified()->create();
        $code = $this->sendCode($user);
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->post(route('identity.mobile.verify'), ['code' => $wrong])->assertSessionHasErrors('code');
        }

        $this->actingAs($user)->post(route('identity.mobile.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->mobile_verified_at);
    }

    public function test_expired_codes_are_refused(): void
    {
        $user = User::factory()->mobileUnverified()->create();
        $code = $this->sendCode($user);
        $this->travel(11)->minutes();

        $this->actingAs($user)->post(route('identity.mobile.verify'), ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_resend_waits_a_minute_and_can_switch_to_sms(): void
    {
        $user = User::factory()->mobileUnverified()->create();
        $this->sendCode($user);

        $this->actingAs($user)->post(route('identity.mobile.send'), ['channel' => 'sms'])->assertSessionHasErrors('code');

        $this->travel(61)->seconds();
        $this->actingAs($user)->post(route('identity.mobile.send'), ['channel' => 'sms'])->assertSessionHasNoErrors();

        /** @var FakeMessaging $sms */
        $sms = app(SmsGateway::class);
        $this->assertCount(1, array_filter($sms->sent, fn ($m) => ($m['channel'] ?? 'sms') === 'sms'));
        $this->assertSame(1, OneTimeCode::whereNull('consumed_at')->count(), 'Older codes are cancelled when a new one is sent.');
    }
}
