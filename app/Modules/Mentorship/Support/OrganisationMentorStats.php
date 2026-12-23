<?php

namespace App\Modules\Mentorship\Support;

use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorRating;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\OrganisationMentor;
use App\Modules\Ventures\Models\PrototypeEvidence;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Support\Carbon;

/**
 * S19.3 How each mentor in an organisation's community is doing: load against capacity, recent
 * sessions, how fast they reply, what their teams say, and what their teams achieved. Mentoring
 * tools count sessions; this also counts outcomes.
 */
final class OrganisationMentorStats
{
    public const QUIET_DAYS = 21;

    /** @return list<array<string, mixed>> */
    public static function rows(Organisation $organisation): array
    {
        $members = OrganisationMentor::with('mentor:id,name,email')->where('organisation_id', $organisation->id)
            ->whereIn('status', [OrganisationMentor::ACTIVE, OrganisationMentor::INVITED])->orderBy('status')->get();
        $rows = [];
        foreach ($members as $member) {
            $rows[] = ['membershipId' => $member->id, 'mentorId' => $member->mentor_id, 'name' => $member->mentor->name, 'email' => $member->mentor->email, 'status' => $member->status,
                'joined' => $member->joined_at?->format('j M Y')] + ($member->status === OrganisationMentor::ACTIVE ? self::stats($member->mentor_id) : []);
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    public static function stats(int $mentorId): array
    {
        $profile = MentorProfile::where('user_id', $mentorId)->first();
        $mentorships = Mentorship::where('mentor_id', $mentorId);
        $active = (clone $mentorships)->where('status', 'active')->count();
        $ids = (clone $mentorships)->pluck('id');
        $teamIds = (clone $mentorships)->pluck('team_id')->unique();
        $completed = Meeting::whereIn('mentorship_id', $ids)->where('status', 'completed');
        $lastSession = (clone $completed)->max('starts_at');
        $responses = MentorshipRequest::where('mentor_id', $mentorId)->whereNotNull('responded_at')->get(['submitted_at', 'responded_at']);
        $ventureIds = Venture::whereIn('team_id', $teamIds)->pluck('id');
        $capacity = $profile->capacity ?? 0;
        $quiet = $active > 0 && ($lastSession === null || Carbon::parse($lastSession)->lt(now()->subDays(self::QUIET_DAYS)));

        return [
            'activeTeams' => $active, 'capacity' => $capacity,
            'sessions30' => (clone $completed)->where('starts_at', '>=', now()->subDays(30))->count(),
            'hours' => round((int) (clone $completed)->sum('minutes') / 60, 1),
            'lastSession' => $lastSession !== null ? Carbon::parse($lastSession)->format('j M Y') : null,
            'replyHours' => $responses->isEmpty() ? null : (int) round($responses->avg(fn ($r): float => $r->submitted_at->diffInMinutes($r->responded_at) / 60)),
            'rating' => ($avg = MentorRating::whereIn('mentorship_id', $ids)->avg('score')) !== null ? round((float) $avg, 1) : null,
            'ratings' => MentorRating::whereIn('mentorship_id', $ids)->count(),
            'prototypes' => PrototypeEvidence::whereIn('venture_id', $ventureIds)->where('level', '>=', 3)->distinct()->count('venture_id'),
            'pilots' => Pilot::whereIn('venture_id', $ventureIds)->where('status', 'completed')->count(),
            'funded' => FundingRound::verified()->whereIn('venture_id', $ventureIds)->distinct()->count('venture_id'),
            'alerts' => array_values(array_filter([
                $capacity > 0 && $active > $capacity ? "Over capacity: {$active} teams for {$capacity}" : null,
                $quiet ? 'No session in '.self::QUIET_DAYS.' days' : null,
            ])),
        ];
    }

    /**
     * For the ESD report: mentoring by the organisation's active mentors in the period.
     *
     * @return array{mentors: int, teams: int, hours: float, prototypes: int}
     */
    public static function forEsd(Organisation $organisation, Carbon $from, Carbon $to): array
    {
        $mentorIds = OrganisationMentor::where('organisation_id', $organisation->id)->where('status', OrganisationMentor::ACTIVE)->pluck('mentor_id');
        $mentorships = Mentorship::whereIn('mentor_id', $mentorIds);
        $teamIds = (clone $mentorships)->pluck('team_id')->unique();
        $minutes = (int) Meeting::whereIn('mentorship_id', (clone $mentorships)->pluck('id'))->where('status', 'completed')->whereBetween('starts_at', [$from, $to])->sum('minutes');

        return [
            'mentors' => $mentorIds->count(), 'teams' => $teamIds->count(), 'hours' => round($minutes / 60, 1),
            'prototypes' => PrototypeEvidence::whereIn('venture_id', Venture::whereIn('team_id', $teamIds)->select('id'))->where('level', '>=', 3)
                ->whereBetween('created_at', [$from, $to])->distinct()->count('venture_id'),
        ];
    }
}
