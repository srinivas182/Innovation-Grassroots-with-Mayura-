<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Identity\Support\Industries;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\MatchScore;
use App\Modules\Mentorship\Support\MentorCapacity;
use App\Modules\Mentorship\Support\MentorOffers;
use App\Modules\Mentorship\Support\MentorVetting;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Directory of vetted mentors who finished onboarding. */
class MentorDirectoryController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $filters = $request->validate([
            'sector' => ['nullable', Rule::in(Industries::slugs())],
            'province' => ['nullable', Rule::enum(Province::class)],
            'language' => ['nullable', Rule::in(ProfileWizardController::LANGUAGES)],
            'team' => ['nullable', 'string'],
        ]);
        /** @var User $user */
        $user = $request->user();
        $myTeams = $user->teams()->get(['teams.id', 'slug', 'name']);
        // QA GE-019 Scores show straight away for someone in a team: their first team is used until they pick another (or "no team").
        $team = $request->has('team')
            ? (filled($filters['team'] ?? null) && $filters['team'] !== 'none' ? $user->teams()->where('slug', $filters['team'])->first() : null)
            : $user->teams()->orderBy('teams.id')->first(); // the full team, so the score can use its sector, province, languages and stage

        $mentors = MentorVetting::listed()->with('user:id,name,verified_at')
            ->when($filters['sector'] ?? null, fn ($q, $s) => $q->whereJsonContains('sectors', $s))
            ->when($filters['province'] ?? null, fn ($q, $p) => $q->where('province', $p))
            ->when($filters['language'] ?? null, fn ($q, $l) => $q->whereJsonContains('languages', $l))
            ->orderBy('id')->limit(100)->get();

        $cards = $mentors->map(fn (MentorProfile $m): array => [
            'id' => $m->id, 'userId' => $m->user_id, 'name' => $m->user->name, 'headline' => $m->headline, 'bio' => $m->bio,
            'sectors' => $m->sectors ?? [], 'languages' => $m->languages ?? [], 'expertise' => $m->expertise ?? [],
            'province' => $m->province !== null ? Province::tryFrom($m->province)?->label() : null,
            'capacity' => $m->capacity, 'days' => array_keys($m->availability ?? []),
            'accepting' => MentorCapacity::hasRoom($m),
            'match' => $team !== null ? MatchScore::for($team, $m) : null,
            // S19.2 the published offer, in one line.
            'offer' => ($offer = MentorOffers::forMentor($m->user_id)) === null ? null : ['kind' => $offer->kind, 'summary' => $offer->summary()],
        ]);
        if ($team !== null) {
            $cards = $cards->sortByDesc(fn (array $c): int => $c['match']['score'] ?? 0);
        }

        return Inertia::render('mentorship/directory', [
            'mentors' => $cards->values(),
            // S57 A team that already has a mentor cannot apply again: its mentor's card says so, and Apply is hidden.
            'team' => $team === null ? null : ['slug' => $team->slug, 'name' => $team->name, 'mentorUserId' => $team->activeMentorship()?->mentor_id,
                'appliedTo' => $team->requests()->whereIn('status', MentorshipRequest::OPEN)->pluck('mentor_id')->all()],
            'myTeams' => $myTeams->map(fn (Team $t): array => ['slug' => $t->slug, 'name' => $t->name]),
            'filters' => ['sector' => $filters['sector'] ?? '', 'province' => $filters['province'] ?? '', 'language' => $filters['language'] ?? '', 'team' => $team !== null ? $team->slug : ($request->has('team') ? 'none' : '')],
            'sectors' => Industries::slugs(), 'languages' => ProfileWizardController::LANGUAGES, 'provinces' => Province::options(),
        ]);
    }
}
