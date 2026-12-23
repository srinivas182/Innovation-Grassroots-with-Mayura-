<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\CohortParticipant;
use App\Modules\Ecosystem\Models\EsdContribution;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Http\Controllers\InvestorPortfolioController;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Milestones\MilestonePlan;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Support\InvestorAccess;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Support\LearningRecord;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\OrganisationMentor;
use App\Modules\Mentorship\Support\MentorMatches;
use App\Modules\Mentorship\Support\MentorVetting;
use Throwable;

/**
 * S37 The journey tracker on each home: the steps of the role and how far the person has come. A step counts as done
 * only when the platform holds the proof (a certificate, an approval, a signed plan), so the tracker never flatters.
 *
 * @phpstan-type Journey array{title: string, steps: list<string>, current: int}
 */
final class Journeys
{
    /** @return Journey|null */
    public static function for(User $user, string $role): ?array
    {
        try {
            return match ($role) {
                // The founder home already leads with its own seven-step venture panel.
                'student' => self::builder($user, $role),
                'mentor' => self::mentor($user),
                'investor' => self::investor($user),
                'organisation_admin', 'corporate_admin' => self::organisation($user, $role === 'corporate_admin'),
                default => null,
            };
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @return Journey */
    private static function builder(User $user, string $role): array
    {
        $team = MentorMatches::teamFor($user);
        $ventureIds = FounderHome::ventures($user)->pluck('id');
        $plans = MilestonePlan::whereIn('venture_id', $ventureIds)->whereNotNull('published_at')->pluck('id');
        $done = [
            true,
            $user->verified_at !== null,
            LearningRecord::hasFoundationCertificate($user),
            $team !== null && $team->mentorships()->exists(),
            $plans->isNotEmpty(),
            Milestone::whereIn('milestone_plan_id', $plans)->whereIn('status', ['approved', 'released'])->exists(),
            Commitment::whereIn('venture_id', $ventureIds)->where('status', 'countersigned')->exists(),
        ];

        return ['title' => $role === 'founder' ? 'Venture journey' : 'Your journey',
            'steps' => ['Sign up', 'Verified', 'Course', 'Mentor', 'Plan', 'Milestones', 'Funding'], 'current' => self::firstOpen($done)];
    }

    /** @return Journey */
    private static function mentor(User $user): array
    {
        $missing = array_column(MentorVetting::toBeShown($user), 'key');
        $done = [
            true,
            ! in_array('approval', $missing, true),
            ! in_array('onboarding', $missing, true),
            ! in_array('profile', $missing, true),
            $missing === [],
            Mentorship::where('mentor_id', $user->id)->exists(),
        ];

        return ['title' => 'Your mentor journey', 'steps' => ['Sign up', 'Verified', 'Course', 'Profile', 'Listed', 'Mentoring'], 'current' => self::firstOpen($done)];
    }

    /**
     * S38 Investor: set up, verified (ID and FICA), the readiness check, a first signed investment, first report.
     *
     * @return Journey
     */
    private static function investor(User $user): array
    {
        $profile = InvestorAccess::profile($user);
        $done = [
            $profile?->onboarded_at !== null,
            $user->verified_at !== null && FicaCheck::current($user),
            $profile?->readiness_passed_at !== null,
            Commitment::where('user_id', $user->id)->where('status', 'countersigned')->exists(),
            InvestorPortfolioController::holdings($user) !== [],
        ];

        return ['title' => 'Investor steps', 'steps' => ['Set up', 'Verified', 'Readiness', 'Invest', 'Portfolio'], 'current' => self::firstOpen($done)];
    }

    /**
     * S39 Support organisation: set up, verified by HQ, mentors joined, a cohort running, impact shared (a participant
     * certified). Corporates and municipalities: set up, verified, a challenge, a pilot, ESD spend recorded.
     *
     * @return Journey|null
     */
    private static function organisation(User $user, bool $corporate): ?array
    {
        $org = OrganisationHome::pick(Organisation::whereHas('members', fn ($q) => $q->where('users.id', $user->id)->where('organisation_user.role', 'admin'))->get(), $corporate);
        if ($org === null) {
            return null;
        }
        if ($corporate) {
            $done = [true, $org->verified_at !== null, Challenge::where('organisation_id', $org->id)->exists(),
                Pilot::where('organisation_id', $org->id)->exists(), EsdContribution::where('organisation_id', $org->id)->exists()];

            return ['title' => 'Your programme', 'steps' => ['Set up', 'Verified', 'Challenge', 'Pilot', 'ESD spend'], 'current' => self::firstOpen($done)];
        }
        $cohortIds = Cohort::whereIn('programme_id', $org->programmes()->select('id'))->pluck('id');
        $done = [true, $org->verified_at !== null, OrganisationMentor::where('organisation_id', $org->id)->where('status', OrganisationMentor::ACTIVE)->exists(),
            $cohortIds->isNotEmpty(), Certificate::whereIn('user_id', CohortParticipant::whereIn('cohort_id', $cohortIds)->select('user_id'))->exists()];

        return ['title' => 'Your programme', 'steps' => ['Set up', 'Verified', 'Mentors', 'Cohort', 'Impact'], 'current' => self::firstOpen($done)];
    }

    /** @param list<bool> $done */
    private static function firstOpen(array $done): int
    {
        $i = array_search(false, $done, true);

        return $i === false ? count($done) : (int) $i;
    }
}
