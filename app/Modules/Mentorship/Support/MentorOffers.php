<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Models\MentorOffer;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Venture;

/**
 * S19.2 The fair-terms rules for Mentor Offer cards (set by the securities lawyer in Admin → Mentor
 * terms; working figures until then) and each mentor's platform-calculated track record.
 */
final class MentorOffers
{
    /** Working figures (decision 3) until the lawyer confirms them. */
    public const DEFAULTS = ['equity_cap' => 10, 'min_vesting_months' => 24, 'revenue_share_cap_percent' => 5];

    /** @return array{equity_cap: float, min_vesting_months: int, revenue_share_cap_percent: float} */
    public static function rules(): array
    {
        $s = array_merge(self::DEFAULTS, SiteSettings::get('mentor_terms'));

        return ['equity_cap' => (float) $s['equity_cap'], 'min_vesting_months' => (int) $s['min_vesting_months'], 'revenue_share_cap_percent' => (float) $s['revenue_share_cap_percent']];
    }

    public static function forMentor(int $mentorId): ?MentorOffer
    {
        return MentorOffer::where('mentor_id', $mentorId)->whereNotNull('published_at')->first();
    }

    /**
     * Calculated by the platform, not typed by the mentor: teams supported, how many reached market
     * (a live venture or a completed pilot), how many raised a verified round, and money put in.
     *
     * @return array{teams: int, reachedMarket: int, funded: int, invested: int, investedVerified: int, rate: int|null}
     */
    public static function trackRecord(int $mentorId): array
    {
        $teamIds = Mentorship::where('mentor_id', $mentorId)->pluck('team_id')->unique();
        $ventureIds = Venture::whereIn('team_id', $teamIds)->pluck('id');
        $reached = Venture::whereIn('id', $ventureIds)->where(fn ($q) => $q->where('status', VentureStatus::Live)
            ->orWhereIn('id', Pilot::where('status', 'completed')->select('venture_id')))->distinct()->count('team_id');
        $investments = MentorInvestment::where('mentor_id', $mentorId);

        return [
            'teams' => $teamIds->count(),
            'reachedMarket' => $reached,
            'funded' => FundingRound::verified()->whereIn('venture_id', $ventureIds)->distinct()->count('venture_id'),
            'invested' => (int) (clone $investments)->sum('amount'),
            'investedVerified' => (int) (clone $investments)->whereNotNull('verified_at')->sum('amount'),
            'rate' => $teamIds->count() > 0 ? (int) round($reached / $teamIds->count() * 100) : null,
        ];
    }

    /**
     * The card shown on the profile, in the directory, on the application form and in comparisons.
     *
     * @return array<string, mixed>|null
     */
    public static function card(int $mentorId): ?array
    {
        $offer = self::forMentor($mentorId);
        if ($offer === null) {
            return null;
        }

        return [...$offer->terms(), 'kindLabel' => MentorOffer::KINDS[$offer->kind] ?? $offer->kind, 'track' => self::trackRecord($mentorId)];
    }

    /** Under 18 on the day they apply. */
    public static function isMinor(User $user): bool
    {
        return $user->date_of_birth !== null && $user->date_of_birth->age < 18;
    }
}
