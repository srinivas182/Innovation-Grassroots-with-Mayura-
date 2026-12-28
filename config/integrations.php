<?php

use App\Modules\Platform\Integrations\Contracts;
use App\Modules\Platform\Integrations\Drivers;
use App\Modules\Platform\Integrations\Fakes;

/*
| Third-party integrations. Each one has a driver chosen by configuration.
| "fake" drivers let teams build and test before provider accounts are approved.
| Add a real driver by implementing the contract and listing it under "drivers".
*/

return [
    'kyc' => [
        'contract' => Contracts\KycProvider::class,
        'driver' => env('INTEGRATION_KYC_DRIVER', 'fake'),
        'drivers' => ['fake' => Fakes\FakeKycProvider::class],
    ],
    'whatsapp' => [
        'contract' => Contracts\WhatsAppGateway::class,
        'driver' => env('INTEGRATION_WHATSAPP_DRIVER', 'fake'),
        'drivers' => ['fake' => Fakes\FakeMessaging::class, 'meta' => Drivers\MetaWhatsApp::class],
    ],
    'sms' => [
        'contract' => Contracts\SmsGateway::class,
        'driver' => env('INTEGRATION_SMS_DRIVER', 'fake'),
        'drivers' => ['fake' => Fakes\FakeMessaging::class],
    ],
    // S17.1 Push to the iOS and Android app.
    'push' => [
        'contract' => Contracts\PushGateway::class,
        'driver' => env('INTEGRATION_PUSH_DRIVER', 'fake'),
        'drivers' => ['fake' => Fakes\FakePush::class, 'expo' => Drivers\ExpoPush::class],
    ],
    'payments' => [
        'contract' => Contracts\PaymentGateway::class,
        'driver' => env('INTEGRATION_PAYMENTS_DRIVER', 'fake'),
        'drivers' => ['fake' => Fakes\FakePaymentGateway::class],
    ],
    'esignature' => [
        'contract' => Contracts\ESignature::class,
        'driver' => env('INTEGRATION_ESIGNATURE_DRIVER', 'fake'),
        'drivers' => ['fake' => Fakes\FakeESignature::class],
    ],
    'video' => [
        'contract' => Contracts\VideoMeetings::class,
        'driver' => env('INTEGRATION_VIDEO_DRIVER', 'jitsi'),
        'drivers' => ['fake' => Fakes\FakeVideoMeetings::class, 'jitsi' => Drivers\JitsiMeetings::class],
    ],
    'ai' => [
        'contract' => Contracts\AiDriver::class,
        'driver' => env('INTEGRATION_AI_DRIVER', 'fake'),
        'drivers' => ['fake' => Fakes\FakeAiDriver::class, 'anthropic' => Drivers\AnthropicAiDriver::class],
    ],
    // S46 Criminal record checks: "manual" (HQ records the result). S52 "huru" when switched on in Admin → Integrations.
    'background' => [
        'contract' => Contracts\BackgroundCheckProvider::class,
        'driver' => env('INTEGRATION_BACKGROUND_DRIVER', 'manual'),
        'drivers' => ['manual' => Drivers\ManualBackgroundCheck::class, 'huru' => Drivers\HuruBackgroundCheck::class],
    ],
];
