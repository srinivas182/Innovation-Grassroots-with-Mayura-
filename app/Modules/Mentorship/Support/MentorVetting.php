<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Profile;
use App\Modules\Identity\Support\Consents;
use App\Modules\Identity\Support\Industries;
use App\Modules\Identity\Support\ProfileSteps;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Enums\CourseTrack;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every vetting step a mentor must pass. A mentor is listed in the directory only
 * when all steps have passed, the application is approved and the profile is complete.
 */
final class MentorVetting
{
    public const REFERENCES_NEEDED = 2;

    /** Steps staff must see passed before they can approve. */
    public const APPROVAL_STEPS = ['identity', 'conduct', 'references', 'background'];

    /** @return array<string, array{label: string, passed: bool, hint: string}> */
    public static function steps(User $user, ?MentorApplication $application): array
    {
        $checked = $application?->references()->whereNotNull('checked_at')->count() ?? 0;

        return [
            'identity' => ['label' => 'Identity verified', 'passed' => $user->verified_at !== null, 'hint' => 'Send your ID and a selfie from Settings › Identity check.'],
            'conduct' => ['label' => 'Code of conduct accepted', 'passed' => Consents::acceptedConduct($user, Role::Mentor), 'hint' => 'Accept the mentor code of conduct in Settings › Consent and conduct.'],
            'references' => ['label' => 'References checked ('.min($checked, self::REFERENCES_NEEDED).' of '.self::REFERENCES_NEEDED.')', 'passed' => $checked >= self::REFERENCES_NEEDED, 'hint' => 'Our team calls your two references.'],
            'background' => ['label' => 'Background check passed', 'passed' => $application?->background_check === 'passed', 'hint' => 'Our team runs a criminal record check with your consent.'],
            'onboarding' => ['label' => 'Mentor onboarding course completed', 'passed' => self::finishedOnboarding($user), 'hint' => 'A short course on mentoring well and keeping young people safe.'],
        ];
    }

    public static function readyForApproval(User $user, MentorApplication $application): bool
    {
        $steps = self::steps($user, $application);

        return collect(self::APPROVAL_STEPS)->every(fn (string $s): bool => $steps[$s]['passed']);
    }

    public static function finishedOnboarding(User $user): bool
    {
        $has = Certificate::where('user_id', $user->id)
            ->whereHas('course', fn (Builder $q) => $q->where('track', CourseTrack::Mentor->value))
            ->exists();

        return $has || self::issueMissingCertificate($user);
    }

    /**
     * QA 23 Dec: a mentor who finished every lesson of the mentor course but has no certificate (it was not saved when
     * the last lesson was marked done) gets it now, so they are listed without redoing the course.
     */
    public static function issueMissingCertificate(User $user): bool
    {
        foreach (Course::where('track', CourseTrack::Mentor->value)->get() as $course) {
            $ids = $course->lessons()->pluck('id');
            if ($ids->isEmpty()) {
                continue;
            }
            $done = LessonProgress::where('user_id', $user->id)->whereIn('lesson_id', $ids)->whereNotNull('completed_at')->count();
            if ($done >= $ids->count()) {
                $enrollment = Enrollment::firstOrCreate(['user_id' => $user->id, 'course_id' => $course->id]);
                if ($enrollment->completed_at === null) {
                    $enrollment->update(['completed_at' => now()]);
                }
                app(IssueCertificate::class)->handle($user, $course);

                return true;
            }
        }

        return false;
    }

    /**
     * Mentors who may appear in the directory.
     *
     * @return Builder<MentorProfile>
     */
    public static function listed(): Builder
    {
        return MentorProfile::query()
            ->whereNotNull('bio')->whereNotNull('languages')->whereNotNull('sectors')->whereNotNull('availability')
            ->whereHas('user', fn (Builder $u) => $u
                ->whereNotNull('verified_at')
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('mentor_applications')
                    ->whereColumn('mentor_applications.user_id', 'users.id')->where('status', MentorApplication::APPROVED))
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('certificates')
                    ->join('courses', 'courses.id', '=', 'certificates.course_id')
                    ->whereColumn('certificates.user_id', 'users.id')->where('courses.track', CourseTrack::Mentor->value)));
    }

    /** S25 Part B Where a mentor is with HQ, in a few words for organisation admins. */
    public static function statusFor(User $user): string
    {
        $status = MentorApplication::where('user_id', $user->id)->latest('id')->value('status');

        return match ($status) {
            MentorApplication::APPROVED => 'Vetted by HQ',
            MentorApplication::SUBMITTED => 'Being vetted by HQ',
            MentorApplication::REJECTED => 'Not approved by HQ',
            default => 'Not applied to HQ yet',
        };
    }

    /**
     * QA 23 Dec: what a mentor still has to do before students can see them, in the order to do it. Empty when listed.
     *
     * @return list<array{key: string, label: string, hint: string, href: string|null}>
     */
    public static function toBeShown(User $user): array
    {
        $approved = MentorApplication::where('user_id', $user->id)->where('status', MentorApplication::APPROVED)->exists();
        $profile = MentorProfile::where('user_id', $user->id)->first();
        $missing = [];
        if ($user->verified_at === null || ! $approved) {
            // QA 23 Dec: verified already, mentor form still with HQ: say so, so nobody waits without knowing why.
            $formWaiting = $user->verified_at !== null && MentorApplication::where('user_id', $user->id)->where('status', MentorApplication::SUBMITTED)->exists();
            $missing[] = $formWaiting
                ? ['key' => 'approval', 'label' => 'HQ to approve your mentor form', 'hint' => 'You are verified. HQ has your mentor form and has been told; this usually takes two working days.', 'href' => null]
                : ['key' => 'approval', 'label' => 'Approved by HQ', 'hint' => 'HQ checks your identity, references and criminal record.', 'href' => null];
        }
        if (! self::finishedOnboarding($user)) {
            $slug = Course::published()->where('track', CourseTrack::Mentor->value)->orderBy('position')->value('slug');
            $missing[] = ['key' => 'onboarding', 'label' => 'Finish the Mentor onboarding course', 'hint' => 'A short course on mentoring well and keeping young people safe. Every lesson must be marked complete.', 'href' => $slug !== null ? '/learn/courses/'.$slug : '/learn/courses'];
        }
        $gaps = array_values(array_filter([
            ($profile->bio ?? null) === null ? 'a short bio' : null,
            ($profile->languages ?? null) === null ? 'languages' : null,
            ($profile->sectors ?? null) === null ? 'industries' : null,
            ($profile->availability ?? null) === null ? 'the times you are available' : null,
        ]));
        if ($gaps !== []) {
            $missing[] = ['key' => 'profile', 'label' => 'Complete your mentor profile', 'hint' => 'Still needed: '.implode(', ', $gaps).'.', 'href' => '/mentor/profile'];
        }

        return $missing;
    }

    /**
     * QA 23 Dec: the mentor profile filled from what the mentor already told us at sign-up and on the mentor form, so they
     * only add a bio check and their times. Never overwrites anything the mentor has entered.
     *
     * @return array{bio: string|null, languages: list<string>|null, sectors: list<string>|null, expertise: list<string>|null, province: string|null}
     */
    public static function suggestedProfile(User $user): array
    {
        $application = MentorApplication::where('user_id', $user->id)->latest('id')->first();
        $profile = $user->profile;
        $bio = trim(implode("\n\n", array_filter([(string) ($application->experience ?? ''), (string) ($application->motivation ?? '')])));
        $province = $profile?->province !== null && Province::tryFrom($profile->province) !== null ? $profile->province : null;

        return [
            'bio' => mb_strlen($bio) >= 80 ? mb_substr($bio, 0, 2000) : null,
            'languages' => ($profile->languages ?? []) !== [] ? $profile->languages : null,
            'sectors' => ($application->sectors ?? $profile->sectors ?? []) !== [] ? array_values($application->sectors ?? $profile->sectors) : null,
            'expertise' => ($application->expertise ?? []) !== [] ? array_slice($application->expertise, 0, 10) : null,
            'province' => $province,
        ];
    }

    /** Saves the suggested profile, filling only empty fields. Called when HQ approves a mentor. */
    public static function prefillProfile(User $user): void
    {
        $profile = MentorProfile::firstOrNew(['user_id' => $user->id], ['capacity' => 2]);
        foreach (self::suggestedProfile($user) as $field => $value) {
            if ($value !== null && ($profile->{$field} === null || $profile->{$field} === [] || $profile->{$field} === '')) {
                $profile->{$field} = $value;
            }
        }
        $profile->save();
        self::fillAccountProfile($user, $profile);
    }

    /**
     * QA 23 Dec: mentors fill one profile. Empty account-profile fields are copied from the mentor profile, and the two
     * account steps count as done once everything they ask for is there, so the "Complete your profile" card goes away.
     */
    public static function fillAccountProfile(User $user, MentorProfile $mentor): void
    {
        $account = Profile::firstOrCreate(['user_id' => $user->id]);
        $application = MentorApplication::where('user_id', $user->id)->latest('id')->first();
        $fallback = ['headline' => self::plainDraft($user)['headline'], 'expertise' => $application->expertise ?? null, 'sectors' => $application->sectors ?? null];
        foreach (['headline', 'bio', 'province', 'languages', 'expertise', 'sectors'] as $field) {
            $value = in_array($mentor->{$field}, [null, [], ''], true) ? ($fallback[$field] ?? null) : $mentor->{$field};
            if (in_array($account->{$field}, [null, [], ''], true) && ! in_array($value, [null, [], ''], true)) {
                $account->{$field} = $value;
            }
        }
        $filled = fn (array $fields): bool => collect($fields)->every(fn (string $f): bool => ! in_array($account->{$f}, [null, [], ''], true));
        $done = $account->completed_steps ?? [];
        if ($filled(['headline', 'province', 'languages'])) {
            $done[] = ProfileSteps::BASICS;
        }
        if ($filled(ProfileSteps::roleFields($user))) {
            $done[] = ProfileSteps::ROLE;
        }
        $done = array_values(array_unique($done));
        $account->completed_steps = $done;
        if (array_diff(ProfileSteps::all(), $done) === []) {
            $account->completed_at ??= now();
        }
        $account->save();
    }

    /** What we know about the mentor, as plain lines for the AI draft. */
    public static function profileFacts(User $user): string
    {
        $application = MentorApplication::where('user_id', $user->id)->latest('id')->first();
        $profile = $user->profile;
        $lines = array_filter([
            'Name: '.$user->name,
            $profile?->province !== null ? 'Province: '.(Province::tryFrom($profile->province)?->label() ?? $profile->province) : null,
            ($application->years_experience ?? null) !== null ? 'Years of experience: '.$application->years_experience : null,
            ($application->sectors ?? $profile->sectors ?? []) !== [] ? 'Industries: '.implode(', ', array_map(fn (string $s): string => Industries::label($s) ?? $s, $application->sectors ?? $profile->sectors ?? [])) : null,
            ($application->expertise ?? []) !== [] ? 'Expertise: '.implode(', ', $application->expertise) : null,
            ($profile->languages ?? []) !== [] ? 'Languages: '.implode(', ', $profile->languages) : null,
            $application?->experience !== null ? 'Experience, in their words: '.$application->experience : null,
            $application?->motivation !== null ? 'Why they mentor, in their words: '.$application->motivation : null,
        ]);

        return implode("\n", $lines);
    }

    /**
     * A plain headline and bio from the same facts, used without the live AI service.
     *
     * @return array{headline: string, bio: string}
     */
    public static function plainDraft(User $user): array
    {
        $application = MentorApplication::where('user_id', $user->id)->latest('id')->first();
        $sectors = array_map(fn (string $s): string => Industries::label($s) ?? $s, array_slice($application->sectors ?? $user->profile->sectors ?? [], 0, 2));
        $expertise = array_slice($application->expertise ?? [], 0, 3);
        $years = $application->years_experience ?? null;
        $headline = trim(($sectors !== [] ? implode(' and ', $sectors).' ' : '').'mentor'.($years ? ' with '.$years.' years of experience' : ''));
        $bio = trim(implode(' ', array_filter([
            $application?->experience !== null ? rtrim(trim($application->experience), '.').'.' : null,
            $expertise !== [] ? 'I can help teams with '.self::join(array_map('lcfirst', $expertise)).'.' : null,
            $application?->motivation !== null ? rtrim(trim($application->motivation), '.').'.' : null,
        ])));
        if (mb_strlen($bio) < 80) {
            $bio = trim($bio.' I help young founders test their idea, find their first customers and keep good records, and I come prepared to every session.');
        }

        return ['headline' => mb_substr(ucfirst($headline), 0, 120), 'bio' => mb_substr($bio, 0, 2000)];
    }

    /** @param list<string> $items */
    private static function join(array $items): string
    {
        return count($items) < 2 ? implode('', $items) : implode(', ', array_slice($items, 0, -1)).' and '.end($items);
    }

    /**
     * S37 The first time a mentor is listed, they hear "Students can now see you", and students whose idea is in one of
     * the mentor's industries, with no mentor and a free application place, hear that a matching mentor joined. Once.
     */
    public static function announceIfListed(User $mentor): void
    {
        $profile = MentorProfile::where('user_id', $mentor->id)->first();
        if ($profile === null || $profile->listed_announced_at !== null || ! self::listed()->whereKey($profile->id)->exists()) {
            return;
        }
        $profile->forceFill(['listed_announced_at' => now()])->save();
        $notifier = app(Notifier::class);
        $notifier->send($mentor, Category::Applications, 'Students can now see you', 'You are listed under Mentors for you. Applications reach your Inbox.', '/mentor/dashboard', 'Open', urgent: true);

        $sectors = (array) $profile->sectors;
        if ($sectors === []) {
            return;
        }
        $teams = Team::with('members')->whereIn('sector', $sectors)
            ->whereDoesntHave('mentorships', fn ($q) => $q->where('status', 'active'))
            ->whereHas('requests', fn ($q) => $q->whereIn('status', MentorshipRequest::COUNTS_TO_LIMIT), '<', MentorshipRequest::MAX_OPEN)
            ->latest('id')->limit(200)->get();
        foreach ($teams as $team) {
            foreach ($team->members as $member) {
                $notifier->send($member, Category::Applications, 'A mentor in your industry joined: '.$mentor->name,
                    $profile->headline ?? 'Vetted by HQ and taking teams.', '/mentors/for-you', 'See and apply');
            }
        }
    }
}
