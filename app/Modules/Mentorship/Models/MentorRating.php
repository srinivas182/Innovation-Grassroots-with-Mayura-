<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * S19.3 A team member's rating of their mentoring (1 to 5), at most once a month each.
 *
 * @property int $id
 * @property int $mentorship_id
 * @property int $user_id
 * @property int $score
 * @property string|null $comment
 */
class MentorRating extends Model
{
    public const EVERY_DAYS = 30;

    protected $fillable = ['mentorship_id', 'user_id', 'score', 'comment'];

    protected function casts(): array
    {
        return ['score' => 'integer'];
    }
}
