<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\ChallengeScore;
use App\Modules\Ecosystem\Models\ChallengeSubmission;
use App\Modules\Ecosystem\Support\Seo;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The public challenge pages, entering a challenge, judging and NDA acceptance. */
class ChallengeController extends Controller
{
    public function index(): Response
    {
        $published = Challenge::with('organisation:id,name,slug')->whereNotNull('published_at')
            ->whereHas('organisation', fn ($q) => $q->whereNotNull('verified_at'))->orderBy('closes_at')->get();
        $card = fn (Challenge $c): array => [
            'slug' => $c->slug, 'title' => $c->title, 'summary' => $c->summary, 'organisation' => $c->organisation->name, 'sponsor' => $c->sponsor?->name, 'prize' => $c->prize_description,
            'prizeValue' => $c->prize_value, 'phase' => $c->phase(), 'opens' => $c->opens_at->format('j M Y'), 'closes' => $c->closes_at->format('j M Y'),
        ];

        return Inertia::render('challenges/index', [
            'open' => $published->filter(fn (Challenge $c): bool => in_array($c->phase(), ['open', 'upcoming'], true))->values()->map($card),
            'past' => $published->filter(fn (Challenge $c): bool => in_array($c->phase(), ['judging', 'closed'], true))->sortByDesc('closes_at')->take(12)->values()->map($card),
        ])->withViewData(['meta' => Seo::page('Innovation challenges', 'Solve real problems for South African companies and municipalities. Win prizes, mentoring, pilots and a route to investors.')]);
    }

    public function show(Request $request, Challenge $challenge): Response
    {
        $viewer = $request->user();
        $canPreview = $viewer instanceof User && $challenge->isAdmin($viewer);
        abort_if(($challenge->published_at === null || $challenge->organisation->verified_at === null) && ! $canPreview, 404);
        $mine = $viewer instanceof User ? $challenge->submissions()->where('user_id', $viewer->id)->first() : null;

        return Inertia::render('challenges/show', [
            'challenge' => $challenge->only(['slug', 'title', 'summary', 'brief', 'sector', 'prize_description', 'prize_value', 'criteria', 'nda_required']) + [
                'organisation' => ['name' => $challenge->organisation->name, 'slug' => $challenge->organisation->slug, 'logoUrl' => $challenge->organisation->logoUrl()],
                'sponsor' => $challenge->sponsor?->name,
                'phase' => $challenge->phase(), 'opens' => $challenge->opens_at->format('j M Y'), // QA WEB-005 A time only when it is not the end of the day.
                'closes' => $challenge->closes_at->format($challenge->closes_at->format('H:i') === '23:59' || $challenge->closes_at->format('H:i') === '00:00' ? 'j M Y' : 'j M Y, H:i'),
                'pathways' => array_map(fn (string $p): string => Challenge::PATHWAYS[$p] ?? $p, $challenge->pathways),
            ],
            'winners' => $challenge->phase() === 'closed' ? $challenge->submissions()->with('team:id,name')->where('status', 'winner')->get()
                ->map(fn (ChallengeSubmission $s): array => ['title' => $s->title, 'team' => $s->team?->name, 'summary' => $s->summary]) : [],
            'mine' => $mine === null ? null : ['title' => $mine->title, 'submitted' => $mine->submitted_at->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i'), 'fingerprint' => $mine->fingerprint, 'status' => $challenge->phase() === 'closed' ? $mine->status : 'submitted'],
            'teams' => $viewer instanceof User ? $viewer->teams()->get(['teams.id', 'teams.name']) : [],
            'canManage' => $canPreview,
            'isJudge' => $viewer instanceof User && $challenge->isJudge($viewer),
        ])->withViewData(['meta' => Seo::page($challenge->title, $challenge->summary, [[
            '@context' => 'https://schema.org', '@type' => 'Event', 'name' => $challenge->title, 'description' => $challenge->summary,
            'startDate' => $challenge->opens_at->toIso8601String(), 'endDate' => $challenge->closes_at->toIso8601String(),
            'eventAttendanceMode' => 'https://schema.org/OnlineEventAttendanceMode', 'location' => ['@type' => 'VirtualLocation', 'url' => url('/challenges/'.$challenge->slug)],
            'organizer' => ['@type' => 'Organization', 'name' => $challenge->organisation->name, 'url' => url('/o/'.$challenge->organisation->slug)],
        ]])]);
    }

    public function submit(Request $request, Challenge $challenge): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($challenge->phase() === 'open', 422, 'This challenge is not open for entries.');
        if ($challenge->submissions()->where('user_id', $user->id)->exists()) {
            return back()->withErrors(['title' => 'You have already entered this challenge.']);
        }
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['required', 'string', 'max:500'],
            'details' => ['required', 'string', 'min:100', 'max:20000'],
            'link' => ['nullable', 'url:https', 'max:300'],
            'team_id' => ['nullable', 'integer', Rule::in($user->teams()->pluck('teams.id')->all())],
            'nda' => [$challenge->nda_required ? 'accepted' : 'nullable'],
        ], ['details.min' => 'Explain your solution in a bit more detail (at least 100 characters).', 'nda.accepted' => 'Accept the confidentiality terms to enter.']);

        $at = now()->startOfSecond();
        $submission = $challenge->submissions()->create([
            'user_id' => $user->id, 'team_id' => $data['team_id'] ?? null, 'title' => $data['title'], 'summary' => $data['summary'], 'details' => $data['details'],
            'link' => $data['link'] ?? null, 'submitted_at' => $at,
            'fingerprint' => ChallengeSubmission::fingerprint($challenge->id, $user->id, $data['title'], $data['summary'], $data['details'], $data['link'] ?? null, $at->toIso8601String()),
        ]);
        app(Notifier::class)->send($user, Category::Applications, 'Entry received: '.$challenge->title,
            'Time-stamped '.$at->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i').'. Fingerprint '.substr($submission->fingerprint, 0, 12).'…', '/challenges/'.$challenge->slug, 'View');

        return back()->with('status', 'entry-received');
    }

    /** Organisation admins and judges accept the NDA before they see entries. */
    public function acceptNda(Request $request, Challenge $challenge): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($challenge->isAdmin($user) || $challenge->isJudge($user), 403);
        DB::table('challenge_nda_acceptances')->insertOrIgnore(['challenge_id' => $challenge->id, 'user_id' => $user->id, 'accepted_at' => now(), 'ip_address' => $request->ip()]);

        return back();
    }

    public function judging(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('challenges/judging/index', [
            'challenges' => Challenge::with('organisation:id,name')->whereHas('judges', fn ($q) => $q->where('users.id', $user->id))->latest('closes_at')->get()
                ->map(fn (Challenge $c): array => [
                    'slug' => $c->slug, 'title' => $c->title, 'organisation' => $c->organisation->name, 'phase' => $c->phase(), 'closes' => $c->closes_at->format('j M Y'),
                    'scored' => ChallengeScore::where('judge_id', $user->id)->whereIn('challenge_submission_id', $c->submissions()->pluck('id'))->count(),
                    'total' => $c->submissions()->count(),
                ]),
        ]);
    }

    public function judge(Request $request, Challenge $challenge): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($challenge->isJudge($user), 403);
        $ndaOk = $challenge->hasAcceptedNda($user);
        $mine = ChallengeScore::where('judge_id', $user->id)->whereIn('challenge_submission_id', $challenge->submissions()->pluck('id'))->get()->keyBy('challenge_submission_id');

        return Inertia::render('challenges/judging/show', [
            'challenge' => ['slug' => $challenge->slug, 'title' => $challenge->title, 'phase' => $challenge->phase(), 'criteria' => $challenge->criteria,
                'ndaRequired' => $challenge->nda_required, 'ndaText' => $challenge->nda_text, 'closes' => $challenge->closes_at->format('j M Y'),
                // S69 Mohit 2 Jan: judges see the exact closing time and who can open scoring early.
                'closesAt' => $challenge->closes_at->copy()->setTimezone('Africa/Johannesburg')->format('j M Y \a\t H:i'), 'organisation' => $challenge->organisation->name],
            'ndaAccepted' => $ndaOk,
            // Judges see only their own scores, never each other's.
            'submissions' => $ndaOk ? $challenge->submissions()->get()->map(fn (ChallengeSubmission $s): array => [
                'id' => $s->id, 'title' => $s->title, 'summary' => $s->summary, 'details' => $s->details, 'link' => $s->link,
                'myScores' => $mine->get($s->id)?->scores, 'myComment' => $mine->get($s->id)?->comment,
            ]) : [],
        ]);
    }

    public function score(Request $request, Challenge $challenge, ChallengeSubmission $submission): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($submission->challenge_id === $challenge->id && $challenge->isJudge($user) && $challenge->hasAcceptedNda($user), 403);
        if ($challenge->phase() !== 'judging') {
            return back()->withErrors(['scores' => 'Scoring opens when entries close and ends when winners are announced.']);
        }
        if ($submission->team_id !== null && Team::find($submission->team_id)?->isMember($user)) {
            abort(403, 'You cannot judge your own team.');
        }
        $count = count($challenge->criteria);
        $data = $request->validate([
            'scores' => ['required', 'array', 'size:'.$count], 'scores.*' => ['required', 'integer', 'min:1', 'max:10'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);
        $scores = array_map('intval', array_values($data['scores']));
        ChallengeScore::updateOrCreate(['challenge_submission_id' => $submission->id, 'judge_id' => $user->id],
            ['scores' => $scores, 'total' => ChallengeScore::weighted($challenge->criteria, $scores), 'comment' => $data['comment'] ?? null]);

        return back()->with('status', 'scored');
    }
}
