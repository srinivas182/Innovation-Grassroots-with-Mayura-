<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Mentorship\Models\MentorFund;
use App\Modules\Mentorship\Models\MentorFundMentor;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Models\Mentorship;
use Illuminate\Support\Collection;

/**
 * S44–S45 Funds that back mentors, and whose name a stake goes under.
 *
 * Stake rules (agreed with the client, 23 Dec 2026):
 * - A support organisation or department funds mentors: the stake under the agreed terms (for example 3% or 8%) is in
 *   the organisation's or department's name, not the mentor's.
 * - A mentor working with their own money: the stake is in the mentor's name.
 * - An individual funds a group of mentors: the stake is in that individual's name, not the mentors' working under them.
 *
 * Funders see who spent how much, on which team and for what. They never see bank or contact details or demographics.
 * The platform never holds money: these are records of money that moves outside it.
 */
final class Funds
{
    public const LEGAL_NOTE = 'Records only. Money moves directly between funders, mentors and teams, never through Grassroots Enterprise. '
        .'Funding arrangements that involve shares may need FSCA/FAIS advice before real money moves.';

    /** The fund a mentor works for right now, if any. */
    public static function activeFor(int $mentorId): ?MentorFund
    {
        return MentorFundMentor::with('fund.organisation', 'fund.owner')->where('mentor_id', $mentorId)->where('status', 'active')
            ->whereHas('fund', fn ($q) => $q->where('status', 'active'))->latest('joined_at')->first()?->fund;
    }

    /**
     * Whose name a stake earned in this mentorship goes under.
     *
     * @return array{name: string, kind: 'organisation'|'individual'|'mentor', fund: string|null}
     */
    public static function stakeHolder(Mentorship $m): array
    {
        $fund = self::activeFor($m->mentor_id);
        if ($fund === null) {
            return ['name' => $m->mentor->name, 'kind' => 'mentor', 'fund' => null];
        }

        return ['name' => $fund->funderName(), 'kind' => $fund->funder_kind === 'organisation' ? 'organisation' : 'individual', 'fund' => $fund->name];
    }

    public static function stakeSentence(Mentorship $m): string
    {
        $h = self::stakeHolder($m);

        return match ($h['kind']) {
            'mentor' => 'Any stake under these terms is held by the mentor, '.$h['name'].', who mentors with their own money.',
            'organisation' => 'Any stake under these terms is held by '.$h['name'].', which funds this mentor through “'.$h['fund'].'”, not by the mentor.',
            default => 'Any stake under these terms is held by '.$h['name'].', who funds this mentor through “'.$h['fund'].'”, not by the mentor.',
        };
    }

    /**
     * Funds this person may open: their own, their organisations' (as admin), and, for staff, all.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, MentorFund>
     */
    public static function visibleTo(User $user): \Illuminate\Database\Eloquent\Collection
    {
        if ($user->can('staff')) {
            return MentorFund::with('organisation', 'owner')->latest('id')->get();
        }
        $orgIds = Organisation::whereHas('members', fn ($q) => $q->where('users.id', $user->id)->where('organisation_user.role', 'admin'))->pluck('id');

        return MentorFund::with('organisation', 'owner')->where(fn ($q) => $q->where('owner_id', $user->id)->orWhereIn('organisation_id', $orgIds))->latest('id')->get();
    }

    public static function canManage(User $user, MentorFund $fund): bool
    {
        return $fund->owner_id === $user->id || ($fund->organisation !== null && $fund->organisation->isAdmin($user));
    }

    public static function canView(User $user, MentorFund $fund): bool
    {
        return self::canManage($user, $fund) || $user->can('staff');
    }

    /**
     * What the funder sees: totals, and spend by team, mentor and purpose. No bank, contact or personal details.
     *
     * @return array<string, mixed>
     */
    public static function report(MentorFund $fund): array
    {
        $spends = MentorInvestment::with('team:id,name,slug', 'mentor:id,name')->where('mentor_fund_id', $fund->id)->orderByDesc('spent_on')->get();
        $total = (int) $spends->sum('amount');
        $group = fn (string $by, callable $label) => $spends->groupBy($by)->map(fn (Collection $g): array => ['label' => $label($g->first()), 'amount' => (int) $g->sum('amount'),
            'count' => $g->count()])->sortByDesc('amount')->values();

        return [
            'pledged' => $fund->pledged, 'spent' => $total, 'left' => max(0, $fund->pledged - $total),
            'checked' => (int) $spends->whereNotNull('verified_at')->sum('amount'),
            'byTeam' => $group('team_id', fn (MentorInvestment $i): string => $i->team->name ?? 'A team'),
            'byMentor' => $group('mentor_id', fn (MentorInvestment $i): string => $i->mentor->name ?? 'A mentor'),
            'byPurpose' => $group('category', fn (MentorInvestment $i): string => MentorInvestment::CATEGORIES[$i->category] ?? $i->category),
            'spends' => $spends->take(100)->map(fn (MentorInvestment $i): array => ['id' => $i->id, 'on' => $i->spent_on->format('j M Y'), 'team' => $i->team->name ?? '',
                'mentor' => $i->mentor->name ?? '', 'purpose' => MentorInvestment::CATEGORIES[$i->category] ?? $i->category, 'description' => $i->description,
                'amount' => $i->amount, 'checked' => $i->verified_at !== null])->values(),
        ];
    }
}
