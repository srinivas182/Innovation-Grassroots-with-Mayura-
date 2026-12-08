<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A short check-in at day 7 or day 30 after someone joins (S11.2).
 *
 * @property int $id
 * @property int $user_id
 * @property int $day
 * @property int|null $score how likely to recommend, 0 to 10
 * @property string|null $hard
 * @property string|null $wish
 * @property Carbon|null $answered_at
 * @property Carbon|null $dismissed_at
 * @property Carbon $created_at
 * @property-read User $user
 */
class CheckinSurvey extends Model
{
    public const DAYS = [7, 30];

    protected $fillable = ['user_id', 'day', 'score', 'hard', 'wish', 'answered_at', 'dismissed_at'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime', 'dismissed_at' => 'datetime', 'score' => 'integer', 'day' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('answered_at')->whereNull('dismissed_at');
    }

    /**
     * Net promoter score from answered check-ins: % scoring 9–10 minus % scoring 0–6.
     *
     * @param  list<int>  $scores
     */
    public static function nps(array $scores): ?int
    {
        if ($scores === []) {
            return null;
        }
        $promoters = count(array_filter($scores, fn (int $s): bool => $s >= 9));
        $detractors = count(array_filter($scores, fn (int $s): bool => $s <= 6));

        return (int) round(($promoters - $detractors) / count($scores) * 100);
    }
}
