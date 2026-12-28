<?php

namespace App\Modules\Platform\Integrations\Admin;

/**
 * S21.4 The integrations an administrator can configure from Admin → Integrations. Each field is [label, secret, hint].
 * Secret fields are encrypted, never shown again and masked as "••••1234". Payment gateways are listed from the
 * billing payment methods instead, so there is one place for their keys.
 */
final class Catalog
{
    public const GROUPS = [
        'email' => 'Email',
        'ai' => 'AI',
        'messaging' => 'Messaging',
        'signin' => 'Sign-in',
        'video' => 'Video calls',
        'checks' => 'Background checks',
    ];

    /** @var array<string, array{required: list<string>, group: string, label: string, summary: string, initials: string, tone: string, fields: array<string, array{0: string, 1: bool, 2?: string}>, test: string|null, docs: string}> */
    public const ITEMS = [
        'brevo' => [
            'required' => ['api_key', 'sender_email'], 'group' => 'email', 'label' => 'Brevo', 'summary' => 'All platform email: codes, invitations and receipts', 'initials' => 'B', 'tone' => 'green',
            'fields' => [
                'api_key' => ['API key', true, 'Brevo → SMTP & API → API keys. Starts with xkeysib-.'],
                'sender_name' => ['Sender name', false],
                'sender_email' => ['Sender email', false, 'Add and verify this sender in Brevo → Senders.'],
            ],
            'test' => 'email', 'docs' => 'https://help.brevo.com/hc/en-us/articles/209467485',
        ],
        'smtp' => [
            'required' => ['host', 'sender_email'], 'group' => 'email', 'label' => 'SMTP (any provider)', 'summary' => 'Used when Brevo is off: Microsoft 365, Gmail, Mailgun and others', 'initials' => 'S', 'tone' => 'slate',
            'fields' => [
                'host' => ['Host', false, 'For example smtp.office365.com'], 'port' => ['Port', false, 'Usually 587'],
                'username' => ['Username', false], 'password' => ['Password', true], 'encryption' => ['Encryption', false, 'tls or ssl'],
                'sender_name' => ['Sender name', false], 'sender_email' => ['Sender email', false],
            ],
            'test' => 'email', 'docs' => '',
        ],
        'anthropic' => [
            'required' => ['api_key'], 'group' => 'ai', 'label' => 'Anthropic Claude', 'summary' => 'Briefings, summaries and drafts. Always reviewed by a person.', 'initials' => 'AI', 'tone' => 'violet',
            'fields' => [
                'api_key' => ['API key', true, 'console.anthropic.com → API keys. Starts with sk-ant-.'],
                'model' => ['Model', false, 'For example claude-sonnet-5-5'],
                'monthly_cap' => ['Monthly AI drafts limit', false, 'Drafts per month across the platform; empty means no limit.'],
            ],
            'test' => 'ai', 'docs' => 'https://docs.claude.com',
        ],
        'whatsapp' => [
            'required' => ['token', 'phone_number_id'], 'group' => 'messaging', 'label' => 'WhatsApp Cloud API', 'summary' => 'Codes, invitations and reminders on WhatsApp', 'initials' => 'WA', 'tone' => 'green',
            'fields' => [
                'token' => ['Access token', true, 'Meta for Developers → WhatsApp → API setup (a permanent system-user token).'],
                'phone_number_id' => ['Phone number ID', false], 'app_secret' => ['App secret', true],
                'verify_token' => ['Webhook verify token', true, 'Any long random text; enter the same in Meta. Webhook URL: /webhooks/whatsapp'],
            ],
            'test' => 'whatsapp', 'docs' => 'https://developers.facebook.com/docs/whatsapp/cloud-api/get-started',
        ],
        'google' => [
            'required' => ['client_id', 'client_secret'], 'group' => 'signin', 'label' => 'Sign in with Google', 'summary' => 'Google button on sign-in and sign-up', 'initials' => 'G', 'tone' => 'blue',
            'fields' => ['client_id' => ['Client ID', false], 'client_secret' => ['Client secret', true]],
            'test' => 'signin', 'docs' => 'https://console.cloud.google.com/apis/credentials',
        ],
        'facebook' => [
            'required' => ['client_id', 'client_secret'], 'group' => 'signin', 'label' => 'Sign in with Facebook', 'summary' => 'Facebook button on sign-in and sign-up', 'initials' => 'f', 'tone' => 'blue',
            'fields' => ['client_id' => ['App ID', false], 'client_secret' => ['App secret', true]],
            'test' => 'signin', 'docs' => 'https://developers.facebook.com/apps',
        ],
        'jitsi' => [
            'required' => ['base_url'], 'group' => 'video', 'label' => 'Jitsi video calls', 'summary' => 'Mentoring sessions and investor meetings', 'initials' => 'J', 'tone' => 'teal',
            'fields' => ['base_url' => ['Server address', false, 'https://meet.jit.si, or your own Jitsi server']],
            'test' => 'http', 'docs' => 'https://jitsi.github.io/handbook/',
        ],
        // S52 Optional: with HURU on, criminal record checks are ordered from the platform; off, HQ records them by hand as before.
        'huru' => [
            'required' => ['api_key', 'webhook_token'], 'group' => 'checks', 'label' => 'HURU criminal record checks', 'summary' => 'SAPS fingerprint checks ordered from the platform, and once a year after approval', 'initials' => 'HU', 'tone' => 'slate',
            'fields' => [
                'api_key' => ['API key', true, 'HURU business portal → API credentials.'],
                'base_url' => ['API address', false, 'Usually https://business.huru.co.za/api'],
                'webhook_token' => ['Postback secret', true, 'Any long random text. The postback address is /webhooks/huru/<this secret>; Test registers it with HURU.'],
                'automatic' => ['Order checks by themselves', false, 'yes: order as soon as the fingerprints are on file. no: HQ taps Run criminal check.'],
                'refresh_months' => ['Check again every (months)', false, 'Usually 12'],
                'turnaround' => ['Turnaround option', false, 'Optional, as named in your HURU account (faster costs more).'],
            ],
            'test' => 'huru', 'docs' => 'https://huru.co.za/about/criminal-background-checks-frequently-asked-questions/',
        ],
    ];

    /** @return array<string, mixed> */
    public static function item(string $key): array
    {
        abort_unless(isset(self::ITEMS[$key]), 404);

        return self::ITEMS[$key];
    }
}
