<?php

namespace App\Modules\Investing\Portfolio;

use App\Modules\Investing\Models\FundingRound;
use Illuminate\Support\Carbon;

/**
 * S15.5 An estimate of what holdings are worth, as Seedrs does: the shares at the price of the
 * venture's latest verified round, if that round closed within the last three years. It is only an
 * estimate: unlisted shares have no market, and a later sale may be at a very different price.
 */
final class Valuation
{
    public const YEARS = 3;

    /** @return array{value: int, price: float, roundOn: string}|null null when there is no verified round in the last three years */
    public static function estimate(int $ventureId, int $shares, ?Carbon $asOf = null): ?array
    {
        $asOf ??= now();
        $round = FundingRound::verified()->where('venture_id', $ventureId)->where('closed_at', '<=', $asOf)
            ->where('closed_at', '>=', $asOf->copy()->subYears(self::YEARS))->latest('closed_at')->first();
        if ($round === null || $shares <= 0) {
            return null;
        }
        $price = (float) $round->price_per_share;

        return ['value' => (int) round($shares * $price), 'price' => $price, 'roundOn' => $round->closed_at->toFormattedDateString()];
    }
}
