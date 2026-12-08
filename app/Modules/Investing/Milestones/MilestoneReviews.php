<?php

namespace App\Modules\Investing\Milestones;

use App\Models\User;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Investing\Escrow\Escrow;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Investing\PostInvestment\Updates;
use App\Modules\Mentorship\Models\JobApplication;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * S15.2 A milestone's review: founders submit evidence (with a summary the platform builds from what
 * it already knows), the venture's mentor recommends, staff decide within five working days, and a
 * rejection can be appealed once to a different staff member. Money moves only on an approval:
 * never because nobody answered.
 */
class MilestoneReviews
{
    public const DECISION_WORKING_DAYS = 5;

    public function __construct(private readonly Escrow $escrow) {}

    public function submit(Milestone $milestone, User $founder, string $text, ?UploadedFile $file): void
    {
        $plan = $milestone->plan;
        $this->guard($plan->status === 'published' && $milestone->position > 1, 'Only later milestones of a running plan take evidence.');
        $this->guard(in_array($milestone->status, ['pending', 'rejected'], true), 'This milestone is not waiting for evidence.');
        $previous = $plan->milestones->firstWhere('position', $milestone->position - 1);
        $this->guard($previous?->status === 'released', 'The milestone before this one has to be released first.');
        $this->guard(EscrowPayment::where('milestone_plan_id', $plan->id)->whereIn('status', ['partly_released', 'release_due'])->exists(), 'There is no money in escrow under this plan.');

        $document = $file === null ? null : app(DocumentStorage::class)->store($file, $milestone, $founder);
        $milestone->update([
            'status' => 'submitted', 'evidence_text' => $text, 'evidence_document_id' => $document !== null ? $document->id : $milestone->evidence_document_id,
            'evidence_summary' => self::summary($plan->venture, $previous->released_at ?? $plan->published_at ?? now()),
            'submitted_at' => now(), 'submitted_by' => $founder->id, 'mentor_id' => ReviewNotifications::mentorship($plan->venture)?->mentor_id,
            'mentor_recommends' => null, 'mentor_note' => null, 'recommended_at' => null, 'decided_by' => null, 'decided_at' => null, 'decision_note' => null,
            'overdue_alerted_at' => null,
        ]);
        app(RecordAuditEvent::class)->handle('milestones.submitted', $milestone, [], ['position' => $milestone->position]);
        $url = '/milestones/'.$milestone->id;
        $venture = $plan->venture;
        if (($mentor = User::find($milestone->mentor_id)) !== null) {
            app(Notifier::class)->send($mentor, Category::Funding, $venture->name.' submitted evidence for milestone '.$milestone->position,
                'Please recommend whether to release it. Our team decides within '.self::DECISION_WORKING_DAYS.' working days.', $url, 'Review the evidence', urgent: true);
        }
        $this->tellStaff($venture->name.' submitted evidence for milestone '.$milestone->position, 'Decide by '.self::decideBy($milestone)->toFormattedDateString().'.', $url);
    }

    public function recommend(Milestone $milestone, User $mentor, bool $recommends, string $note): void
    {
        $this->guard($milestone->mentor_id === $mentor->id, 'Only the venture\'s mentor recommends.');
        $this->guard($milestone->status === 'submitted', 'This milestone is not waiting for a recommendation.');
        $milestone->update(['status' => 'recommended', 'mentor_recommends' => $recommends, 'mentor_note' => $note, 'recommended_at' => now()]);
        app(RecordAuditEvent::class)->handle('milestones.recommended', $milestone, [], ['recommends' => $recommends]);
        $this->tellStaff('Mentor '.($recommends ? 'recommends' : 'does not recommend').' releasing milestone '.$milestone->position.' of '.$milestone->plan->venture->name, $note, '/milestones/'.$milestone->id);
    }

    public function decide(Milestone $milestone, User $staff, bool $approve, string $note): void
    {
        $this->guard(Gate::forUser($staff)->allows('staff'), 'Only our team decides.');
        $this->guard(in_array($milestone->status, Milestone::UNDER_REVIEW, true), 'This milestone is not waiting for a decision.');
        $appeal = $milestone->status === 'appealed';
        $this->guard(! $appeal || $milestone->decided_by !== $staff->id, 'A different team member must decide the appeal.');
        $this->guard($approve || trim($note) !== '', 'Say why it is not approved, so the founders can respond.');

        $milestone->update([
            'status' => $approve ? 'approved' : 'rejected', 'decision_note' => $note, 'decided_at' => now(),
            $appeal ? 'appeal_decided_by' : 'decided_by' => $staff->id,
        ]);
        app(RecordAuditEvent::class)->handle($approve ? 'milestones.approved' : 'milestones.rejected', $milestone, [], ['appeal' => $appeal, 'note' => $note]);
        $venture = $milestone->plan->venture;
        foreach (ReviewNotifications::founders($venture) as $founder) {
            app(Notifier::class)->send($founder, Category::Funding,
                'Milestone '.$milestone->position.($approve ? ' approved: the money is being released' : ' was not approved'),
                $approve ? $note : $note.($appeal || $milestone->appealed_at !== null ? '' : ' You can send more evidence or appeal once to a different team member.'),
                '/milestones/'.$milestone->id, 'Open the milestone', urgent: ! $approve);
        }
        if ($approve) {
            $payments = EscrowPayment::with('partner', 'commitment.venture', 'commitment.user')->where('milestone_plan_id', $milestone->milestone_plan_id)
                ->whereIn('status', ['partly_released', 'release_due'])->get();
            foreach ($payments as $payment) {
                $this->escrow->releaseMilestone($payment, $milestone);
            }
        }
    }

    public function appeal(Milestone $milestone, User $founder, string $reason): void
    {
        $this->guard($milestone->status === 'rejected', 'Only a milestone that was not approved can be appealed.');
        $this->guard($milestone->appealed_at === null, 'This milestone has already been appealed once.');
        $milestone->update(['status' => 'appealed', 'appeal_reason' => $reason, 'appealed_at' => now(), 'overdue_alerted_at' => null]);
        app(RecordAuditEvent::class)->handle('milestones.appealed', $milestone, [], ['by' => $founder->id]);
        $this->tellStaff('Appeal: milestone '.$milestone->position.' of '.$milestone->plan->venture->name, 'A team member other than the one who decided must review it by '.self::decideBy($milestone)->toFormattedDateString().'.',
            '/milestones/'.$milestone->id, except: $milestone->decided_by);
    }

    /** Staff decide within five working days of the evidence (or the appeal). */
    public static function decideBy(Milestone $milestone): Carbon
    {
        $from = ($milestone->status === 'appealed' ? $milestone->appealed_at : $milestone->submitted_at) ?? now();

        return $from->copy()->timezone('Africa/Johannesburg')->addWeekdays(self::DECISION_WORKING_DAYS)->endOfDay();
    }

    /** The next milestone is at risk while the venture's monthly update is late. */
    public static function atRisk(Milestone $milestone): bool
    {
        if ($milestone->status !== 'pending' || $milestone->position === 1) {
            return false;
        }
        $venture = $milestone->plan->venture;
        $period = Updates::currentPeriod();

        return now()->gt(Updates::due($period)) && Updates::owes($venture, $period)
            && ! VentureUpdate::where('venture_id', $venture->id)->whereDate('period', $period)->exists();
    }

    /**
     * What the platform already knows about the venture's progress since a date: goals, monthly
     * updates, pilot results and confirmed hires.
     *
     * @return array{goals: list<array{title: string, progress: int, status: string}>, updates: array{count: int, onTime: int, revenue: int|null, customers: int|null, jobs: int|null}, pilots: list<array{title: string, outcome: string|null}>, hires: int}
     */
    public static function summary(Venture $venture, Carbon $since): array
    {
        $goals = $venture->team_id === null ? collect() : TeamGoal::where('team_id', $venture->team_id)->get();
        $updates = VentureUpdate::where('venture_id', $venture->id)->where('submitted_at', '>=', $since)->orderBy('period')->get();
        $latest = $updates->last();

        return [
            'goals' => $goals->map(fn (TeamGoal $g): array => ['title' => $g->title, 'progress' => $g->progress(), 'status' => $g->status()])->values()->all(),
            'updates' => ['count' => $updates->count(), 'onTime' => $updates->filter(fn (VentureUpdate $u): bool => $u->onTime())->count(),
                'revenue' => $latest?->revenue, 'customers' => $latest?->customers, 'jobs' => $latest?->jobs],
            'pilots' => Pilot::where('venture_id', $venture->id)->where('status', 'completed')->where('completed_at', '>=', $since)->get()
                ->map(fn (Pilot $p): array => ['title' => $p->title, 'outcome' => $p->outcome === null ? null : (Pilot::OUTCOMES[$p->outcome] ?? $p->outcome)])->values()->all(),
            'hires' => JobApplication::confirmedHires()->whereHas('job', fn ($q) => $q->where('venture_id', $venture->id))->where('updated_at', '>=', $since)->count(),
        ];
    }

    /** @return Collection<int, User> */
    public static function staff(?int $except = null): Collection
    {
        return User::role(['admin', 'moderator'])->when($except !== null, fn ($q) => $q->where('id', '!=', $except))->get()->values()->toBase();
    }

    private function tellStaff(string $title, ?string $body, string $url, ?int $except = null): void
    {
        foreach (self::staff($except) as $person) {
            app(Notifier::class)->send($person, Category::Funding, $title, $body, $url, 'Open the milestone');
        }
    }

    private function guard(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['milestone' => $message]);
        }
    }
}
