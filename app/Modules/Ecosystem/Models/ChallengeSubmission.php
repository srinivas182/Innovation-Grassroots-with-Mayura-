<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use App\Modules\Mentorship\Models\Team;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An entry to a challenge, time-stamped with a SHA-256 fingerprint of its content.
 *
 * @property int $id
 * @property int $challenge_id
 * @property int $user_id
 * @property int|null $team_id
 * @property string $title
 * @property string $summary
 * @property string $details
 * @property string|null $link
 * @property string $fingerprint
 * @property Carbon $submitted_at
 * @property string $status
 * @property string|null $pathway
 * @property string|null $pathway_note
 * @property-read Challenge $challenge
 * @property-read User $user
 * @property-read Team|null $team
 */
class ChallengeSubmission extends Model
{
    protected $fillable = ['challenge_id', 'user_id', 'team_id', 'title', 'summary', 'details', 'link', 'fingerprint', 'submitted_at', 'status', 'pathway', 'pathway_note'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime'];
    }

    /** The fingerprint proves what was submitted, and when, without storing anything extra. */
    public static function fingerprint(int $challengeId, int $userId, string $title, string $summary, string $details, ?string $link, string $submittedAt): string
    {
        return hash('sha256', implode("\n", [$challengeId, $userId, $submittedAt, $title, $summary, $details, (string) $link]));
    }

    public function verify(): bool
    {
        return hash_equals($this->fingerprint, self::fingerprint($this->challenge_id, $this->user_id, $this->title, $this->summary, $this->details, $this->link, $this->submitted_at->toIso8601String()));
    }

    /** @return BelongsTo<Challenge, $this> */
    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return HasMany<ChallengeScore, $this> */
    public function scores(): HasMany
    {
        return $this->hasMany(ChallengeScore::class);
    }

    /** Mean of each judge's weighted total (0–10), or null with no scores yet. */
    public function averageScore(): ?float
    {
        $totals = $this->relationLoaded('scores') ? $this->scores->pluck('total') : $this->scores()->pluck('total');

        return $totals->isEmpty() ? null : round((float) $totals->avg(), 2);
    }
}
