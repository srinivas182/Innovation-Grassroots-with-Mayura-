<?php

namespace App\Modules\Ventures\Support;

use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Ventures\Models\PrototypeEvidence;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Support\Carbon;

/**
 * S19.1 How the venture was built, on one page for investors: a dated timeline, who backed it and the
 * prototype evidence (each step marked verified by staff or self-reported). Investor platforms show
 * the pitch; this shows the work behind it.
 */
final class VenturePassport
{
    /**
     * Extra lines and backers other parts of the platform add (S19.2 mentor investment).
     *
     * @var array<string, callable(Venture): array{timeline?: list<array{date: string, at: int, title: string, detail: string|null, verified: bool}>, backers?: list<array{kind: string, name: string, detail: string|null}>}>
     */
    private static array $contributors = [];

    /** @param  callable(Venture): array{timeline?: list<array{date: string, at: int, title: string, detail: string|null, verified: bool}>, backers?: list<array{kind: string, name: string, detail: string|null}>}  $contributor */
    public static function extend(string $key, callable $contributor): void
    {
        self::$contributors[$key] = $contributor;
    }

    /** @return array{timeline: list<array{date: string, title: string, detail: string|null, verified: bool}>, backers: list<array{kind: string, name: string, detail: string|null}>, prototype: list<array<string, mixed>>, summary: string} */
    public static function for(Venture $venture): array
    {
        $venture->loadMissing('team.organisation', 'team.members');
        $team = $venture->team;
        $events = [];
        $backers = [];
        $add = function (?\DateTimeInterface $at, string $title, ?string $detail = null, bool $verified = true) use (&$events): void {
            if ($at !== null) {
                $events[] = ['date' => Carbon::instance($at)->toFormattedDateString(), 'at' => $at->getTimestamp(), 'title' => $title, 'detail' => $detail, 'verified' => $verified];
            }
        };

        if ($team !== null) {
            $add($team->getAttribute('created_at'), 'Team formed', $team->members->count().' '.str('member')->plural($team->members->count()));
            $memberIds = $team->members->pluck('id');
            $certificates = Certificate::whereIn('user_id', $memberIds)->orderBy('issued_at')->get();
            if ($certificates->isNotEmpty()) {
                $add($certificates->last()->issued_at, 'Courses completed', $certificates->count().' '.str('certificate')->plural($certificates->count()).' across the team');
            }
            if ($team->organisation !== null) {
                $backers[] = ['kind' => 'Support organisation', 'name' => $team->organisation->name, 'detail' => null];
            }

            $mentorships = Mentorship::with('mentor:id,name')->where('team_id', $team->id)->orderBy('started_at')->get();
            foreach ($mentorships as $m) {
                $meetings = Meeting::where('mentorship_id', $m->id)->where('status', 'completed');
                $sessions = (clone $meetings)->count();
                $hours = round((int) (clone $meetings)->sum('minutes') / 60, 1);
                $effort = $sessions.' '.str('session')->plural($sessions).", {$hours} hours";
                $add($m->started_at, 'Mentoring started with '.$m->mentor->name, $effort.' so far');
                $backers[] = ['kind' => 'Mentor', 'name' => $m->mentor->name, 'detail' => $effort.($m->status === 'active' ? '' : ' (ended)')];
            }
        }

        $prototype = PrototypeEvidence::where('venture_id', $venture->id)->orderBy('level')->orderBy('id')->get();
        foreach ($prototype as $p) {
            $add($p->created_at, 'Prototype level '.$p->level.': '.$p->label(), $p->users_tested > 0 ? "Tested with {$p->users_tested} people" : null, $p->verified_at !== null);
        }
        foreach (Pilot::with('organisation:id,name')->where('venture_id', $venture->id)->where('status', 'completed')->get() as $pilot) {
            $add($pilot->completed_at, 'Pilot completed with '.($pilot->organisation->name ?? 'a partner'), $pilot->title);
        }
        $add($venture->listed_at, 'Listed for investors');
        foreach (FundingRound::verified()->where('venture_id', $venture->id)->get() as $round) {
            $add($round->verified_at, 'Round closed and verified', 'R'.number_format((int) $round->total_raised, 0, '.', ' ').' raised');
        }

        foreach (self::$contributors as $contributor) {
            $extra = $contributor($venture);
            array_push($events, ...($extra['timeline'] ?? []));
            array_push($backers, ...($extra['backers'] ?? []));
        }

        usort($events, fn (array $a, array $b): int => $a['at'] <=> $b['at']);
        $top = $prototype->sortByDesc('level')->first();

        return [
            'timeline' => array_map(fn (array $e): array => ['date' => $e['date'], 'title' => $e['title'], 'detail' => $e['detail'], 'verified' => $e['verified']], $events),
            'backers' => $backers,
            'prototype' => $prototype->map(fn (PrototypeEvidence $p): array => $p->toCard())->values()->all(),
            'summary' => self::summary($top, $backers),
        ];
    }

    /** One line for the deal card: the furthest prototype level, testing, mentors and backers. */
    public static function line(Venture $venture): string
    {
        // Light: three small queries per card rather than the whole passport.
        $top = PrototypeEvidence::where('venture_id', $venture->id)->orderByDesc('level')->orderByDesc('verified_at')->first();
        $backers = [];
        $mentor = $venture->team_id === null ? null : Mentorship::with('mentor:id,name')->where('team_id', $venture->team_id)->orderBy('started_at')->first();
        if ($mentor !== null) {
            $backers[] = ['kind' => 'Mentor', 'name' => $mentor->mentor->name, 'detail' => null];
        }
        $organisation = $venture->team?->organisation;
        if ($organisation !== null) {
            $backers[] = ['kind' => 'Support organisation', 'name' => $organisation->name, 'detail' => null];
        }

        return self::summary($top, $backers);
    }

    /** @param  list<array{kind: string, name: string, detail: string|null}>  $backers */
    private static function summary(?PrototypeEvidence $top, array $backers): string
    {
        $parts = [];
        if ($top !== null) {
            $parts[] = 'Prototype level '.$top->level.' of 5'.($top->verified_at !== null ? ' (verified)' : '');
            if ($top->users_tested > 0) {
                $parts[] = 'tested with '.$top->users_tested.' people';
            }
        } else {
            $parts[] = 'No prototype evidence yet';
        }
        $mentors = array_values(array_filter($backers, fn (array $b): bool => $b['kind'] === 'Mentor'));
        if ($mentors !== []) {
            $parts[] = 'mentored by '.$mentors[0]['name'];
        }
        $orgs = array_values(array_filter($backers, fn (array $b): bool => $b['kind'] === 'Support organisation'));
        if ($orgs !== []) {
            $parts[] = 'backed by '.$orgs[0]['name'];
        }

        return implode(' · ', $parts);
    }
}
