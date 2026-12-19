<?php

namespace App\Modules\Mentorship\Http\Controllers\Talent;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Province;
use App\Modules\Mentorship\Models\JobApplication;
use App\Modules\Mentorship\Models\VentureJob;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Messaging\MessagingRules;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Platform\Operations\ContentReport;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S6-B2 Internships, learnerships and jobs at ventures on the platform. Pay is always shown.
 * ★ A hire counts as a job created only when the venture and the person both confirm it.
 */
class JobController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $filters = $request->validate([
            'kind' => ['nullable', Rule::in(array_keys(VentureJob::KINDS))], 'province' => ['nullable', 'string', 'max:40'], 'remote' => ['nullable', 'boolean'],
        ]);
        // QA GE-022 A job reported as a scam leaves the public board while a moderator looks at it.
        $jobs = VentureJob::open()->with('venture:id,name,slug')
            ->whereNotIn('id', ContentReport::where('content_type', 'job')->where('reason', 'scam')->where('status', 'open')->select('content_id'))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['province'] ?? null, fn ($q, $p) => $q->where(fn ($w) => $w->where('province', $p)->orWhere('remote', true)))
            ->when(! empty($filters['remote']), fn ($q) => $q->where('remote', true))
            ->orderBy('closes_on')->paginate(20)->withQueryString();

        return Inertia::render('talent/jobs', [
            'jobs' => $jobs->through(fn (VentureJob $j): array => $this->card($j)),
            'mine' => JobApplication::with('job.venture:id,name')->where('user_id', $user->id)->latest()->get()->map(fn (JobApplication $a): array => [
                'id' => $a->id, 'title' => $a->job->title, 'slug' => $a->job->slug, 'venture' => $a->job->venture->name, 'stage' => $a->stage,
                'stageLabel' => JobApplication::STAGES[$a->stage], 'needsConfirmation' => $a->stage === 'hired' && $a->hire_confirmed_by_person_at === null,
                'confirmed' => $a->isConfirmedHire(),
            ]),
            'filters' => (object) array_filter($filters, fn ($v): bool => filled($v)),
            'options' => ['kinds' => VentureJob::KINDS, 'provinces' => Province::options()],
        ]);
    }

    public function show(Request $request, VentureJob $job): Response
    {
        $user = $this->user($request);
        $underReview = ContentReport::where('content_type', 'job')->where('content_id', $job->id)->where('reason', 'scam')->where('status', 'open')->exists();
        abort_if($underReview && ! $user->can('staff') && ! $job->venture->isFounder($user), 404);

        return Inertia::render('talent/job', [
            'job' => $this->card($job) + ['id' => $job->id, 'description' => $job->description, 'open' => $job->isOpen()],
            'applied' => JobApplication::where('venture_job_id', $job->id)->where('user_id', $user->id)->exists(),
            'canApply' => ! MessagingRules::isMinor($user),
        ]);
    }

    public function apply(Request $request, VentureJob $job, DocumentStorage $storage): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($job->isOpen() && ! MessagingRules::isMinor($user) && ! $job->venture->isFounder($user), 403);
        $data = $request->validate([
            'note' => ['required', 'string', 'min:30', 'max:2000'],
            'cv' => ['nullable', 'file', 'max:'.DocumentStorage::MAX_KILOBYTES, 'mimes:pdf,doc,docx'],
        ], [], ['note' => 'why you want this', 'cv' => 'CV']);
        if (JobApplication::where('venture_job_id', $job->id)->where('user_id', $user->id)->exists()) {
            return back()->withErrors(['note' => 'You have already applied.']);
        }
        $application = JobApplication::create(['venture_job_id' => $job->id, 'user_id' => $user->id, 'note' => $data['note']]);
        $cv = $request->file('cv');
        if ($cv instanceof UploadedFile) {
            $application->update(['cv_document_id' => $storage->store($cv, $application, $user)->id]);
        }
        foreach (ReviewNotifications::founders($job->venture) as $founder) {
            app(Notifier::class)->send($founder, Category::Applications, 'New application: '.$job->title, Str::before($user->name, ' ').' applied.', '/ventures/'.$job->venture->slug.'/jobs', 'Review applications');
        }

        return back()->with('status', 'job-applied');
    }

    /** The venture's jobs and applicants (FO-16). */
    public function manage(Venture $venture, DocumentStorage $storage): Response
    {
        Gate::authorize('update', $venture);
        $jobs = VentureJob::with(['applications' => fn ($q) => $q->with(['user:id,name,email', 'cv'])->latest()])->where('venture_id', $venture->id)->latest()->get();

        return Inertia::render('talent/manage-jobs', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name, 'province' => $venture->province],
            'jobs' => $jobs->map(fn (VentureJob $j): array => $this->card($j) + [
                'status' => $j->status,
                'applications' => $j->applications->map(fn (JobApplication $a): array => [
                    'id' => $a->id, 'name' => $a->user->name, 'note' => $a->note, 'stage' => $a->stage, 'appliedOn' => $a->created_at?->format('j M Y'),
                    'cv' => $a->cv === null ? null : $storage->temporaryLink($a->cv),
                    'confirmedByVenture' => $a->hire_confirmed_by_venture_at !== null, 'confirmedByPerson' => $a->hire_confirmed_by_person_at !== null,
                ]),
            ]),
            'hires' => JobApplication::confirmedHires()->whereIn('venture_job_id', $jobs->pluck('id'))->count(),
            'options' => ['kinds' => VentureJob::KINDS, 'periods' => VentureJob::PERIODS, 'stages' => JobApplication::STAGES, 'provinces' => Province::options()],
        ]);
    }

    public function store(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'], 'kind' => ['required', Rule::in(array_keys(VentureJob::KINDS))],
            'description' => ['required', 'string', 'min:60', 'max:5000'],
            // Pay is required: no unpaid work. Learnership stipends and internships are paid too.
            'pay_amount' => ['required', 'integer', 'min:1', 'max:10000000'], 'pay_period' => ['required', Rule::in(array_keys(VentureJob::PERIODS))],
            'province' => ['nullable', 'string', 'max:40'], 'remote' => ['boolean'],
            'skills' => ['nullable', 'array', 'max:8'], 'skills.*' => ['string', 'max:40'],
            'seta' => ['nullable', 'required_if:kind,learnership', 'string', 'max:80'],
            'closes_on' => ['required', 'date', 'after:today'],
        ], [], ['pay_amount' => 'pay', 'seta' => 'SETA']);
        /** @var User $user */
        $user = $request->user();
        VentureJob::create($data + ['venture_id' => $venture->id, 'posted_by' => $user->id, 'slug' => Str::slug($data['title']).'-'.Str::lower(Str::random(5))]);

        return back()->with('status', 'job-posted');
    }

    public function close(VentureJob $job): RedirectResponse
    {
        Gate::authorize('update', $job->venture);
        $job->update(['status' => 'closed']);

        return back();
    }

    public function stage(Request $request, JobApplication $application): RedirectResponse
    {
        Gate::authorize('update', $application->job->venture);
        $data = $request->validate(['stage' => ['required', Rule::in(array_keys(JobApplication::STAGES))], 'starts_on' => ['nullable', 'date']]);
        $hired = $data['stage'] === 'hired';
        $application->update([
            'stage' => $data['stage'], 'starts_on' => $data['starts_on'] ?? $application->starts_on,
            'hire_confirmed_by_venture_at' => $hired ? ($application->hire_confirmed_by_venture_at ?? now()) : null,
            'hire_confirmed_by_person_at' => $hired ? $application->hire_confirmed_by_person_at : null,
        ]);
        $job = $application->job;
        app(Notifier::class)->send($application->user, Category::Applications,
            $hired ? 'You are hired: '.$job->title.' at '.$job->venture->name : 'Your application: '.$job->title,
            $hired ? 'Please confirm that you have taken the position.' : 'Status: '.JobApplication::STAGES[$data['stage']].'.',
            '/jobs', $hired ? 'Confirm' : 'See your applications', urgent: $hired);
        app(RecordAuditEvent::class)->handle('job.stage_changed', $application, [], ['stage' => $data['stage']]);

        return back();
    }

    /** The person confirms the hire; only then it counts as a job created. */
    public function confirm(Request $request, JobApplication $application): RedirectResponse
    {
        abort_unless($application->user_id === $this->user($request)->id && $application->stage === 'hired', 403);
        $application->update(['hire_confirmed_by_person_at' => $application->hire_confirmed_by_person_at ?? now()]);
        app(RecordAuditEvent::class)->handle('job.hire_confirmed', $application);

        return back()->with('status', 'hire-confirmed');
    }

    /** @return array<string, mixed> */
    private function card(VentureJob $j): array
    {
        return [
            'slug' => $j->slug, 'title' => $j->title, 'kind' => $j->kind, 'kindLabel' => VentureJob::KINDS[$j->kind], 'venture' => $j->venture->name,
            'payAmount' => $j->pay_amount, 'payPeriod' => VentureJob::PERIODS[$j->pay_period], 'province' => $j->province, 'remote' => $j->remote,
            'skills' => $j->skills ?? [], 'seta' => $j->seta, 'closesOn' => $j->closes_on->format('j M Y'),
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
