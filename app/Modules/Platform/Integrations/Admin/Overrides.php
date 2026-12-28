<?php

namespace App\Modules\Platform\Integrations\Admin;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * S21.4 Settings saved under Admin → Integrations take over from the server's .env values when switched on.
 * Applied once per request at boot from a cached copy; saving or testing clears the cache.
 */
final class Overrides
{
    public const CACHE = 'integration_settings.v1';

    public static function apply(): void
    {
        $settings = self::all();
        if ($settings === []) {
            return;
        }

        if (($b = $settings['brevo'] ?? null) && $b->enabled && $b->value('api_key') !== '') {
            Mail::extend('brevo', fn () => new BrevoTransport($b->value('api_key')));
            config(['mail.mailers.brevo' => ['transport' => 'brevo'], 'mail.default' => 'brevo']);
            self::from($b);
        } elseif (($s = $settings['smtp'] ?? null) && $s->enabled && $s->value('host') !== '') {
            config(['mail.default' => 'smtp', 'mail.mailers.smtp' => array_merge((array) config('mail.mailers.smtp'), [
                'host' => $s->value('host'), 'port' => (int) ($s->value('port') ?: 587), 'username' => $s->value('username') ?: null,
                'password' => $s->value('password') ?: null, 'encryption' => $s->value('encryption') ?: null, 'scheme' => $s->value('encryption') === 'ssl' ? 'smtps' : null,
            ])]);
            self::from($s);
        }

        if (($a = $settings['anthropic'] ?? null) && $a->enabled && $a->value('api_key') !== '') {
            config(['integrations.ai.driver' => 'anthropic', 'services.anthropic.key' => $a->value('api_key'),
                'services.anthropic.model' => $a->value('model') ?: config('services.anthropic.model'), 'services.anthropic.monthly_cap' => (int) $a->value('monthly_cap')]);
        }

        if (($w = $settings['whatsapp'] ?? null) && $w->enabled && $w->value('token') !== '') {
            config(['integrations.whatsapp.driver' => 'meta', 'services.whatsapp.token' => $w->value('token'), 'services.whatsapp.phone_number_id' => $w->value('phone_number_id'),
                'services.whatsapp.app_secret' => $w->value('app_secret'), 'services.whatsapp.verify_token' => $w->value('verify_token')]);
        }

        foreach (['google', 'facebook'] as $provider) {
            if (($p = $settings[$provider] ?? null) && $p->enabled && $p->value('client_id') !== '') {
                config(["services.{$provider}.client_id" => $p->value('client_id'), "services.{$provider}.client_secret" => $p->value('client_secret')]);
            }
        }

        if (($j = $settings['jitsi'] ?? null) && $j->enabled && $j->value('base_url') !== '') {
            config(['services.jitsi.base_url' => rtrim($j->value('base_url'), '/')]);
        }

        // S52 HURU: switched on here, criminal record checks go through HURU; switched off, HQ records them by hand.
        if (($h = $settings['huru'] ?? null) && $h->enabled && $h->value('api_key') !== '') {
            config(['integrations.background.driver' => 'huru', 'services.huru.key' => $h->value('api_key'),
                'services.huru.base_url' => rtrim($h->value('base_url') ?: (string) config('services.huru.base_url'), '/'),
                'services.huru.webhook_token' => $h->value('webhook_token'), 'services.huru.automatic' => in_array(strtolower($h->value('automatic')), ['yes', 'y', 'true', '1', 'on'], true),
                'services.huru.refresh_months' => (int) ($h->value('refresh_months') ?: 12), 'services.huru.turnaround' => $h->value('turnaround')]);
        }
    }

    /** @return array<string, IntegrationSetting> */
    public static function all(): array
    {
        try {
            return Cache::rememberForever(self::CACHE, fn (): array => Schema::hasTable('integration_settings')
                ? IntegrationSetting::all()->keyBy('key')->all() : []);
        } catch (Throwable) {
            // No database yet (first install, build steps): the .env values stay in charge.
            return [];
        }
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE);
    }

    private static function from(IntegrationSetting $s): void
    {
        if ($s->value('sender_email') !== '') {
            config(['mail.from.address' => $s->value('sender_email'), 'mail.from.name' => $s->value('sender_name') ?: config('mail.from.name')]);
        }
    }
}
