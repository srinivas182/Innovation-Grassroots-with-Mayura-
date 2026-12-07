<?php

namespace App\Modules\Platform\Billing;

use App\Modules\Ecosystem\Support\SiteSettings;

/** Seller, VAT and bank details administrators set in the back office. */
final class BillingSettings
{
    public const DEFAULTS = [
        'legal_name' => 'Grassroots Enterprise', 'registration_number' => '', 'address' => '', 'email' => '', 'phone' => '',
        'vat_registered' => false, 'vat_number' => '', 'vat_rate' => 15, 'prices_include_vat' => true, 'invoice_prefix' => 'GE',
        'bank_name' => '', 'account_name' => '', 'account_number' => '', 'branch_code' => '', 'account_type' => 'Cheque',
    ];

    /** @return array<string, mixed> */
    public static function all(): array
    {
        return array_merge(self::DEFAULTS, array_intersect_key(SiteSettings::get('billing'), self::DEFAULTS));
    }

    public static function vatRate(): float
    {
        $s = self::all();

        return $s['vat_registered'] ? (float) $s['vat_rate'] : 0.0;
    }

    /**
     * Splits a price into subtotal, VAT and total, in cents.
     *
     * @return array{subtotal: int, vat: int, total: int}
     */
    public static function split(int $priceCents): array
    {
        $rate = self::vatRate();
        if ($rate <= 0) {
            return ['subtotal' => $priceCents, 'vat' => 0, 'total' => $priceCents];
        }
        if (self::all()['prices_include_vat']) {
            $vat = (int) round($priceCents * $rate / (100 + $rate));

            return ['subtotal' => $priceCents - $vat, 'vat' => $vat, 'total' => $priceCents];
        }
        $vat = (int) round($priceCents * $rate / 100);

        return ['subtotal' => $priceCents, 'vat' => $vat, 'total' => $priceCents + $vat];
    }
}
