<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Identity\Support\Assistance;
use App\Modules\Identity\Support\Consents;
use App\Modules\Identity\Support\Industries;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Investing\Milestones\MilestoneReviews;
use App\Modules\Learning\Enums\CourseTrack;
use App\Modules\Learning\Models\Course;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** ME-01 Mentor application and ME-02 Vetting status. */
class MentorApplicationController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->hasRole(Role::Mentor->value)) {
            return to_route('identity.settings.roles')->with('status', 'add-mentor-role');
        }

        if (MentorApplication::where('user_id', $user->id)->exists()) {
            return to_route('mentorship.status');
        }

        return Inertia::render('mentorship/apply', [
            'conductAccepted' => Consents::acceptedConduct($user, Role::Mentor),
            'sectors' => Industries::slugs(),
            // S25 Part D What sign-up already asked: the industries and the help offered (as expertise to start from).
            'prefill' => [
                'sectors' => array_values(array_intersect($user->profile->sectors ?? [], Industries::slugs())),
                'expertise' => array_map(fn (string $h): string => Str::limit(Assistance::OPTIONS[$h] ?? $h, 40, ''), array_slice($user->profile->assistance ?? [], 0, 10)),
            ],
            'abroad' => ($user->profile->country ?? 'ZA') !== 'ZA',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->mentor($request);
        abort_if(MentorApplication::where('user_id', $user->id)->exists(), 409);

        if (! Consents::acceptedConduct($user, Role::Mentor)) {
            return back()->withErrors(['conduct' => 'Please accept the mentor code of conduct first.']);
        }

        $references = collect((array) $request->input('references', []))->map(function ($r): array {
            $r = (array) $r;
            $r['mobile'] = MobileNumber::normalise((string) ($r['mobile'] ?? '')) ?? (str_starts_with(trim((string) ($r['mobile'] ?? '')), '+') ? '+'.preg_replace('/\D+/', '', (string) $r['mobile']) : ($r['mobile'] ?? null));

            return $r;
        })->all();
        $request->merge(['references' => $references]);

        $data = $request->validate([
            'motivation' => ['required', 'string', 'min:50', 'max:2000'],
            'experience' => ['required', 'string', 'min:50', 'max:3000'],
            'years_experience' => ['required', 'integer', 'min:0', 'max:60'],
            'expertise' => ['required', 'array', 'min:1', 'max:10'],
            'expertise.*' => ['string', 'max:40'],
            'sectors' => ['required', 'array', 'min:1'],
            'sectors.*' => [Rule::in(Industries::slugs())],
            'linkedin_url' => ['nullable', 'url:https', 'max:255'],
            'references' => ['required', 'array', 'size:'.MentorVetting::REFERENCES_NEEDED],
            'references.*.name' => ['required', 'string', 'max:255'],
            'references.*.relationship' => ['required', 'string', 'max:120'],
            'references.*.email' => ['nullable', 'email', 'max:255'],
            // S25 Part D Mentors living abroad may give references with an international number.
            'references.*.mobile' => ['required', ($user->profile->country ?? 'ZA') !== 'ZA' ? 'regex:/^\+[1-9]\d{7,14}$/' : 'regex:/^\+27[6-8]\d{8}$/', 'distinct', Rule::notIn([$user->mobile])],
            'background_consent' => ['accepted'],
        ], [
            'motivation.min' => 'Tell us a little more (at least 50 characters).',
            'experience.min' => 'Tell us a little more (at least 50 characters).',
            'references.size' => 'Add two references.',
            'references.*.mobile.regex' => 'Enter a South African mobile number.',
            'references.*.mobile.distinct' => 'Use two different references.',
            'references.*.mobile.not_in' => 'A reference cannot be yourself.',
            'background_consent.accepted' => 'A background check is required for every mentor.',
        ], ['references.*.name' => 'name', 'references.*.relationship' => 'relationship', 'references.*.mobile' => 'mobile']);

        $application = DB::transaction(function () use ($user, $data): MentorApplication {
            $application = MentorApplication::create([
                'user_id' => $user->id, 'status' => MentorApplication::SUBMITTED,
                'motivation' => $data['motivation'], 'experience' => $data['experience'],
                'years_experience' => $data['years_experience'], 'expertise' => array_values($data['expertise']),
                'sectors' => array_values($data['sectors']), 'linkedin_url' => $data['linkedin_url'] ?? null,
                'background_check_consent_at' => now(), 'submitted_at' => now(),
            ]);
            foreach ($data['references'] as $ref) {
                $application->references()->create(array_intersect_key($ref, array_flip(['name', 'relationship', 'email', 'mobile'])));
            }
            app(RecordAuditEvent::class)->handle('mentor.applied', $application);

            return $application;
        });
        // QA 23 Dec: someone HQ already verified sends the mentor form afterwards. It needs HQ's own approval under
        // Mentors, so HQ is told instead of the form waiting silently.
        if ($user->verified_at !== null) {
            foreach (MilestoneReviews::staff() as $staff) {
                app(Notifier::class)->send($staff, Category::Applications, 'Mentor form waiting: '.$user->name,
                    'Already a verified member. Check references and approve under Mentors.', '/admin/mentors/'.$application->id, 'Review', urgent: true);
            }
        }

        // QA 23 Dec: back to the Verified member steps, where "Send to HQ for verification" is, while the check is open.
        return $this->checkStillOpen($user) ? to_route('identity.trust.show')->with('status', 'applied') : to_route('mentorship.status')->with('status', 'applied');
    }

    /** True while the person's Verified member check is not yet with HQ or approved: that page is where they finish. */
    private function checkStillOpen(User $user): bool
    {
        $check = MemberCheck::where('user_id', $user->id)->where('role', Role::Mentor->value)->first();

        return $check !== null && in_array($check->status, [MemberCheck::IN_PROGRESS, MemberCheck::MORE_INFO], true);
    }

    public function status(Request $request): Response|RedirectResponse
    {
        $user = $this->mentor($request);
        $application = MentorApplication::where('user_id', $user->id)->first();

        if ($application === null) {
            return to_route('mentorship.apply');
        }
        if ($this->checkStillOpen($user)) {
            return to_route('identity.trust.show');
        }

        $onboarding = Course::published()->where('track', CourseTrack::Mentor->value)->orderBy('position')->first();

        return Inertia::render('mentorship/status', [
            'application' => [
                'status' => $application->status, 'submittedAt' => $application->submitted_at->toDateString(),
                'decisionNote' => $application->decision_note,
            ],
            'steps' => collect(MentorVetting::steps($user, $application))->map(fn (array $s, string $key): array => ['key' => $key] + $s)->values(),
            'onboardingSlug' => $onboarding?->slug,
            'listed' => MentorVetting::listed()->where('user_id', $user->id)->exists(),
            'toBeShown' => MentorVetting::toBeShown($user),
        ]);
    }

    private function mentor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasRole(Role::Mentor->value), 403, 'Add the Mentor role in Settings, Roles to apply.');

        return $user;
    }
}
