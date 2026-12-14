<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorRating;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Mentorship\Support\MentorCapacity;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\PrototypeEvidence;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** S21.2 Mentor home: the week's sessions, requests waiting, how each team is doing, and the mentor's impact. */
final class MentorHome
{
    /** @return array<string, mixed> */
    public static function build(User $user): array
    {
        $profile = MentorProfile::where('user_id', $user->id)->first();
        if ($profile === null) {
            return self::notListed($user);
        }
        $tz = 'Africa/Johannesburg';
        $capacity = (int) $profile->capacity;
        $active = MentorCapacity::active($user);
        $mentorships = Mentorship::with(['team:id,name,slug,stage', 'team.members:id,name,date_of_birth'])->where('mentor_id', $user->id)->where('status', 'active')->get();
        $everIds = Mentorship::where('mentor_id', $user->id)->pluck('id');
        $teamIds = Mentorship::where('mentor_id', $user->id)->pluck('team_id');
        $requests = MentorshipRequest::with('team:id,name,sector,province,stage')->where('mentor_id', $user->id)->whereIn('status', ['open', 'question'])->orderBy('expires_at')->get();
        $meetings = Meeting::whereIn('mentorship_id', $everIds)->get();
        $week = now($tz)->startOfWeek();
        $thisWeek = $meetings->filter(fn (Meeting $m): bool => $m->starts_at !== null && $m->starts_at->between($week, $week->copy()->endOfWeek()) && $m->status !== 'cancelled')->sortBy('starts_at');
        $past = $meetings->filter(fn (Meeting $m): bool => $m->starts_at !== null && $m->starts_at->isPast() && $m->status !== 'cancelled');
        $quarter = now($tz)->firstOfQuarter();
        $hours = round($past->filter(fn (Meeting $m): bool => $m->starts_at->gte($quarter))->sum('minutes') / 60, 1);
        $byMonth = Home::months($past->map(fn (Meeting $m): array => [$m->starts_at, $m->minutes / 60])->all(), false, 8);
        $ratings = MentorRating::whereIn('mentorship_id', $everIds);
        $rating = $ratings->count() > 0 ? round((float) $ratings->avg('score'), 1) : null;
        $ventureIds = Venture::whereIn('team_id', $teamIds)->pluck('id');
        $approvals = Pitch::with('venture:id,name,slug')->whereIn('venture_id', Venture::whereIn('team_id', $mentorships->pluck('team_id'))->select('id'))
            ->whereNotNull('approval_requested_at')->whereNull('mentor_approved_at')->get();

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $week->copy()->addDays($i);
            $days[] = ['day' => $d->format('D'), 'num' => $d->format('j'), 'today' => $d->isToday(),
                'dot' => $thisWeek->contains(fn (Meeting $m): bool => $m->starts_at->copy()->setTimezone('Africa/Johannesburg')->isSameDay($d))];
        }

        return [
            'hero' => [
                'greeting' => Home::greeting($user),
                'subtitle' => 'You have '.$thisWeek->count().' '.($thisWeek->count() === 1 ? 'session' : 'sessions').' this week and '.$requests->count().' '.($requests->count() === 1 ? 'team' : 'teams').' asking for your help.',
                'badges' => array_values(array_filter([$rating !== null ? '★ '.$rating.' from '.$ratings->count().' ratings' : null, 'Vetted mentor'])),
                'actions' => [Home::action('Review requests', '/mentor/inbox', true), Home::action('My public profile', '/mentors/'.$user->id)],
            ],
            'next' => self::next($approvals, $requests, $thisWeek),
            'kpis' => [
                Home::kpi('Teams you mentor', $active.' / '.$capacity, 'rocket', 'green', $capacity > $active ? ($capacity - $active).' place'.($capacity - $active === 1 ? '' : 's').' free' : 'You are full: new requests wait',
                    ['progress' => $capacity > 0 ? min(100, (int) round($active / $capacity * 100)) : 0]),
                Home::kpi('Hours this quarter', $hours.' h', 'clock', 'blue', $past->count().' sessions in total', ['trend' => $byMonth['values']]),
                Home::kpi('Team rating', $rating !== null ? (string) $rating : '–', 'star', 'amber', $rating !== null ? 'From '.$ratings->count().' monthly ratings' : 'Teams rate you once a month',
                    ['chip' => $rating !== null && $rating >= 4.5 ? ['text' => 'Excellent', 'tone' => 'green'] : null]),
                Home::kpi('Pitches to approve', (string) $approvals->count(), 'check', 'violet', $approvals->isEmpty() ? 'Nothing waiting' : 'Investors see your approval'),
            ],
            'rows' => [
                ['widths' => [1.2, 1], 'panels' => [
                    ['type' => 'sessions', 'title' => 'This week', 'link' => ['label' => 'All sessions', 'href' => '/mentor/sessions'], 'days' => $days,
                        'items' => $thisWeek->take(4)->map(fn (Meeting $m): array => self::session($m, $mentorships))->values()->all(), 'empty' => 'No sessions booked this week.'],
                    ['type' => 'requests', 'title' => 'Requests waiting', 'chip' => $requests->isEmpty() ? null : ['text' => $requests->count().' waiting', 'tone' => 'red'],
                        'items' => $requests->take(3)->map(fn (MentorshipRequest $r): array => [
                            'name' => $r->team->name, 'initials' => Home::initials($r->team->name), 'tone' => Home::tone($r->team->name),
                            'text' => trim(ucfirst(str_replace('_', ' ', (string) $r->team->sector)).' · '.ucfirst(str_replace('_', ' ', (string) $r->team->province)).' · '.ucfirst((string) $r->team->stage).' stage', ' ·'),
                            'match' => $r->match_score, 'href' => '/mentor/inbox/'.$r->id,
                            'meta' => $r->expires_at ? 'Reply in '.max(0, (int) now()->diffInDays($r->expires_at, false)).' days' : null,
                        ])->values()->all(),
                        'actions' => [Home::action('Review requests', '/mentor/inbox', true), Home::action('Edit availability', '/mentor/profile')],
                        'empty' => 'No requests waiting. Teams find you through the mentor directory.'],
                ]],
                ['widths' => [1.4, 1], 'panels' => [
                    ['type' => 'health', 'title' => 'Team health', 'subtitle' => 'From goals, updates and sessions', 'rows' => $mentorships->map(fn (Mentorship $m): array => self::health($m, $meetings))->values()->all(),
                        'empty' => 'Teams you accept appear here.'],
                    ['type' => 'stats', 'title' => 'Your impact', 'link' => ['label' => 'Public profile', 'href' => '/mentors/'.$user->id], 'items' => [
                        ['value' => (string) Mentorship::where('mentor_id', $user->id)->with('team.members:id')->get()->flatMap(fn (Mentorship $m) => $m->team->members->pluck('id'))->unique()->count(), 'label' => 'founders guided'],
                        ['value' => (string) PrototypeEvidence::whereIn('venture_id', $ventureIds)->where('level', '>=', 3)->whereNotNull('verified_at')->distinct()->count('venture_id'), 'label' => 'working prototypes'],
                        ['value' => (string) Pilot::whereIn('venture_id', $ventureIds)->whereIn('status', ['running', 'completed'])->count(), 'label' => 'paid pilots'],
                        ['value' => Home::short((int) FundingRound::whereIn('venture_id', $ventureIds)->whereNotNull('verified_at')->sum('total_raised')), 'label' => 'raised by your teams'],
                    ]],
                ]],
            ],
            'attention' => array_slice(array_merge(
                $approvals->map(fn (Pitch $p): array => Home::item('check', 'red', $p->venture->name.' asked you to approve their pitch', 'Investors see your approval on the venture passport',
                    Home::ago($p->approval_requested_at), '/ventures/'.$p->venture->slug.'/approval'))->all(),
                $requests->filter(fn (MentorshipRequest $r): bool => $r->expires_at !== null && $r->expires_at->lt(now()->addDays(2)))
                    ->map(fn (MentorshipRequest $r): array => Home::item('clock', 'amber', $r->team->name.'’s request expires soon', 'Accept, ask a question or decline', null, '/mentor/inbox/'.$r->id))->values()->all(),
                $profile->bio === null || $profile->bio === '' ? [Home::item('id', 'blue', 'Finish your public profile', 'Teams choose mentors whose profile tells their story', null, '/mentor/profile')] : [],
            ), 0, 5),
        ];
    }

    /**
     * @param  Collection<int, Mentorship>  $mentorships
     * @return array<string, mixed>
     */
    private static function session(Meeting $m, $mentorships): array
    {
        $ship = $mentorships->firstWhere('id', $m->mentorship_id);
        $minor = $ship?->team->members->contains(fn (User $u): bool => $u->date_of_birth !== null && $u->date_of_birth->age < 18) ?? false;
        $at = $m->starts_at->copy()->setTimezone('Africa/Johannesburg');

        return [
            'time' => $at->format('H:i'), 'when' => $at->isToday() ? 'Today' : $at->format('D'),
            'title' => ($ship?->team->name ?? 'Team').($m->agenda ? ' · '.mb_strimwidth($m->agenda, 0, 40, '…') : ''),
            'text' => 'Video call · '.$m->minutes.' min'.($minor ? ' · under-18: logged, guardian informed' : ''),
            'chip' => $minor ? ['text' => 'Safeguarding', 'tone' => 'amber'] : ($at->isToday() ? null : ['text' => 'Booked', 'tone' => 'blue']),
            'join' => $at->isToday() && $m->join_url ? $m->join_url : null,
            'href' => $ship ? '/teams/'.$ship->team->slug.'/workspace/meetings/'.$m->id : null,
        ];
    }

    /**
     * @param  Collection<int, Meeting>  $meetings
     * @return array<string, mixed>
     */
    private static function health(Mentorship $m, $meetings): array
    {
        $goals = TeamGoal::where('team_id', $m->team_id)->get();
        $met = $goals->filter(fn (TeamGoal $g): bool => (float) $g->target > 0 && (float) $g->current >= (float) $g->target)->count();
        $pct = $goals->isEmpty() ? 0 : (int) round($goals->avg(fn (TeamGoal $g): float => (float) $g->target > 0 ? min(1, (float) $g->current / (float) $g->target) : 0) * 100);
        /** @var Carbon|null $last */
        $last = $meetings->where('mentorship_id', $m->id)->filter(fn (Meeting $x): bool => $x->starts_at !== null && $x->starts_at->isPast())->max('starts_at');
        $stale = $last === null || $last->lt(now()->subDays(21));

        return [
            'name' => $m->team->name, 'initials' => Home::initials($m->team->name), 'tone' => Home::tone($m->team->name),
            'stage' => ucfirst((string) ($m->team->stage ?? 'idea')), 'progress' => $pct, 'progressText' => $goals->isEmpty() ? 'No goals yet' : $met.' of '.$goals->count().' goals',
            'last' => $last ? $last->diffForHumans() : 'No session yet',
            'chip' => $stale ? ['text' => 'Needs a session', 'tone' => 'amber'] : ($pct >= 50 || $goals->isEmpty() ? ['text' => 'On track', 'tone' => 'green'] : ['text' => 'Needs a nudge', 'tone' => 'amber']),
            'href' => '/teams/'.$m->team->slug.'/workspace',
        ];
    }

    /**
     * @param  Collection<int, Pitch>  $approvals
     * @param  Collection<int, MentorshipRequest>  $requests
     * @param  Collection<int, Meeting>  $week
     * @return array<string, mixed>
     */
    private static function next($approvals, $requests, $week): array
    {
        $today = $week->first(fn (Meeting $m): bool => $m->starts_at->copy()->setTimezone('Africa/Johannesburg')->isToday() && $m->starts_at->isFuture());

        return match (true) {
            $approvals->isNotEmpty() => ['label' => 'Needs you today', 'title' => $approvals->first()->venture->name.' asked you to approve their pitch',
                'text' => 'Investors only see ventures their mentor approves. Approve, or tell them what is missing.',
                'actions' => [Home::action('Review pitch', '/ventures/'.$approvals->first()->venture->slug.'/approval', true)]],
            $today !== null => ['label' => 'Today', 'title' => 'Session at '.$today->starts_at->copy()->setTimezone('Africa/Johannesburg')->format('H:i'),
                'text' => $today->agenda ?: 'Check the team’s latest update before you join.', 'actions' => array_values(array_filter([
                    $today->join_url ? Home::action('Join call', $today->join_url, true) : null, Home::action('All sessions', '/mentor/sessions')]))],
            $requests->isNotEmpty() => ['label' => 'Your next step', 'title' => $requests->count().' '.($requests->count() === 1 ? 'team is' : 'teams are').' waiting for your answer',
                'text' => 'You choose who you guide. Accept, ask one question, or decline with a reason.', 'actions' => [Home::action('Review requests', '/mentor/inbox', true)]],
            default => ['label' => 'Your next step', 'title' => 'Share your mentor profile', 'text' => 'Teams in your sectors find you faster when you share your link.',
                'actions' => [Home::action('Edit profile', '/mentor/profile', true), Home::action('My offer', '/mentor/offer')]],
        };
    }

    /** @return array<string, mixed> */
    private static function notListed(User $user): array
    {
        return [
            'hero' => ['greeting' => Home::greeting($user), 'subtitle' => 'Guide young South African founders and track the difference you make.', 'badges' => [],
                'actions' => [Home::action('Continue application', '/mentor/apply', true)]],
            'next' => ['label' => 'Your next step', 'title' => 'Finish your mentor application', 'text' => 'Identity check, two references, a background check and a short onboarding course.',
                'actions' => [Home::action('Continue', '/mentor/apply', true), Home::action('Vetting status', '/mentor/status')]],
            'kpis' => [
                Home::kpi('Teams', '0', 'rocket', 'green', 'You choose who you guide'),
                Home::kpi('Vetting steps', '5', 'shield', 'blue', 'Done once'),
                Home::kpi('Hours', '0 h', 'clock', 'amber', 'Logged from your sessions'),
                Home::kpi('Your impact', '–', 'star', 'violet', 'Shown on your public profile'),
            ],
            'rows' => [], 'attention' => [],
        ];
    }
}
