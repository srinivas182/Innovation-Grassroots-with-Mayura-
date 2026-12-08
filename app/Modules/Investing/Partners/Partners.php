<?php

namespace App\Modules\Investing\Partners;

use App\Modules\Ecosystem\Support\SiteSettings;

/**
 * S12.1 Which partner is active for each role. Only an enabled partner offering the role can be
 * active; switching a partner off makes its roles inactive, which switches escrow and FICA off.
 */
class Partners
{
    public const SETTING = 'partner_roles';

    public static function active(string $role): ?InvestmentPartner
    {
        $id = SiteSettings::get(self::SETTING)[$role] ?? null;
        if ($id === null) {
            return null;
        }
        $partner = InvestmentPartner::find($id);

        return $partner !== null && $partner->enabled && $partner->offers($role) && $partner->isConfigured() ? $partner : null;
    }

    /** @return array<string, int|null> role => partner id */
    public static function assignments(): array
    {
        $stored = SiteSettings::get(self::SETTING);

        return array_map(fn (string $role) => isset($stored[$role]) ? (int) $stored[$role] : null, array_combine(array_keys(InvestmentPartner::ROLES), array_keys(InvestmentPartner::ROLES)));
    }

    public static function assign(string $role, ?InvestmentPartner $partner): void
    {
        $stored = SiteSettings::get(self::SETTING);
        $stored[$role] = $partner?->id;
        SiteSettings::set(self::SETTING, $stored);
    }

    /** Escrow is live when an escrow partner is active: money then moves through it. */
    public static function escrowActive(): bool
    {
        return self::active('escrow') !== null;
    }
}
