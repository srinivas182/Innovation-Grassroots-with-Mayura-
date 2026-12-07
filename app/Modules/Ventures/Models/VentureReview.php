<?php

namespace App\Modules\Ventures\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A due-diligence review of a venture's pitch. A venture is listed for investors only after approval.
 *
 * @property int $id
 * @property int $venture_id
 * @property int|null $pitch_id
 * @property int $round
 * @property string $status
 * @property int|null $submitted_by
 * @property int|null $assigned_to
 * @property string|null $risk_grade
 * @property string|null $thesis
 * @property Carbon $submitted_at
 * @property Carbon $due_at
 * @property Carbon|null $late_alerted_at
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property-read Venture $venture
 * @property-read Pitch|null $pitch
 * @property-read User|null $assignee
 */
class VentureReview extends Model
{
    protected $fillable = [
        'venture_id', 'pitch_id', 'round', 'status', 'submitted_by', 'assigned_to', 'risk_grade', 'thesis', 'submitted_at', 'due_at',
        'late_alerted_at', 'decided_by', 'decided_at', 'decision_note',
    ];

    public const ACTIVE = ['queued', 'in_review'];

    public const GRADES = [
        'A' => 'A: low risk', 'B' => 'B: moderate risk', 'C' => 'C: higher risk', 'D' => 'D: high risk', 'E' => 'E: very high risk',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'due_at' => 'datetime', 'late_alerted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    public function isLate(): bool
    {
        return $this->isActive() && $this->due_at->isPast();
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** @return BelongsTo<Pitch, $this> */
    public function pitch(): BelongsTo
    {
        return $this->belongsTo(Pitch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<ReviewItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ReviewItem::class)->orderBy('id');
    }

    /** @return HasMany<ReviewMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ReviewMessage::class)->orderBy('id');
    }
}
