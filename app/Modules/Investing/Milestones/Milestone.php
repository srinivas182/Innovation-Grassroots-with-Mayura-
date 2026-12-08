<?php

namespace App\Modules\Investing\Milestones;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One stage of a milestone plan (S15). Milestone 1 is always "Round verified".
 *
 * @property int $id
 * @property int $milestone_plan_id
 * @property int $position
 * @property string $title
 * @property string $evidence_required
 * @property string $percent
 * @property Carbon|null $due_on
 * @property string $status
 * @property bool $extended
 * @property string|null $evidence_text
 * @property int|null $evidence_document_id
 * @property array{goals: list<array{title: string, progress: int, status: string}>, updates: array{count: int, onTime: int, revenue: int|null, customers: int|null, jobs: int|null}, pilots: list<array{title: string, outcome: string|null}>, hires: int}|null $evidence_summary
 * @property Carbon|null $submitted_at
 * @property int|null $submitted_by
 * @property int|null $mentor_id
 * @property bool|null $mentor_recommends
 * @property string|null $mentor_note
 * @property Carbon|null $recommended_at
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property string|null $appeal_reason
 * @property Carbon|null $appealed_at
 * @property int|null $appeal_decided_by
 * @property Carbon|null $released_at
 * @property Carbon|null $overdue_alerted_at
 * @property Carbon|null $at_risk_alerted_at
 * @property Carbon|null $vote_opened_at
 * @property Carbon|null $vote_closes_at
 * @property string|null $vote_result extend or refund (S15.3)
 * @property-read MilestonePlan $plan
 */
class Milestone extends Model
{
    public const STATUSES = [
        'pending' => 'Not yet due', 'submitted' => 'Evidence submitted', 'recommended' => 'Recommended by the mentor', 'rejected' => 'Not approved',
        'appealed' => 'Appealed', 'approved' => 'Approved, release in progress', 'released' => 'Released', 'voting' => 'Investors voting', 'refunded' => 'Refunded',
    ];

    protected $fillable = ['milestone_plan_id', 'position', 'title', 'evidence_required', 'percent', 'due_on', 'status', 'extended', 'evidence_text', 'evidence_document_id', 'evidence_summary',
        'submitted_at', 'submitted_by', 'mentor_id', 'mentor_recommends', 'mentor_note', 'recommended_at', 'decided_by', 'decided_at', 'decision_note', 'appeal_reason', 'appealed_at',
        'appeal_decided_by', 'released_at', 'overdue_alerted_at', 'at_risk_alerted_at', 'vote_opened_at', 'vote_closes_at', 'vote_result'];

    /** Waiting for staff to decide. */
    public const UNDER_REVIEW = ['submitted', 'recommended', 'appealed'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'extended' => 'boolean', 'position' => 'integer', 'evidence_summary' => 'array', 'mentor_recommends' => 'boolean', 'submitted_at' => 'datetime',
            'recommended_at' => 'datetime', 'decided_at' => 'datetime', 'appealed_at' => 'datetime', 'released_at' => 'datetime', 'overdue_alerted_at' => 'datetime', 'at_risk_alerted_at' => 'datetime',
            'vote_opened_at' => 'datetime', 'vote_closes_at' => 'datetime'];
    }

    /** @return BelongsTo<MilestonePlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(MilestonePlan::class, 'milestone_plan_id');
    }

    /** This milestone's share of an amount, in whole rand. */
    public function shareOf(int $amount): int
    {
        return (int) round($amount * (float) $this->percent / 100);
    }
}
