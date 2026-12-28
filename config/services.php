<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    // S26 Part C Address look-up. Defaults to OpenStreetMap's public Nominatim, used within its policy: one look-up
    // per person when they press Enter or the location button (never as they type), at most one request a second,
    // cached, with our own User-Agent. Point GEOCODER_URL at a hosted or self-hosted Nominatim for heavier use.
    'geocoder' => [
        'url' => env('GEOCODER_URL', 'https://nominatim.openstreetmap.org'),
        'email' => env('GEOCODER_EMAIL', env('MAIL_FROM_ADDRESS')),
        'enabled' => (bool) env('GEOCODER_ENABLED', true),
        // S28 Suggestions while typing (Photon, OpenStreetMap data, allows type-ahead). Empty turns suggestions off.
        'suggest_url' => env('GEOCODER_SUGGEST_URL', 'https://photon.komoot.io/api'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // AI drafts (S4-C2). Used only when INTEGRATION_AI_DRIVER=anthropic.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-5-5'),
        'url' => env('ANTHROPIC_URL', 'https://api.anthropic.com'),
        'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 1500),
        'timeout' => (int) env('ANTHROPIC_TIMEOUT', 60),
    ],

    // Free video rooms when a mentor has not given their own link (S4-B1).
    'jitsi' => [
        'base_url' => env('JITSI_BASE_URL', 'https://meet.jit.si'),
    ],

    // S52 HURU criminal record checks. Off unless a key is saved under Admin → Integrations (or set here).
    'huru' => [
        'key' => env('HURU_API_KEY', ''),
        'base_url' => env('HURU_BASE_URL', 'https://business.huru.co.za/api'),
        'webhook_token' => env('HURU_WEBHOOK_TOKEN', ''),
        'automatic' => (bool) env('HURU_AUTOMATIC', false),
        'refresh_months' => (int) env('HURU_REFRESH_MONTHS', 12),
        'turnaround' => env('HURU_TURNAROUND', ''),
    ],

    // S6-A: Meta WhatsApp Cloud API (decision 3).
    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'version' => env('WHATSAPP_API_VERSION', 'v21.0'),
        // Null means: required with the live driver, not with the test driver.
        'require_approved_templates' => env('WHATSAPP_REQUIRE_APPROVED_TEMPLATES'),
    ],

    // Incoming SMS (STOP and START). The provider calls /webhooks/sms?token=...
    'sms' => [
        'webhook_token' => env('SMS_WEBHOOK_TOKEN'),
    ],

    // S17.1 Expo push service (only needed when the Expo project requires an access token).
    'expo' => [
        'access_token' => env('EXPO_ACCESS_TOKEN'),
    ],

    // S20 Sign in with Google and Facebook. Each button shows only when its keys are set.
    // Redirect URLs to register with each provider: APP_URL/auth/google/callback and APP_URL/auth/facebook/callback.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => rtrim((string) env('APP_URL'), '/').'/auth/google/callback',
    ],

    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => rtrim((string) env('APP_URL'), '/').'/auth/facebook/callback',
    ],

];
