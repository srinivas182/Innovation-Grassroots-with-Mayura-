<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Consent;
use App\Modules\Platform\Actions\RecordAuditEvent;

/** POPIA consents and code-of-conduct acceptances, each with a version. */
final class Consents
{
    public const VERSION = '2026-12';

    /** Optional consents a person can grant or withdraw at any time. */
    public const OPTIONAL = [
        'marketing' => 'Send me news, events and opportunities by WhatsApp, SMS or email.',
        'investor_sharing' => 'Let verified investors see my profile when my venture is pitching.',
        'research' => 'Use my anonymised data in Grassroots Enterprise impact and funding reports.',
    ];

    /** Fields on the profile whose visibility a person controls. */
    public const PROFILE_FIELDS = ['headline', 'bio', 'province', 'languages', 'skills', 'interests'];

    public const VISIBILITY = ['public', 'members', 'private'];

    public static function conductPurpose(string $role): string
    {
        return 'conduct:'.$role;
    }

    public static function hasAccepted(User $user, string $purpose): bool
    {
        return Consent::where('user_id', $user->id)->where('purpose', $purpose)
            ->whereNotNull('granted_at')->whereNull('withdrawn_at')->exists();
    }

    public static function acceptedConduct(User $user, Role $role): bool
    {
        return self::hasAccepted($user, self::conductPurpose($role->value));
    }

    public static function set(User $user, string $purpose, bool $granted): Consent
    {
        $consent = Consent::firstOrNew(['user_id' => $user->id, 'purpose' => $purpose]);
        $was = $consent->exists && $consent->isActive();

        if ($granted) {
            $consent->fill(['version' => self::VERSION, 'granted_at' => $was ? $consent->granted_at : now(), 'withdrawn_at' => null]);
        } else {
            $consent->fill(['version' => $consent->exists ? $consent->version : self::VERSION, 'withdrawn_at' => $was ? now() : $consent->withdrawn_at]);
        }
        $consent->save();

        if ($was !== $granted) {
            app(RecordAuditEvent::class)->handle($granted ? 'consent.granted' : 'consent.withdrawn', $consent, [], ['purpose' => $purpose, 'version' => self::VERSION]);
        }

        return $consent;
    }
}
