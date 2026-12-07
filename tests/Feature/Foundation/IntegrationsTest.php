<?php

namespace Tests\Feature\Foundation;

use App\Models\User;
use App\Modules\Platform\Ai\AiAssistant;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Integrations\Contracts\AiDriver;
use App\Modules\Platform\Integrations\Contracts\ESignature;
use App\Modules\Platform\Integrations\Contracts\KycProvider;
use App\Modules\Platform\Integrations\Contracts\PaymentGateway;
use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Integrations\Contracts\VideoMeetings;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Integrations\Data\CheckoutRequest;
use App\Modules\Platform\Integrations\Data\KycResult;
use App\Modules\Platform\Integrations\Data\PaymentEvent;
use App\Modules\Platform\Integrations\Data\SignatureEnvelope;
use App\Modules\Platform\Integrations\Data\SignatureRequest;
use App\Modules\Platform\Integrations\Fakes\FakeESignature;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Integrations\IntegrationsServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class IntegrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_kyc_fake_approves_and_rejects(): void
    {
        $kyc = app(KycProvider::class);

        $ok = $kyc->start(User::factory()->create(['email' => 'thandi@example.com']));
        $bad = $kyc->start(User::factory()->create(['email' => 'reject@example.com']));

        $this->assertTrue($kyc->result($ok)->approved());
        $this->assertSame(KycResult::REJECTED, $kyc->result($bad)->status);
        $this->assertSame(KycResult::PENDING, $kyc->result('unknown')->status);
    }

    public function test_whatsapp_and_sms_share_one_recording_fake(): void
    {
        app(WhatsAppGateway::class)->sendTemplate('+27820000000', 'session_reminder', ['time' => '14:00']);
        app(SmsGateway::class)->send('+27820000000', 'Your code is 123456');

        /** @var FakeMessaging $fake */
        $fake = app(WhatsAppGateway::class);
        $this->assertCount(2, $fake->sentTo('+27820000000'));
        $this->assertSame('session_reminder', $fake->sent[0]['template']);
        $this->assertSame('sms', $fake->sent[1]['channel']);
    }

    public function test_payment_checkout_and_notification(): void
    {
        $gateway = app(PaymentGateway::class);

        $session = $gateway->createCheckout(new CheckoutRequest('inv_1', 49900, 'Investor membership', 'k@example.com', 'https://app.test/return', 'https://app.test/cancel'));
        $event = $gateway->verifyNotification(['reference' => 'inv_1', 'status' => PaymentEvent::PAID]);

        $this->assertStringContainsString('inv_1', $session->redirectUrl);
        $this->assertSame(PaymentEvent::PAID, $event->status);
        $this->assertSame(49900, $event->amountCents);

        $this->expectException(InvalidArgumentException::class);
        $gateway->verifyNotification(['reference' => 'forged', 'status' => PaymentEvent::PAID]);
    }

    public function test_esignature_and_video_fakes(): void
    {
        /** @var FakeESignature $sign */
        $sign = app(ESignature::class);
        $envelope = $sign->send(new SignatureRequest('NDA', 'ndas/1.pdf', [['name' => 'K. Naidoo', 'email' => 'k@example.com']]));
        $this->assertSame(SignatureEnvelope::SENT, $envelope->status);
        $sign->complete($envelope->reference);
        $this->assertSame(SignatureEnvelope::COMPLETED, $sign->status($envelope->reference)->status);

        $meeting = app(VideoMeetings::class)->create('Session 8', now()->addDay(), 45);
        $this->assertStringStartsWith('https://', $meeting->joinUrl);
    }

    public function test_unknown_driver_fails_clearly(): void
    {
        config()->set('integrations.kyc.driver', 'missing');
        $this->app->forgetInstance(KycProvider::class);
        $this->app->register(IntegrationsServiceProvider::class, force: true);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown driver [missing] for integration [kyc]');
        app(KycProvider::class);
    }

    public function test_ai_output_is_a_logged_draft_until_a_person_approves_it(): void
    {
        $founder = User::factory()->create();
        $mentor = User::factory()->create();
        $ai = app(AiAssistant::class);

        $draft = $ai->draft('pitch_summary', 'Summarise the pitch in plain language.', 'We cut post-harvest losses for small farmers.', $founder);

        $this->assertSame(AiInteraction::DRAFT, $draft->status);
        $this->assertSame(app(AiDriver::class)->model(), $draft->model);
        $this->assertNull($draft->final_output);

        $ai->approve($draft, $mentor, 'Edited summary');

        $this->assertTrue($draft->fresh()?->isApproved());
        $this->assertSame('Edited summary', $draft->fresh()?->final_output);
        $this->assertDatabaseHas('audit_events', ['action' => 'ai_interaction.approved', 'subject_id' => $draft->id]);

        $this->expectException(LogicException::class);
        $ai->discard($draft->refresh(), $mentor);
    }
}
