<?php

namespace App\Modules\Ecosystem\Sponsors;

use App\Models\User;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Rewards\ChapterReward;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** S23.2 Who is a sponsor, and which sponsor organisations a person can open in the sponsor portal. */
final class Sponsors
{
    /** Organisations that fund at least one chapter, or have set up a sponsor profile. */
    public static function isSponsor(Organisation $organisation): bool
    {
        return ChapterReward::where('sponsor_organisation_id', $organisation->id)->exists()
            || SponsorProfile::where('organisation_id', $organisation->id)->exists()
            || Challenge::where('sponsor_organisation_id', $organisation->id)->exists();
    }

    /** @return Collection<int, Organisation> the sponsor organisations this person belongs to */
    public static function for(User $user): Collection
    {
        $ids = ChapterReward::whereNotNull('sponsor_organisation_id')->pluck('sponsor_organisation_id')
            ->merge(SponsorProfile::pluck('organisation_id'))->merge(Challenge::whereNotNull('sponsor_organisation_id')->pluck('sponsor_organisation_id'))->unique();
        if ($ids->isEmpty()) {
            return collect();
        }

        return Organisation::whereIn('id', $ids)
            ->whereIn('id', DB::table('organisation_user')->where('user_id', $user->id)->select('organisation_id'))
            ->orderBy('name')->get();
    }

    /** @return Collection<int, Organisation> S61 organisations that can be named as a challenge's sponsor */
    public static function all(): Collection
    {
        $ids = ChapterReward::whereNotNull('sponsor_organisation_id')->pluck('sponsor_organisation_id')->merge(SponsorProfile::pluck('organisation_id'))->unique();

        return Organisation::whereIn('id', $ids)->orderBy('name')->get(['id', 'name']);
    }

    public static function isMember(User $user): bool
    {
        return self::for($user)->isNotEmpty();
    }

    public static function profile(Organisation $sponsor): SponsorProfile
    {
        return SponsorProfile::firstOrNew(['organisation_id' => $sponsor->id], ['auto_approve' => false]);
    }
}
