<?php

namespace App\Modules\Ecosystem\Rewards\Escrow;

use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Investing\Partners\TradeSafeClient;

/**
 * S23.3 Which escrow pays ambassadors: the partner assigned to the payouts role in Admin → Investment partners when
 * it is switched on, otherwise the test escrow outside production. In production without a payouts partner, sponsor
 * runs are paid directly as in S22.4 (airtime, data, or EFT by the sponsor).
 */
final class PayoutEscrows
{
    public static function driver(): ?PayoutEscrow
    {
        if (app()->bound(PayoutEscrow::class)) {
            return app(PayoutEscrow::class);
        }
        $partner = self::partner();
        if ($partner !== null) {
            return new TradeSafePayoutEscrow(new TradeSafeClient($partner), $partner);
        }

        return app()->isProduction() ? null : new FakePayoutEscrow;
    }

    public static function partner(): ?InvestmentPartner
    {
        $partner = Partners::active('payouts');

        return $partner !== null && $partner->driver === 'tradesafe' && ! $partner->contractExpired() ? $partner : null;
    }
}
