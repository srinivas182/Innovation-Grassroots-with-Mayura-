<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\PlanActivity;
use App\Modules\Mentorship\Models\PlanMilestone;
use App\Modules\Mentorship\Models\PlanTask;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamPlan;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;

/**
 * S41b The rules of the team plan board, in one place: who may change what, what moves a card, who must sign, who is
 * told, and what goes in the activity feed.
 *
 * - Members and the mentor change the plan; staff only look.
 * - Ticking the last task moves a milestone to Needs review.
 * - A milestone is Done only when the team has signed it as done and the mentor has approved and signed.
 * - The mentor can send it back with a note ("Needs changes"): it returns to Doing and the team's signature is cleared.
 * - Changing the milestones of an agreed plan raises its version and clears both plan signatures.
 */
final class TeamPlanBoard
{
    public static function plan(Team $team): TeamPlan
    {
        return TeamPlan::firstOrCreate(['team_id' => $team->id]);
    }

    public static function side(User $user, Team $team): string
    {
        return Workspace::isMentor($user, $team) ? 'mentor' : ($team->isMember($user) ? 'team' : 'staff');
    }

    public static function log(Team $team, ?User $user, string $text, ?PlanMilestone $milestone = null): void
    {
        PlanActivity::create(['team_id' => $team->id, 'user_id' => $user?->id, 'text' => mb_substr($text, 0, 300), 'plan_milestone_id' => $milestone?->id]);
    }

    /** The plan's milestones changed: if it was agreed, it needs both signatures again. */
    public static function changed(Team $team, User $by): void
    {
        $plan = self::plan($team);
        if ($plan->team_signed_at !== null || $plan->mentor_signed_at !== null) {
            $plan->update(['version' => $plan->version + 1, 'team_signed_by' => null, 'team_signed_at' => null, 'mentor_signed_by' => null, 'mentor_signed_at' => null]);
            self::log($team, $by, 'changed the plan, so it needs both signatures again');
        }
    }

    public static function signPlan(Team $team, User $user): void
    {
        $plan = self::plan($team);
        $side = self::side($user, $team);
        abort_unless(in_array($side, ['team', 'mentor'], true), 403);
        $plan->update($side === 'mentor' ? ['mentor_signed_by' => $user->id, 'mentor_signed_at' => now()] : ['team_signed_by' => $user->id, 'team_signed_at' => now()]);
        self::log($team, $user, $plan->agreed() ? 'signed the plan. It is agreed.' : 'signed the plan');
        self::tell($team, $user, $plan->agreed() ? 'Your plan is agreed' : $user->name.' signed the plan', $plan->agreed() ? 'Both sides signed.' : 'Open the plan and sign it too.', 'plan');
    }

    public static function toggleTask(PlanTask $task, User $user): void
    {
        $task->update($task->done_at === null ? ['done_at' => now(), 'done_by' => $user->id] : ['done_at' => null, 'done_by' => null]);
        $m = $task->milestone()->with('tasks', 'team')->firstOrFail();
        self::log($m->team, $user, ($task->done_at !== null ? 'ticked “' : 'unticked “').$task->title.'”', $m);
        if ($m->status === 'todo' && $task->done_at !== null) {
            $m->update(['status' => 'doing']);
        }
        if (in_array($m->status, ['todo', 'doing'], true) && $m->tasks->isNotEmpty() && $m->tasks->every(fn (PlanTask $t): bool => $t->done_at !== null)) {
            $m->update(['status' => 'review']);
            self::log($m->team, null, 'All tasks done: “'.$m->title.'” is ready for review', $m);
        }
    }

    /** The team signs a milestone as done; the mentor is asked to review. */
    public static function teamSigns(PlanMilestone $m, User $user): void
    {
        $m->update(['status' => 'review', 'team_signed_by' => $user->id, 'team_signed_at' => now(), 'review_note' => null]);
        self::log($m->team, $user, 'signed “'.$m->title.'” as done', $m);
        if (($mentorship = Workspace::mentorship($m->team)) !== null) {
            app(Notifier::class)->send($mentorship->mentor, Category::Mentoring, 'Milestone to review: '.$m->title, $m->team->name.' signed it as done.',
                self::url($m->team, $m), 'Review', urgent: true);
        }
    }

    /** The mentor approves (and signs) or sends it back with a note. */
    public static function review(PlanMilestone $m, User $mentor, bool $approve, ?string $note): void
    {
        if ($approve) {
            $m->update(['mentor_signed_by' => $mentor->id, 'mentor_signed_at' => now(), 'status' => $m->team_signed_at !== null ? 'done' : 'review', 'review_note' => null]);
            self::log($m->team, $mentor, 'approved and signed “'.$m->title.'”', $m);
            JourneyCertificates::milestoneDone($m->fresh() ?? $m);
            self::tell($m->team, $mentor, $m->status === 'done' ? 'Milestone done: '.$m->title : $mentor->name.' approved '.$m->title,
                $m->status === 'done' ? 'Signed by both of you.' : 'Sign it as done to finish it.', 'milestone', $m);

            return;
        }
        $m->update(['status' => 'doing', 'review_note' => $note, 'team_signed_by' => null, 'team_signed_at' => null]);
        self::log($m->team, $mentor, 'asked for changes on “'.$m->title.'”', $m);
        self::tell($m->team, $mentor, $mentor->name.' asked for changes: '.$m->title, $note, 'milestone', $m);
    }

    public static function url(Team $team, ?PlanMilestone $m = null): string
    {
        return '/teams/'.$team->slug.'/workspace/plan'.($m !== null ? '/'.$m->id : '');
    }

    /** Tell everyone on the other side of the workspace. */
    private static function tell(Team $team, User $from, string $title, ?string $body, string $what, ?PlanMilestone $m = null): void
    {
        $mentorship = Workspace::mentorship($team);
        $people = $team->members()->get();
        if ($mentorship instanceof Mentorship) {
            $people->push($mentorship->mentor);
        }
        foreach ($people->unique('id')->reject(fn (User $p): bool => $p->is($from)) as $person) {
            app(Notifier::class)->send($person, Category::Mentoring, $title, $body, self::url($team, $what === 'milestone' ? $m : null), 'Open');
        }
    }
}
