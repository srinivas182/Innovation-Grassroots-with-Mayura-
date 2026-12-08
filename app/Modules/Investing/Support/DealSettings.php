<?php

namespace App\Modules\Investing\Support;

use App\Modules\Ecosystem\Support\SiteSettings;

/**
 * Decision 1: commitments stay off until a South African securities lawyer confirms they are
 * within the Companies Act rules for offers that are not made to the public.
 */
final class DealSettings
{
    /** The platform's success fee on an amount released to a venture, in whole rand, VAT included where it applies. */
    public static function successFee(int $amount): int
    {
        return (int) round($amount * self::all()['success_fee_percent'] / 100);
    }

    public static function commitmentsEnabled(): bool
    {
        return (bool) (SiteSettings::get('deals')['commitments_enabled'] ?? false);
    }

    /** @return array{commitments_enabled: bool, legal_signoff_by: string|null, legal_signoff_on: string|null, minimum: int, success_fee_percent: float, syndicate_max_carry: float, syndicate_minimum: int} */
    public static function all(): array
    {
        $stored = SiteSettings::get('deals');

        return [
            'commitments_enabled' => (bool) ($stored['commitments_enabled'] ?? false),
            'legal_signoff_by' => isset($stored['legal_signoff_by']) ? (string) $stored['legal_signoff_by'] : null,
            'legal_signoff_on' => isset($stored['legal_signoff_on']) ? (string) $stored['legal_signoff_on'] : null,
            'minimum' => (int) ($stored['minimum'] ?? 1000),
            // S13.1 decision 1: 5% of money released to a venture, paid by the venture.
            'success_fee_percent' => (float) ($stored['success_fee_percent'] ?? 5),
            // S14 decisions 1 and 3.
            'syndicate_max_carry' => (float) ($stored['syndicate_max_carry'] ?? 20),
            'syndicate_minimum' => (int) ($stored['syndicate_minimum'] ?? 5000),
        ];
    }
}
