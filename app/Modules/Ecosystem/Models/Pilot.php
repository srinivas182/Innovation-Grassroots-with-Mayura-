<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An application to a pilot brief, an invitation (challenge winners), or a running or finished pilot (S5-D1).
 *
 * @property int $id
 * @property int $organisation_id
 * @property int|null $pilot_brief_id
 * @property int|null $venture_id
 * @property int|null $team_id
 * @property int|null $challenge_submission_id
 * @property int|null $applied_by
 * @property string $title
 * @property string $status
 * @property string|null $proposal
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property string|null $outcome
 * @property string|null $summary
 * @property list<array{label: string, value: string}>|null $measures
 * @property int|null $rating
 * @property string|null $comment
 * @property int|null $agreement_document_id
 * @property bool $agreement_required
 * @property Carbon|null $created_at
 * @property-read Organisation $organisation
 * @property-read PilotBrief|null $brief
 * @property-read Venture|null $venture
 * @property-read Team|null $team
 */
class Pilot extends Model
{
    public const STATUSES = [
        'applied' => 'Applied', 'invited' => 'Invited', 'declined' => 'Not selected', 'running' => 'Running',
        'completed' => 'Completed', 'cancelled' => 'Cancelled',
    ];

    public const OUTCOMES = ['succeeded' => 'Met its goals', 'partly' => 'Partly met its goals', 'not_met' => 'Did not meet its goals'];

    protected $fillable = [
        'organisation_id', 'pilot_brief_id', 'venture_id', 'team_id', 'challenge_submission_id', 'applied_by', 'title', 'status', 'proposal',
        'started_at', 'completed_at', 'outcome', 'summary', 'measures', 'rating', 'comment', 'agreement_document_id', 'agreement_required',
    ];

    protected function casts(): array
    {
        return ['agreement_required' => 'boolean', 'started_at' => 'datetime', 'completed_at' => 'datetime', 'measures' => 'array', 'rating' => 'integer'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<PilotBrief, $this> */
    public function brief(): BelongsTo
    {
        return $this->belongsTo(PilotBrief::class, 'pilot_brief_id');
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return HasMany<PilotMilestone, $this> */
    public function milestones(): HasMany
    {
        return $this->hasMany(PilotMilestone::class)->orderBy('position')->orderBy('id');
    }

    /** The founders or team members who run the pilot on the venture's side. */
    public function isParticipant(User $user): bool
    {
        if ($this->venture !== null && $this->venture->isFounder($user)) {
            return true;
        }

        return $this->team !== null && $this->team->members()->where('users.id', $user->id)->exists();
    }

    public function name(): string
    {
        return $this->venture->name ?? $this->team->name ?? 'Unknown';
    }
}
