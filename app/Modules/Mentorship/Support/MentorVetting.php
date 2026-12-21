<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Support\Consents;
use App\Modules\Learning\Enums\CourseTrack;
use App\Modules\Learning\Models\Certificate;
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
}
