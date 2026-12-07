<?php

namespace App\Modules\Investing\Support;

use App\Modules\Ecosystem\Support\SiteSettings;

/**
 * Decision 1: commitments stay off until a South African securities lawyer confirms they are
 * within the Companies Act rules for offers that are not made to the public.
 */
final class DealSettings
{
    public static function commitmentsEnabled(): bool
    {
        return (bool) (SiteSettings::get('deals')['commitments_enabled'] ?? false);
    }

    /** @return array{commitments_enabled: bool, legal_signoff_by: string|null, legal_signoff_on: string|null, minimum: int} */
    public static function all(): array
    {
        $stored = SiteSettings::get('deals');

        return [
            'commitments_enabled' => (bool) ($stored['commitments_enabled'] ?? false),
            'legal_signoff_by' => isset($stored['legal_signoff_by']) ? (string) $stored['legal_signoff_by'] : null,
            'legal_signoff_on' => isset($stored['legal_signoff_on']) ? (string) $stored['legal_signoff_on'] : null,
            'minimum' => (int) ($stored['minimum'] ?? 1000),
        ];
    }
}
