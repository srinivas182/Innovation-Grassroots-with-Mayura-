<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\ChallengeSubmission;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Ecosystem\Sponsors\Sponsors;
use App\Modules\Identity\Support\Industries;
use App\Modules\Platform\Achievements\Achievements;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CO-02/CO-03 challenges for an organisation, CO-04 submissions and judging, CO-05 winners. */
class ChallengeAdminController extends Controller
{
    public function index(Request $request, Organisation $organisation): Response
    {
        $this->orgAdmin($request, $organisation);

        return Inertia::render('challenges/admin/index', [
            'organisation' => ['slug' => $organisation->slug, 'name' => $organisation->name, 'verified' => $organisation->verified_at !== null],
            'challenges' => Challenge::where('organisation_id', $organisation->id)->withCount('submissions')->latest('id')->get()->map(fn (Challenge $c): array => [
                'slug' => $c->slug, 'title' => $c->title, 'phase' => $c->phase(), 'closes' => $c->closes_at->format('j M Y'), 'submissions' => $c->submissions_count,
            ]),
            'options' => $this->options(),
        ]);
    }

    public function store(Request $request, Organisation $organisation): RedirectResponse
    {
        $user = $this->orgAdmin($request, $organisation);
        $data = $this->validated($request);
        $challenge = Challenge::create($data + [
            'organisation_id' => $organisation->id, 'created_by' => $user->id, 'slug' => Str::slug($data['title']).'-'.Str::lower(Str::random(4)),
        ]);

        return to_route('ecosystem.challenges.edit', $challenge)->with('status', 'challenge-created');
    }

    public function edit(Request $request, Challenge $challenge): Response
    {
        $this->admin($request, $challenge);

        return Inertia::render('challenges/admin/edit', [
            'challenge' => $challenge->only(['slug', 'title', 'summary', 'brief', 'sector', 'prize_description', 'prize_value', 'criteria', 'pathways', 'nda_required', 'nda_text', 'sponsor_organisation_id']) + [
                'opens_at' => $challenge->opens_at->format('Y-m-d'), 'closes_at' => $challenge->closes_at->format('Y-m-d'), 'phase' => $challenge->phase(),
            ],
            'organisation' => ['slug' => $challenge->organisation->slug, 'name' => $challenge->organisation->name, 'verified' => $challenge->organisation->verified_at !== null],
            'options' => $this->options(),
        ]);
    }

    public function update(Request $request, Challenge $challenge): RedirectResponse
    {
        $this->admin($request, $challenge);
        $data = $this->validated($request);
        if ($challenge->phase() !== 'draft' && $challenge->submissions()->exists()) {
            // Once people have entered, the judging criteria and NDA stay as they were.
            unset($data['criteria'], $data['nda_required'], $data['nda_text']);
        }
        $challenge->update($data);

        return back()->with('status', 'challenge-saved');
    }

    public function publish(Request $request, Challenge $challenge): RedirectResponse
    {
        $this->admin($request, $challenge);
        if ($challenge->organisation->verified_at === null) {
            return back()->withErrors(['publish' => 'Your organisation must be verified before a challenge goes public.']);
        }
        $challenge->update(['published_at' => $challenge->published_at ?? now()]);
        app(RecordAuditEvent::class)->handle('challenge.published', $challenge);

        return back()->with('status', 'challenge-published');
    }

    public function manage(Request $request, Challenge $challenge): Response
    {
        $user = $this->admin($request, $challenge);
        $ndaOk = $challenge->hasAcceptedNda($user);
        $submissions = $ndaOk ? $challenge->submissions()->with(['user:id,name', 'team:id,name', 'scores'])->get()
            ->map(fn (ChallengeSubmission $s): array => [
                'id' => $s->id, 'title' => $s->title, 'summary' => $s->summary, 'details' => $s->details, 'link' => $s->link,
                'by' => $s->user->name, 'team' => $s->team?->name, 'submitted' => $s->submitted_at->copy()->setTimezone('Africa/Johannesburg')->format('j M Y H:i'), 'fingerprint' => $s->fingerprint,
                'status' => $s->status, 'pathway' => $s->pathway, 'average' => $s->averageScore(), 'judges' => $s->scores->count(),
                'comments' => $s->scores->pluck('comment')->filter()->values(),
            ])->sortByDesc('average')->values() : [];

        return Inertia::render('challenges/admin/manage', [
            'challenge' => ['slug' => $challenge->slug, 'title' => $challenge->title, 'phase' => $challenge->phase(), 'criteria' => $challenge->criteria,
                'pathways' => $challenge->pathways, 'ndaRequired' => $challenge->nda_required, 'ndaText' => $challenge->nda_text,
                'organisation' => ['slug' => $challenge->organisation->slug, 'name' => $challenge->organisation->name]],
            'ndaAccepted' => $ndaOk,
            'submissions' => $submissions,
            'count' => $challenge->submissions()->count(),
            'judges' => $challenge->judges()->get(['users.id', 'name', 'email']),
            'pathwayLabels' => Challenge::PATHWAYS,
        ]);
    }

    public function addJudge(Request $request, Challenge $challenge): RedirectResponse
    {
        $this->admin($request, $challenge);
        $data = $request->validate(['email' => ['required', 'email', Rule::exists('users', 'email')]], ['email.exists' => 'Ask the judge to create a free account first.']);
        $judge = User::where('email', $data['email'])->firstOrFail();
        $challenge->judges()->syncWithoutDetaching([$judge->id]);
        app(Notifier::class)->send($judge, Category::Applications, 'You are a judge for '.$challenge->title, 'Scoring opens when entries close on '.$challenge->closes_at->format('j M Y').'.', '/judging/'.$challenge->slug, 'Open');

        return back();
    }

    public function removeJudge(Request $request, Challenge $challenge, User $judge): RedirectResponse
    {
        $this->admin($request, $challenge);
        $challenge->judges()->detach($judge->id);

        return back();
    }

    /** Shortlist, choose winners (with a pathway) or mark as not selected. */
    public function decide(Request $request, Challenge $challenge, ChallengeSubmission $submission): RedirectResponse
    {
        $user = $this->admin($request, $challenge);
        abort_unless($submission->challenge_id === $challenge->id, 404);
        abort_unless($challenge->hasAcceptedNda($user), 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(['submitted', 'shortlisted', 'winner', 'not_selected'])],
            'pathway' => ['required_if:status,winner', 'nullable', Rule::in($challenge->pathways)],
            'pathway_note' => ['nullable', 'string', 'max:1000'],
        ]);
        $submission->update(['status' => $data['status'], 'pathway' => $data['status'] === 'winner' ? $data['pathway'] : null, 'pathway_note' => $data['pathway_note'] ?? null]);
        app(RecordAuditEvent::class)->handle('challenge.submission_'.$data['status'], $submission);

        return back();
    }

    /** QA E2E-41 Organisers can close entries early so judging can start; judges are told scoring is open. */
    public function closeEarly(Request $request, Challenge $challenge): RedirectResponse
    {
        $this->admin($request, $challenge);
        if ($challenge->phase() !== 'open') {
            return back()->withErrors(['close' => 'Only a challenge that is taking entries can be closed early.']);
        }
        $challenge->update(['closes_at' => now()->subSecond()]);
        app(RecordAuditEvent::class)->handle('challenge.closed_early', $challenge);
        foreach ($challenge->judges()->get() as $judge) {
            app(Notifier::class)->send($judge, Category::Applications, 'Scoring is open for '.$challenge->title, 'Entries closed early. You can score them now.', '/judging/'.$challenge->slug, 'Score entries');
        }

        return back()->with('status', 'challenge-closed');
    }

    /** Tells every entrant the result; winners get their next step. */
    public function announce(Request $request, Challenge $challenge): RedirectResponse
    {
        $this->admin($request, $challenge);
        if ($challenge->phase() !== 'judging') {
            return back()->withErrors(['announce' => 'Announce winners after entries close.']);
        }
        if (! $challenge->submissions()->where('status', 'winner')->exists()) {
            return back()->withErrors(['announce' => 'Choose at least one winner first.']);
        }
        $challenge->update(['winners_announced_at' => now()]);
        $adminId = $challenge->organisation->members()->wherePivot('role', 'admin')->value('users.id');

        foreach ($challenge->submissions()->with(['user', 'team.members'])->get() as $s) {
            $people = $s->team !== null ? $s->team->members->push($s->user)->unique('id') : collect([$s->user]);
            // ★ S5-D1: winners on the pilot pathway are invited straight into a pilot with the organisation.
            $pilot = $s->status === 'winner' && $s->pathway === 'pilot' ? Pilot::firstOrCreate(['challenge_submission_id' => $s->id], [
                'organisation_id' => $challenge->organisation_id, 'team_id' => $s->team_id, 'applied_by' => $s->user_id, 'status' => 'invited',
                'venture_id' => $s->team_id === null ? null : Venture::where('team_id', $s->team_id)->value('id'),
                'title' => 'Pilot: '.$challenge->title, 'proposal' => $s->summary,
            ]) : null;
            foreach ($people as $person) {
                // S22.5 Verifiable certificates for winners and the shortlist.
                if (in_array($s->status, ['winner', 'shortlisted'], true)) {
                    Achievements::issue($person, $s->status === 'winner' ? 'challenge_winner' : 'challenge_shortlist',
                        ($s->status === 'winner' ? 'Winner: ' : 'Shortlisted: ').$challenge->title, $challenge->organisation->name, $s, $s->team->name ?? $s->title);
                }
                if ($s->status === 'winner') {
                    [$url, $label] = match ($s->pathway) {
                        'mentoring' => ['/mentors'.($s->team ? '?team='.$s->team->slug : ''), 'Find a mentor'],
                        'pilot' => [$pilot !== null ? '/pilots/'.$pilot->id : '/messages?to='.$adminId, 'Accept the pilot'],
                        default => ['/ventures/create', 'Start your venture'],
                    };
                    app(Notifier::class)->send($person, Category::Applications, 'You won: '.$challenge->title.'!',
                        'Next step: '.(Challenge::PATHWAYS[(string) $s->pathway] ?? 'we will be in touch').'. '.($s->pathway_note ?? ''), $url, $label, urgent: true);
                } else {
                    app(Notifier::class)->send($person, Category::Applications, 'Results: '.$challenge->title,
                        $s->status === 'shortlisted' ? 'You made the shortlist. Well done.' : 'Thank you for entering. Keep building: a mentor can help.', '/challenges/'.$challenge->slug, 'See results');
                }
            }
        }
        app(RecordAuditEvent::class)->handle('challenge.winners_announced', $challenge);

        return back()->with('status', 'winners-announced');
    }

    /** CSV for ESD and B-BBEE reporting. */
    public function export(Request $request, Challenge $challenge): StreamedResponse
    {
        $user = $this->admin($request, $challenge);
        abort_unless($challenge->hasAcceptedNda($user), 403);
        app(RecordAuditEvent::class)->handle('challenge.exported', $challenge);
        $rows = $challenge->submissions()->with(['user.profile', 'team', 'scores'])->get();

        return response()->streamDownload(function () use ($rows, $challenge): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Organisation', 'Challenge', 'Entry', 'Entrant', 'Team', 'Age band', 'Province', 'Submitted', 'Fingerprint (SHA-256)', 'Judges', 'Average score (0-10)', 'Result', 'Pathway']);
            foreach ($rows as $s) {
                $age = $s->user->date_of_birth?->age;
                fputcsv($out, [
                    $challenge->organisation->name, $challenge->title, $s->title, $s->user->name, $s->team->name ?? '',
                    $age === null ? '' : ($age < 18 ? 'Under 18' : ($age <= 35 ? '18-35 (youth)' : 'Over 35')),
                    $s->user->profile->province ?? '', $s->submitted_at->toDateTimeString(), $s->fingerprint, $s->scores->count(),
                    $s->averageScore() ?? '', $s->status, $s->pathway ?? '',
                ]);
            }
            fclose($out);
        }, Str::slug($challenge->title).'-results-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['required', 'string', 'max:300'],
            'brief' => ['required', 'string', 'min:100', 'max:20000'],
            'sector' => ['nullable', Rule::in(Industries::slugs())],
            'prize_description' => ['required', 'string', 'max:300'],
            'prize_value' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'criteria' => ['required', 'array', 'min:1', 'max:8'],
            'criteria.*.name' => ['required', 'string', 'max:80'],
            'criteria.*.weight' => ['required', 'integer', 'min:1', 'max:100'],
            'pathways' => ['required', 'array', 'min:1'],
            'pathways.*' => [Rule::in(array_keys(Challenge::PATHWAYS))],
            'nda_required' => ['boolean'],
            'nda_text' => ['required_if:nda_required,true', 'nullable', 'string', 'max:5000'],
            'opens_at' => ['required', 'date'],
            'closes_at' => ['required', 'date', 'after:opens_at'],
            'sponsor_organisation_id' => ['nullable', Rule::in(Sponsors::all()->pluck('id')->all())],
        ], [
            'brief.min' => 'Describe the problem in at least a short paragraph so entrants know what to solve.',
            'criteria.*.name.required' => 'Give every criterion a name, or remove the empty one.',
            'criteria.*.weight.*' => 'Give every criterion a weight from 1 to 100.',
        ]);
        $data['criteria'] = array_values(array_map(fn (array $c): array => ['name' => (string) $c['name'], 'weight' => (int) $c['weight']], $data['criteria']));
        $data['pathways'] = array_values(array_unique($data['pathways']));
        $data['opens_at'] = Carbon::parse($data['opens_at'])->startOfDay();
        $data['closes_at'] = Carbon::parse($data['closes_at'])->endOfDay();

        return $data;
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return ['sectors' => Industries::slugs(), 'pathways' => Challenge::PATHWAYS,
            // S61 A sponsor can fund the prize and see the challenge's reach.
            'sponsors' => Sponsors::all()->map(fn (Organisation $o): array => ['id' => $o->id, 'name' => $o->name])->values()];
    }

    private function orgAdmin(Request $request, Organisation $organisation): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($organisation->isAdmin($user) || $user->can('staff'), 403);

        return $user;
    }

    private function admin(Request $request, Challenge $challenge): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($challenge->isAdmin($user), 403);

        return $user;
    }
}
