<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Investing\Milestones\Milestone;
use App\Modules\Investing\Milestones\MilestonePlan;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Learning\Support\LearningRecord;
use App\Modules\Mentorship\Models\Mentorship;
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
                'student', 'founder' => self::builder($user, $role),
                'mentor' => self::mentor($user),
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

    /** @param list<bool> $done */
    private static function firstOpen(array $done): int
    {
        $i = array_search(false, $done, true);

        return $i === false ? count($done) : (int) $i;
    }
}
