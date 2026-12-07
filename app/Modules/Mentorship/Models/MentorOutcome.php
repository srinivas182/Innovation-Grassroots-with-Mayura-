<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An outcome a mentor reports themselves (shown separately from verified results).
 *
 * @property int $id
 * @property int $mentor_id
 * @property string $title
 * @property string|null $description
 * @property int|null $year
 * @property string|null $link
 */
class MentorOutcome extends Model
{
    protected $fillable = ['mentor_id', 'title', 'description', 'year', 'link'];
}
