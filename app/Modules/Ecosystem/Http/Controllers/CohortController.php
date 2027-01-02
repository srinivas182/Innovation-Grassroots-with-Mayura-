<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\CohortParticipant;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Programme;
use App\Modules\Ecosystem\Support\CohortProgress;
use App\Modules\Ecosystem\Support\Licences;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Learning\Support\LearningRecord;
use App\Modules\Mentorship\Models\JobApplication;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Mentorship\Support\GoalRollup;
use App\Modules\Mentorship\Support\MentorCapacity;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Platform\Achievements\Achievements;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Support\Labels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** SO-04 programmes and cohorts, SO-05 participants, SO-06 mentors, SO-07 goals, SO-08 impact report. */
class CohortController extends Controller
{
    public function storeProgramme(Request $request, Organisation $organisation): RedirectResponse
    {
        $this->admin($request, $organisation);
        $limit = Licences::get($organisation->licence)['programmes'];
        if ($limit !== null && $organisation->programmes()->count() >= $limit) {
            return back()->withErrors(['programme' => 'Your '.$organisation->licence.' licence includes '.$limit.' programme(s). Upgrade to add more.']);
        }
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:2000'], 'published' => ['boolean']]);
        $organisation->programmes()->create($data + ['slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(4))]);

        return back();
    }

    public function updateProgramme(Request $request, Programme $programme): RedirectResponse
    {
        $this->admin($request, $programme->organisation);
        $programme->update($request->validate(['name' => ['sometimes', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:2000'], 'published' => ['sometimes', 'boolean']]));

        return back();
    }

    public function storeCohort(Request $request, Programme $programme): RedirectResponse
    {
        $this->admin($request, $programme->organisation);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'starts_on' => ['nullable', 'date'], 'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on']]);
        $cohort = $programme->cohorts()->create($data + ['invite_code' => Cohort::newInviteCode()]);

        return to_route('ecosystem.cohorts.show', $cohort);
    }

    public function show(Request $request, Cohort $cohort): Response
    {
        $organisation = $cohort->programme->organisation;
        $this->admin($request, $organisation);
        $cohort->load(['participants.user', 'teams.members:id,name']);
        $teamIds = $cohort->teams->pluck('id');
        $mentorships = Mentorship::with('mentor:id,name')->whereIn('team_id', $teamIds)->where('status', 'active')->get()->keyBy('team_id');
        $participantUserIds = $cohort->participants->pluck('user_id')->filter();

        return Inertia::render('organisations/cohort', [
            'organisation' => ['slug' => $organisation->slug, 'name' => $organisation->name],
            'cohort' => [
                'id' => $cohort->id, 'name' => $cohort->name, 'programme' => $cohort->programme->name,
                'startsOn' => $cohort->starts_on?->toDateString(), 'endsOn' => $cohort->ends_on?->toDateString(),
                'inviteLink' => route('ecosystem.cohorts.join', $cohort->invite_code),
            ],
            'participants' => $cohort->participants->map(fn (CohortParticipant $p): array => [
                'id' => $p->id, 'name' => $p->name, 'email' => $p->email, 'mobile' => $p->mobile, 'status' => $p->status,
                'completed' => $p->completed_at?->format('j M Y'), 'hasAccount' => $p->user_id !== null,
                'certified' => $p->user !== null && LearningRecord::hasFoundationCertificate($p->user),
            ]),
            'teams' => $cohort->teams->map(fn (Team $t): array => [
                'id' => $t->id, 'slug' => $t->slug, 'name' => $t->name, 'members' => $t->members->pluck('name'),
                'mentor' => $mentorships->get($t->id)?->mentor->name,
            ]),
            'availableTeams' => Team::whereHas('members', fn ($q) => $q->whereIn('users.id', $participantUserIds))->whereNotIn('id', $teamIds)->get(['id', 'name']),
            'mentors' => MentorVetting::listed()->with('user:id,name')->get()->filter(fn (MentorProfile $m): bool => MentorCapacity::hasRoom($m))
                ->map(fn (MentorProfile $m): array => ['id' => $m->user_id, 'name' => $m->user->name, 'free' => $m->capacity - MentorCapacity::active($m->user_id)])->values(),
            'goals' => CohortProgress::goals($cohort),
            'teamGoals' => GoalRollup::for($teamIds),
            'metrics' => TeamGoal::METRICS,
            'report' => $this->summary($cohort),
        ]);
    }

    public function importParticipants(Request $request, Cohort $cohort): RedirectResponse
    {
        $organisation = $cohort->programme->organisation;
        $this->admin($request, $organisation);
        // S68 Mohit 2 Jan: a mobile number that is not South African is refused with a clear message (it was skipped quietly).
        $request->validate([
            'csv' => ['nullable', 'file', 'mimes:csv,txt', 'max:1024'],
            'name' => ['nullable', 'required_without:csv', 'string', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (filled($value) && MobileNumber::normalise((string) $value) === null) {
                    $fail('Enter a South African mobile number: 10 digits starting with 06, 07 or 08 (like 082 123 4567), or +27.');
                }
            }],
            'email' => ['nullable', 'email', 'max:255'],
        ], ['name.required_without' => 'Enter the person’s name.']);
        if (! $request->hasFile('csv') && ! filled($request->input('mobile')) && ! filled($request->input('email'))) {
            throw ValidationException::withMessages(['mobile' => 'Add a mobile number or an email address, so the person can be invited.']);
        }

        $rows = [];
        $file = $request->file('csv');
        if ($file instanceof UploadedFile) {
            $handle = fopen($file->getRealPath(), 'r');
            $header = null;
            while ($handle !== false && ($line = fgetcsv($handle)) !== false) {
                $cells = array_map(fn ($c): string => trim((string) $c), $line);
                if ($header === null) {
                    $header = array_map('strtolower', $cells);

                    continue;
                }
                $row = array_combine(array_slice($header, 0, count($cells)), array_slice($cells, 0, count($header)));
                $rows[] = ['name' => $row['name'] ?? '', 'email' => $row['email'] ?? null, 'mobile' => $row['mobile'] ?? null];
            }
            if ($handle !== false) {
                fclose($handle);
            }
        } else {
            $rows[] = ['name' => (string) $request->input('name'), 'email' => $request->input('email'), 'mobile' => $request->input('mobile')];
        }

        $limit = Licences::get($organisation->licence)['participants'];
        $current = CohortParticipant::whereIn('cohort_id', Cohort::whereIn('programme_id', $organisation->programmes()->pluck('id'))->pluck('id'))->count();
        if ($limit !== null && $current + count($rows) > $limit) {
            throw ValidationException::withMessages(['csv' => 'Your licence includes '.$limit.' participants and you already have '.$current.'. Upgrade to add more.']);
        }

        $added = 0;
        $skipped = 0;
        $badMobile = [];
        foreach ($rows as $n => $row) {
            $mobile = $row['mobile'] ? MobileNumber::normalise((string) $row['mobile']) : null;
            $email = filter_var($row['email'], FILTER_VALIDATE_EMAIL) ? strtolower((string) $row['email']) : null;
            if (filled($row['mobile']) && $mobile === null) {
                // A spreadsheet row (header is row 1) with a number that is not a South African mobile number.
                $badMobile[] = $n + 2;
            }
            if ($row['name'] === '' || ($mobile === null && $email === null)) {
                $skipped++;

                continue;
            }
            $user = User::where(fn ($q) => $q->when($email, fn ($w) => $w->orWhere('email', $email))->when($mobile, fn ($w) => $w->orWhere('mobile', $mobile)))->first();
            // The same person twice (by account, mobile or email) would get two WhatsApp invitations and count twice in reports.
            $already = $cohort->participants()->where(fn ($q) => $q->when($user, fn ($w) => $w->orWhere('user_id', $user?->id))
                ->when($mobile, fn ($w) => $w->orWhere('mobile', $mobile))->when($email, fn ($w) => $w->orWhere('email', $email)))->exists();
            if ($already) {
                $skipped++;

                continue;
            }
            $cohort->participants()->create(['name' => $row['name'], 'email' => $email, 'mobile' => $mobile, 'user_id' => $user?->id, 'status' => $user !== null ? 'joined' : 'invited', 'joined_at' => $user !== null ? now() : null]);
            $added++;
        }

        $badNote = $badMobile === [] ? '' : ' Rows with a mobile number that is not South African: '.implode(', ', array_slice($badMobile, 0, 20)).(count($badMobile) > 20 ? '…' : '').'.';

        return back()->with('status', 'Added '.Labels::plural($added, 'participant').($skipped > 0 ? ", skipped {$skipped} (missing details or already added)" : '').'.'.$badNote);
    }

    public function sendInvites(Request $request, Cohort $cohort, WhatsAppGateway $whatsApp): RedirectResponse
    {
        $this->admin($request, $cohort->programme->organisation);
        $link = route('ecosystem.cohorts.join', $cohort->invite_code);
        $sent = 0;
        foreach ($cohort->participants()->where('status', 'invited')->whereNotNull('mobile')->get() as $p) {
            $whatsApp->sendTemplate((string) $p->mobile, 'cohort_invitation', ['name' => Str::before($p->name, ' '), 'programme' => $cohort->programme->name, 'link' => $link]);
            $p->update(['invited_at' => now()]);
            $sent++;
        }

        return back()->with('status', "Sent {$sent} WhatsApp invitations.");
    }

    /** A participant opens the invite link after signing in. */
    public function join(Request $request, string $code): RedirectResponse
    {
        $cohort = Cohort::where('invite_code', strtoupper($code))->firstOrFail();
        /** @var User $user */
        $user = $request->user();

        $participant = $cohort->participants()->where('user_id', $user->id)->first()
            ?? $cohort->participants()->whereNull('user_id')->where(fn ($q) => $q->where('email', $user->email)->orWhere('mobile', $user->mobile))->first();
        if ($participant !== null) {
            $participant->update(['user_id' => $user->id, 'status' => 'joined', 'joined_at' => $participant->joined_at ?? now()]);
        } else {
            $cohort->participants()->create(['user_id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'mobile' => $user->mobile, 'status' => 'joined', 'joined_at' => now()]);
        }

        return to_route('mentorship.teams.index')->with('status', 'You joined '.$cohort->programme->name.' ('.$cohort->name.'). Create or join your team next.');
    }

    public function addTeam(Request $request, Cohort $cohort): RedirectResponse
    {
        $this->admin($request, $cohort->programme->organisation);
        $data = $request->validate(['team_id' => ['required', Rule::exists('teams', 'id')]]);
        $cohort->teams()->syncWithoutDetaching([$data['team_id']]);

        return back();
    }

    /** SO-06 Assign a vetted mentor with free capacity. */
    public function assignMentor(Request $request, Cohort $cohort): RedirectResponse
    {
        $this->admin($request, $cohort->programme->organisation);
        $data = $request->validate(['team_id' => ['required', 'integer'], 'mentor_id' => ['required', 'integer']]);
        abort_unless($cohort->teams()->where('teams.id', $data['team_id'])->exists(), 404);

        $profile = MentorVetting::listed()->where('user_id', $data['mentor_id'])->first();
        if ($profile === null || ! MentorCapacity::hasRoom($profile)) {
            return back()->withErrors(['mentor_id' => 'Choose a vetted mentor with free capacity.']);
        }
        $team = Team::findOrFail($data['team_id']);
        if ($team->activeMentorship() !== null) {
            return back()->withErrors(['mentor_id' => 'This team already has a mentor.']);
        }

        Mentorship::create(['team_id' => $team->id, 'mentor_id' => $profile->user_id, 'started_at' => now()]);
        $team->requests()->whereIn('status', ['open', 'question', 'waitlisted'])->update(['status' => 'withdrawn']);
        app(RecordAuditEvent::class)->handle('cohort.mentor_assigned', $cohort, [], ['team' => $team->id, 'mentor' => $profile->user_id]);

        $notifier = app(Notifier::class);
        $notifier->send($profile->user, Category::Mentoring, 'You have been matched with '.$team->name, 'Through '.$cohort->programme->organisation->name.'.', '/mentor/dashboard', 'Open', urgent: true);
        foreach ($team->members as $member) {
            $notifier->send($member, Category::Mentoring, $profile->user->name.' is now your mentor', 'Matched by '.$cohort->programme->organisation->name.'.', '/teams/'.$team->slug, 'Open');
        }

        return back();
    }

    public function storeGoal(Request $request, Cohort $cohort): RedirectResponse
    {
        $this->admin($request, $cohort->programme->organisation);
        $cohort->goals()->create($request->validate([
            'title' => ['required', 'string', 'max:160'], 'metric' => ['required', Rule::in(TeamGoal::METRICS)],
            'target' => ['required', 'numeric', 'min:1'], 'due_on' => ['nullable', 'date'],
        ]));

        return back();
    }

    /** SO-08 Impact report as CSV (SETA, ESD and B-BBEE-friendly columns). */
    /** S22.5 The organisation marks participants as having completed the programme; each gets a verifiable certificate. */
    public function complete(Request $request, Cohort $cohort): RedirectResponse
    {
        $organisation = $cohort->programme->organisation;
        $this->admin($request, $organisation);
        $data = $request->validate(['participants' => ['required', 'array', 'min:1'], 'participants.*' => ['integer']]);
        $done = 0;
        foreach ($cohort->participants()->with('user')->whereIn('id', $data['participants'])->whereNotNull('user_id')->get() as $participant) {
            $participant->update(['completed_at' => $participant->completed_at ?? now()]);
            if ($participant->user !== null) {
                Achievements::issue($participant->user, 'programme_completion', 'Completed '.$cohort->programme->name.' ('.$cohort->name.')', $organisation->name, $participant);
                $done++;
            }
        }
        app(RecordAuditEvent::class)->handle('cohort.participants_completed', $cohort, [], ['count' => $done]);

        return back()->with('status', $done.' certificates issued.');
    }

    public function export(Request $request, Cohort $cohort): StreamedResponse
    {
        $organisation = $cohort->programme->organisation;
        $this->admin($request, $organisation);
        app(RecordAuditEvent::class)->handle('cohort.report_exported', $cohort);

        $teamIds = $cohort->teams()->pluck('teams.id');
        $teamOf = DB::table('team_members')->whereIn('team_id', $teamIds)->pluck('team_id', 'user_id');
        $teams = Team::with(['ventures', 'goals'])->whereIn('id', $teamIds)->get()->keyBy('id');
        $mentors = Mentorship::with('mentor:id,name')->whereIn('team_id', $teamIds)->where('status', 'active')->get()->keyBy('team_id');

        return response()->streamDownload(function () use ($cohort, $organisation, $teamOf, $teams, $mentors): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Organisation', 'Programme', 'Cohort', 'Participant', 'Email', 'Mobile', 'Age band', 'Province', 'Status', 'Foundation certificate', 'Team', 'Mentor', 'Venture', 'Venture stage', 'CIPC registered', 'Customers', 'Revenue (R)', 'Jobs created (confirmed hires)']);
            foreach ($cohort->participants()->with('user.profile')->get() as $p) {
                $team = $p->user_id !== null && isset($teamOf[$p->user_id]) ? $teams->get($teamOf[$p->user_id]) : null;
                $venture = $team?->ventures->first();
                $goal = fn (string $metric): string => $team === null ? '' : (string) $team->goals->where('metric', $metric)->sum(fn (TeamGoal $g): float => (float) $g->current);
                $age = $p->user?->date_of_birth?->age;
                fputcsv($out, [
                    $organisation->name, $cohort->programme->name, $cohort->name, $p->name, $p->email, $p->mobile,
                    $age === null ? '' : ($age < 18 ? 'Under 18' : ($age <= 35 ? '18-35 (youth)' : 'Over 35')),
                    $p->user->profile->province ?? '', $p->status,
                    $p->user !== null && LearningRecord::hasFoundationCertificate($p->user) ? 'Yes' : 'No',
                    $team->name ?? '', $team !== null ? ($mentors->get($team->id)->mentor->name ?? '') : '',
                    $venture->name ?? '', $venture->stage->value ?? '', $venture?->cipc_number !== null ? 'Yes' : 'No',
                    $goal('customers'), $goal('revenue'),
                    // S6-B2: confirmed hires at the team's ventures.
                    $team === null ? '' : (string) JobApplication::confirmedHires()->whereHas('job', fn ($q) => $q->whereIn('venture_id', $team->ventures->pluck('id')))->count(),
                ]);
            }
            fclose($out);
        }, Str::slug($cohort->programme->name.'-'.$cohort->name).'-impact-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return array<string, int> */
    private function summary(Cohort $cohort): array
    {
        $teamIds = $cohort->teams()->pluck('teams.id');
        $userIds = $cohort->participants()->whereNotNull('user_id')->pluck('user_id');

        return [
            'participants' => $cohort->participants()->count(),
            'joined' => $userIds->count(),
            'certified' => DB::table('certificates')->join('courses', 'courses.id', '=', 'certificates.course_id')->whereIn('certificates.user_id', $userIds)->where('courses.track', 'foundation')->distinct()->count('certificates.user_id'),
            'teams' => $teamIds->count(),
            'mentored' => Mentorship::whereIn('team_id', $teamIds)->where('status', 'active')->distinct()->count('team_id'),
            'ventures' => DB::table('ventures')->whereIn('team_id', $teamIds)->whereNull('deleted_at')->count(),
            'jobs' => (int) TeamGoal::whereIn('team_id', $teamIds)->where('metric', 'jobs')->sum('current'),
        ];
    }

    private function admin(Request $request, Organisation $organisation): void
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($organisation->isAdmin($user) || $user->can('staff'), 403);
    }
}
