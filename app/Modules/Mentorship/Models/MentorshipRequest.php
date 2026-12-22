<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A team's application to a mentor (ST-08).
 *
 * @property int $id
 * @property int $team_id
 * @property int $mentor_id
 * @property int|null $venture_id
 * @property int $submitted_by
 * @property string $status
 * @property string|null $closed_reason
 * @property Carbon|null $updated_at
 * @property string $pitch
 * @property string|null $video_url
 * @property int $match_score
 * @property string|null $question
 * @property string|null $answer
 * @property string|null $decline_reason
 * @property string|null $decline_note
 * @property Carbon $submitted_at
 * @property Carbon $expires_at
 * @property Carbon|null $responded_at
 * @property array<string, mixed>|null $offer_terms
 * @property bool $guardian_required
 * @property Carbon|null $guardian_approved_at
 * @property-read Team $team
 * @property-read User $mentor
 * @property-read Venture|null $venture
 */
class MentorshipRequest extends Model
{
    /** Statuses that count towards the three-open-applications limit and that a mentor can act on. */
    public const OPEN = ['open', 'question', 'waitlisted'];

    public const MAX_OPEN = 3;

    /** S29 Applications that use one of the three places. A waitlist place does not: the team may apply elsewhere meanwhile. */
    public const COUNTS_TO_LIMIT = ['open', 'question'];

    /** S29 Why an application closed without this mentor's decision. */
    public const CLOSED_REASONS = ['matched' => 'Team found another mentor', 'withdrawn' => 'Team withdrew it', 'lapsed' => 'No reply within 7 days'];

    public const REPLY_DAYS = 7;

    public const DECLINE_REASONS = [
        'not_my_sector' => 'Outside my sector or expertise',
        'not_ready' => 'Not ready yet: finish the Foundation steps first',
        'needs_detail' => 'Needs more detail about the problem and customers',
        'no_capacity' => 'No capacity right now',
        'other' => 'Other',
    ];

    protected $fillable = ['closed_reason',
        'team_id', 'mentor_id', 'venture_id', 'submitted_by', 'status', 'pitch', 'video_url', 'match_score', 'question', 'answer',
        'decline_reason', 'decline_note', 'submitted_at', 'expires_at', 'responded_at', 'offer_terms', 'guardian_required', 'guardian_approved_at',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'expires_at' => 'datetime', 'responded_at' => 'datetime', 'offer_terms' => 'array',
            'guardian_required' => 'boolean', 'guardian_approved_at' => 'datetime'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, $this> */
    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** Place in the mentor's waitlist (1 = next). */
    public function waitlistPosition(): ?int
    {
        if ($this->status !== 'waitlisted') {
            return null;
        }

        return self::where('mentor_id', $this->mentor_id)->where('status', 'waitlisted')
            ->where(fn ($q) => $q->where('submitted_at', '<', $this->submitted_at)
                ->orWhere(fn ($same) => $same->where('submitted_at', $this->submitted_at)->where('id', '<=', $this->id)))
            ->count();
    }
}
