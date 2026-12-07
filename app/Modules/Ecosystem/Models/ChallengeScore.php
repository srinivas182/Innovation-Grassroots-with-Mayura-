<?php

namespace App\Modules\Ecosystem\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One judge's scores (1–10 per criterion) for one submission, with the weighted total.
 *
 * @property int $id
 * @property int $challenge_submission_id
 * @property int $judge_id
 * @property array<int, int> $scores
 * @property string $total
 * @property string|null $comment
 */
class ChallengeScore extends Model
{
    protected $fillable = ['challenge_submission_id', 'judge_id', 'scores', 'total', 'comment'];

    protected function casts(): array
    {
        return ['scores' => 'array', 'total' => 'decimal:2'];
    }

    /**
     * @param  list<array{name: string, weight: int}>  $criteria
     * @param  array<int, int>  $scores
     */
    public static function weighted(array $criteria, array $scores): float
    {
        $weights = array_sum(array_column($criteria, 'weight'));
        if ($weights <= 0) {
            return 0.0;
        }
        $sum = 0;
        foreach ($criteria as $i => $c) {
            $sum += ($scores[$i] ?? 0) * $c['weight'];
        }

        return round($sum / $weights, 2);
    }
}
