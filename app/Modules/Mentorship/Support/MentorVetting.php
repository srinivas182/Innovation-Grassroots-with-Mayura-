<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Support\Consents;
use App\Modules\Learning\Enums\CourseTrack;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorProfile;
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
        return Certificate::where('user_id', $user->id)
            ->whereHas('course', fn (Builder $q) => $q->where('track', CourseTrack::Mentor->value))
            ->exists();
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
            $missing[] = ['key' => 'approval', 'label' => 'Approved by HQ', 'hint' => 'HQ checks your identity, references and criminal record.', 'href' => null];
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
    }
}
