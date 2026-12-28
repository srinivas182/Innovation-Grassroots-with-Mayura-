<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Achievements\Achievement;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * S54 Minutes 28 Dec: the Venture Builder certificate is the key to the market. Without it a learner or community
 * innovator cannot list a pitch, appear to investors, or show an idea to idea buyers. The certificate is issued
 * when the team and the mentor both sign "Moved to Venture Builder" on the Record tab; HQ can revoke it.
 */
final class VentureBuilder
{
    public const LOCKED = 'Investors and idea buyers open once your team has the Venture Builder certificate. Your mentor signs it with you on the Record tab when the prototype is ready for the market.';

    /** Switched on in production; HQ can turn it off with VENTURE_BUILDER_GATE=false. */
    public static function enforced(): bool
    {
        return (bool) config('ventures.venture_builder_gate', true);
    }

    /** Users holding a valid (not revoked) Venture Builder certificate. */
    public static function holders(): QueryBuilder
    {
        return Achievement::query()->toBase()->select('user_id')->where('type', 'venture_builder')->whereNull('revoked_at');
    }

    /** Teams whose mentorship produced a valid Venture Builder certificate. */
    public static function teams(): QueryBuilder
    {
        return Mentorship::query()->toBase()->select('team_id')->whereIn('id', Achievement::query()->toBase()->select('subject_id')
            ->where('type', 'venture_builder')->whereNull('revoked_at')->where('subject_type', (new Mentorship)->getMorphClass()));
    }

    /**
     * Only ventures of a certified team, made by a certificate holder, or let in by HQ, reach investors.
     *
     * @param  Builder<Venture>  $query
     * @return Builder<Venture>
     */
    public static function ventures(Builder $query): Builder
    {
        if (! self::enforced()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->whereIn('ventures.team_id', self::teams())->orWhereIn('ventures.created_by', self::holders())
            // A business that applied directly (not as a mentorship team) gets in through HQ's due diligence instead.
            ->orWhereNotNull('ventures.market_access_at'));
    }

    /**
     * Idea buyers only see ideas of certificate holders.
     *
     * @param  Builder<Idea>  $query
     * @return Builder<Idea>
     */
    public static function ideas(Builder $query): Builder
    {
        return self::enforced() ? $query->whereIn('ideas.owner_id', self::holders()) : $query;
    }

    /** Learners' and innovators' ventures come through a team; they always need the certificate. */
    public static function needsCertificate(Venture $venture): bool
    {
        return self::enforced() && $venture->team_id !== null && ! self::ventureCertified($venture);
    }

    public static function ventureCertified(Venture $venture): bool
    {
        return self::ventures(Venture::query()->whereKey($venture->id))->exists();
    }

    public static function ideaCertified(Idea $idea): bool
    {
        return self::ideas(Idea::query()->whereKey($idea->id))->exists();
    }

    public static function userCertified(User $user): bool
    {
        return ! self::enforced() || self::holders()->where('user_id', $user->id)->exists();
    }

    /** The team's certificate, for the badge and the check link. */
    public static function certificate(Team $team): ?Achievement
    {
        $ids = Mentorship::where('team_id', $team->id)->pluck('id');

        return Achievement::where('type', 'venture_builder')->whereNull('revoked_at')->where('subject_type', (new Mentorship)->getMorphClass())
            ->whereIn('subject_id', $ids)->oldest('issued_at')->first();
    }
}
