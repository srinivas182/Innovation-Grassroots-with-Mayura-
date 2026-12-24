<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Home\Home;
use App\Modules\Identity\Models\Profile;
use App\Modules\Identity\Support\Assistance;
use App\Modules\Mentorship\Http\Controllers\MentorshipRequestController;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * S25 Part C Mentors for a student or innovator, best match first, ready for one-click apply. One student, one idea:
 * the idea lives in the team made at sign-up (or the first team they lead).
 */
class MentorMatches
{
    public const SHOWN = 12;

    /** The team made at sign-up for the person's idea: their own idea, their industry, their province. */
    public static function soloTeam(User $user, Profile $profile): Team
    {
        $first = Str::before($user->name, ' ');

        return DB::transaction(function () use ($user, $profile, $first): Team {
            $team = Team::create([
                'name' => Str::limit($first."'s idea", 60, ''), 'slug' => Str::slug($first.'-idea').'-'.Str::lower(Str::random(4)),
                'invite_code' => Team::newInviteCode(), 'description' => $profile->idea_summary, 'sector' => ($profile->sectors ?? [])[0] ?? null,
                'province' => $profile->province, 'created_by' => $user->id,
            ]);
            $team->members()->attach($user->id, ['role' => 'lead', 'joined_at' => now()]);

            return $team;
        });
    }

    /** The team whose idea is matched: the first one the person leads. */
    public static function teamFor(User $user): ?Team
    {
        return $user->teams()->wherePivot('role', 'lead')->orderBy('teams.id')->first();
    }

    /** @return list<array<string, mixed>> */
    public static function for(User $user, Team $team): array
    {
        $applied = $team->requests()->get(['mentor_id', 'status'])->keyBy('mentor_id');
        $hasMentor = $team->activeMentorship() !== null;

        return MentorVetting::listed()->with('user:id,name,verified_at')->limit(200)->get()
            ->map(function (MentorProfile $m) use ($team, $applied, $hasMentor, $user): array {
                $match = MatchScore::for($team, $m);
                $offer = MentorOffers::forMentor($m->user_id);
                $request = $applied->get($m->user_id);
                $open = $request !== null && in_array($request->status, MentorshipRequest::OPEN, true);

                return [
                    'id' => $m->id, 'userId' => $m->user_id, 'name' => $m->user->name, 'headline' => $m->headline,
                    'sectors' => $m->sectors ?? [], 'province' => $m->province !== null ? Province::tryFrom($m->province)?->label() : null,
                    'match' => $match, 'accepting' => MentorCapacity::hasRoom($m),
                    'offer' => $offer === null ? null : ['summary' => $offer->summary(), 'asks' => $offer->asksForSomething()],
                    'status' => $request?->status,
                    // One click only when nothing needs reading first: mentors who ask for shares or revenue go to the full form.
                    'canApply' => ! $hasMentor && ! $open && MentorCapacity::hasRoom($m) && MentorshipRequestController::blockers($team, $user, $m) === [],
                    'quick' => $offer === null || ! $offer->asksForSomething(),
                ];
            })
            ->sortByDesc(fn (array $c): int => $c['match']['score'] * 10 + ($c['accepting'] ? 1 : 0))
            ->take(self::SHOWN)->values()->all();
    }

    /**
     * QA 23 Dec: the three best-matching mentors for the home page of a student or founder without a mentor; null when
     * the card should not show.
     *
     * @return array{mentors: list<array<string, mixed>>, pitch: string, open: int, maxOpen: int}|null
     */
    public static function forHome(User $user): ?array
    {
        if (! in_array(Home::roleFor($user), [Role::Student->value, Role::Founder->value], true)) {
            return null;
        }
        $team = self::teamFor($user) ?? self::soloTeam($user, Profile::firstOrCreate(['user_id' => $user->id]));
        if ($team->activeMentorship() !== null) {
            return null;
        }

        return [
            // Issues 24 Dec: the home page suggests only mentors who can take a new team.
            'mentors' => array_slice(array_values(array_filter(self::for($user, $team), fn (array $c): bool => $c['accepting'] || $c['status'] !== null)), 0, 3),
            'pitch' => self::pitch($user, $team),
            'open' => $team->requests()->whereIn('status', MentorshipRequest::COUNTS_TO_LIMIT)->count(),
            'maxOpen' => MentorshipRequest::MAX_OPEN,
        ];
    }

    /**
     * S37 The student's or founder's mentor, for the home page once one has accepted.
     *
     * @return array{name: string, userId: int, since: string, headline: string|null, team: string}|null
     */
    public static function yourMentor(User $user): ?array
    {
        $team = self::teamFor($user);
        $m = $team?->activeMentorship();
        if ($team === null || $m === null) {
            return null;
        }

        return ['name' => $m->mentor->name, 'userId' => $m->mentor_id, 'since' => $m->started_at->format('j M Y'),
            'headline' => MentorProfile::where('user_id', $m->mentor_id)->value('headline'), 'team' => $team->slug];
    }

    /** The application text from the sign-up answers: the idea, then the help wanted. At least 80 characters. */
    public static function pitch(User $user, Team $team): string
    {
        $profile = $user->profile;
        $help = array_map(fn (string $h): string => lcfirst(Assistance::OPTIONS[$h] ?? $h), $profile->assistance ?? []);
        $idea = trim((string) ($profile->idea_summary ?? $team->description ?? ''));
        $text = ($idea !== '' ? 'My idea: '.$idea : 'I am working on a new idea.')
            .($help !== [] ? "\n\nI would like help with ".implode(', ', $help).'.' : '')
            ."\n\nI would value your guidance and will come prepared to every session.";

        return Str::limit($text, 3000, '');
    }
}
