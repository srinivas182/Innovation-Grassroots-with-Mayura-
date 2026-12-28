<?php

namespace App\Modules\Investing\Support;

use App\Models\User;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\WatchlistItem;
use App\Modules\Mentorship\Support\VentureBuilder;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReview;
use App\Modules\Ventures\Support\VenturePassport;
use Illuminate\Database\Eloquent\Builder;

/**
 * The investor pitch feed (S5-C1). Only ventures that passed due diligence and are listed appear.
 */
final class PitchFeed
{
    /** Raise-size filter buckets, in rand. */
    public const RAISE_SIZES = [
        'under_250k' => ['label' => 'Under R250 000', 'min' => 0, 'max' => 249999],
        '250k_1m' => ['label' => 'R250 000 to R1 million', 'min' => 250000, 'max' => 999999],
        '1m_5m' => ['label' => 'R1 million to R5 million', 'min' => 1000000, 'max' => 4999999],
        'over_5m' => ['label' => 'R5 million or more', 'min' => 5000000, 'max' => PHP_INT_MAX],
    ];

    public const FILTERS = ['sector', 'stage', 'province', 'deal_type', 'raise', 'watching'];

    /** @return Builder<Venture> */
    public static function listed(): Builder
    {
        // S54 Only ventures with the Venture Builder certificate reach investors.
        return VentureBuilder::ventures(Venture::query()
            ->where('status', VentureStatus::Live)
            ->whereHas('pitch', fn ($q) => $q->where('status', 'listed')));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Venture>
     */
    public static function query(User $user, array $filters): Builder
    {
        $query = self::listed()->with(['pitch', 'reviews' => fn ($r) => $r->where('status', 'approved')]);

        foreach (['sector', 'stage', 'province'] as $field) {
            if (filled($filters[$field] ?? null)) {
                $query->where($field, (string) $filters[$field]);
            }
        }
        if (filled($filters['deal_type'] ?? null)) {
            $query->whereHas('pitch', fn ($q) => $q->where('deal_type', (string) $filters['deal_type']));
        }
        $raise = self::RAISE_SIZES[(string) ($filters['raise'] ?? '')] ?? null;
        if ($raise !== null) {
            $query->whereHas('pitch', fn ($q) => $q->whereBetween('amount', [$raise['min'], $raise['max']]));
        }
        // S9-C2 ventures the team chose for diaspora investors.
        if (! empty($filters['showcase'])) {
            $query->whereHas('pitch', fn ($q) => $q->whereNotNull('diaspora_showcase_at'));
        }
        if (! empty($filters['watching'])) {
            $query->whereIn('id', WatchlistItem::where('user_id', $user->id)->select('venture_id'));
        }

        return $query->latest('listed_at')->latest('id');
    }

    /**
     * A short card for the feed.
     *
     * @param  list<int>  $watching
     * @return array<string, mixed>
     */
    public static function card(Venture $venture, array $watching, ?InvestorProfile $profile = null): array
    {
        /** @var Pitch|null $pitch */
        $pitch = $venture->pitch;
        /** @var VentureReview|null $review */
        $review = $venture->reviews->first();

        return [
            'slug' => $venture->slug, 'name' => $venture->name, 'tagline' => $venture->tagline,
            'sector' => $venture->sector, 'stage' => $venture->stage->value, 'province' => $venture->province,
            'dealType' => $pitch?->deal_type?->label(), 'amount' => $pitch?->amount, 'showcase' => $pitch?->diaspora_showcase_at !== null,
            'grade' => $review?->risk_grade, 'listedOn' => $venture->listed_at?->format('j M Y'),
            'mentorApproved' => $pitch?->mentor_approved_at !== null,
            // S19.1 one line from the venture passport.
            'passport' => VenturePassport::line($venture),
            'watching' => in_array($venture->id, $watching, true),
            'match' => $profile === null ? null : self::match($venture, $pitch, $profile),
        ];
    }

    /**
     * How many of the investor's stated preferences the venture meets, out of those they set.
     *
     * @return array{met: int, of: int}|null
     */
    public static function match(Venture $venture, ?Pitch $pitch, InvestorProfile $profile): ?array
    {
        $checks = [];
        if (! empty($profile->sectors)) {
            $checks[] = in_array($venture->sector, $profile->sectors, true);
        }
        if (! empty($profile->stages)) {
            $checks[] = in_array($venture->stage->value, $profile->stages, true);
        }
        if (! empty($profile->provinces)) {
            $checks[] = in_array($venture->province, $profile->provinces, true);
        }
        if (! empty($profile->deal_types)) {
            $checks[] = $pitch?->deal_type !== null && in_array($pitch->deal_type->value, $profile->deal_types, true);
        }

        return $checks === [] ? null : ['met' => count(array_filter($checks)), 'of' => count($checks)];
    }
}
