<?php

namespace App\Modules\Investing\Milestones;

use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * S15.1 Milestone plans: when one is required (decision 1), the limits (decision 2), and locking
 * the plan once anyone has committed, so investors always commit to the plan they saw.
 */
class Milestones
{
    public const THRESHOLD = 500000;

    public const MAX = 4;

    public const FIRST_MAX_PERCENT = 50;

    public static function required(Venture $venture): bool
    {
        return Partners::escrowActive() && (int) Pitch::where('venture_id', $venture->id)->value('amount') >= self::THRESHOLD;
    }

    /** The plan investors commit to: the published one that has not ended. */
    public static function published(Venture $venture): ?MilestonePlan
    {
        return MilestonePlan::with('milestones')->where('venture_id', $venture->id)->where('status', 'published')->latest('id')->first();
    }

    /** The plan founders are editing, or the published one. */
    public static function current(Venture $venture): ?MilestonePlan
    {
        return MilestonePlan::with('milestones')->where('venture_id', $venture->id)->whereIn('status', ['draft', 'published'])->latest('id')->first();
    }

    /** Why investors cannot commit yet, or null. */
    public static function blocksCommitments(Venture $venture): ?string
    {
        return self::required($venture) && self::published($venture) === null
            ? 'The founders are publishing their milestone plan. You can commit once it is published.' : null;
    }

    public static function locked(Venture $venture): bool
    {
        return Commitment::where('venture_id', $venture->id)->whereIn('status', ['awaiting_signature', 'signed', 'countersigned', 'closed'])->exists();
    }

    /**
     * Saves the founders' plan. Milestone 1 is "Round verified" (no evidence, no date); the rest have
     * evidence and a target date; shares add up to 100%.
     *
     * @param  list<array{title: string, evidence_required: string, percent: float|int|string, due_on?: string|null}>  $rows
     */
    public static function save(Venture $venture, array $rows, bool $publish): MilestonePlan
    {
        if (self::locked($venture)) {
            throw ValidationException::withMessages(['milestones' => 'Investors have committed to this plan, so it can no longer change.']);
        }
        $total = array_sum(array_map(fn (array $r): float => (float) $r['percent'], $rows));
        $errors = match (true) {
            count($rows) < 2 || count($rows) > self::MAX => 'Use between 2 and '.self::MAX.' milestones, including "Round verified".',
            (float) $rows[0]['percent'] > self::FIRST_MAX_PERCENT => 'At most '.self::FIRST_MAX_PERCENT.'% can be released when the round is verified.',
            abs($total - 100) > 0.001 => 'The shares must add up to 100% (now '.rtrim(rtrim(number_format($total, 2, '.', ''), '0'), '.').'%).',
            default => null,
        };
        if ($errors !== null) {
            throw ValidationException::withMessages(['milestones' => $errors]);
        }
        $previous = null;
        foreach (array_slice($rows, 1) as $row) {
            $due = $row['due_on'] ?? null;
            if ($due === null || $due === '' || strtotime($due) <= time() || ($previous !== null && strtotime($due) <= strtotime($previous))) {
                throw ValidationException::withMessages(['milestones' => 'Each milestone after the first needs a target date in the future, later than the one before.']);
            }
            $previous = $due;
        }

        return DB::transaction(function () use ($venture, $rows, $publish): MilestonePlan {
            $plan = self::current($venture) ?? MilestonePlan::create(['venture_id' => $venture->id]);
            $plan->milestones()->delete();
            foreach ($rows as $i => $row) {
                $plan->milestones()->create([
                    'position' => $i + 1, 'title' => $i === 0 ? 'Round verified' : $row['title'],
                    'evidence_required' => $i === 0 ? 'Our team verifies the round close.' : $row['evidence_required'],
                    'percent' => $row['percent'], 'due_on' => $i === 0 ? null : $row['due_on'],
                ]);
            }
            $plan->update($publish ? ['status' => 'published', 'published_at' => now()] : ['status' => 'draft']);
            app(RecordAuditEvent::class)->handle($publish ? 'milestones.published' : 'milestones.saved', $venture, [], ['milestones' => count($rows)]);

            return $plan->fresh('milestones') ?? $plan;
        });
    }

    /**
     * The plan as investors and founders see it.
     *
     * @return array{status: string, publishedOn: string|null, milestones: list<array{id: int, position: int, title: string, evidence: string, percent: float, dueOn: string|null, status: string, statusLabel: string, atRisk: bool, decideBy: string|null, releasedOn: string|null}>}|null
     */
    public static function present(?MilestonePlan $plan): ?array
    {
        if ($plan === null) {
            return null;
        }

        return [
            'status' => $plan->status, 'publishedOn' => $plan->published_at?->toFormattedDateString(),
            'milestones' => $plan->milestones->map(fn (Milestone $m): array => [
                'id' => $m->id, 'position' => $m->position, 'title' => $m->title, 'evidence' => $m->evidence_required, 'percent' => (float) $m->percent,
                'dueOn' => $m->due_on?->toFormattedDateString(), 'status' => $m->status, 'statusLabel' => Milestone::STATUSES[$m->status] ?? $m->status,
                // S15.2 Tracker: at risk while the monthly update is late; when staff must decide; when it was released.
                'atRisk' => $plan->status === 'published' && MilestoneReviews::atRisk($m),
                'decideBy' => in_array($m->status, Milestone::UNDER_REVIEW, true) ? MilestoneReviews::decideBy($m)->toFormattedDateString() : null,
                'releasedOn' => $m->released_at?->toFormattedDateString(),
            ])->values()->all(),
        ];
    }
}
