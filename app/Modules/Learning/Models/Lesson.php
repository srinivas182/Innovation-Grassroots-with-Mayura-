<?php

namespace App\Modules\Learning\Models;

use App\Modules\Learning\Enums\LessonType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $course_id
 * @property int $position
 * @property string $title
 * @property LessonType $type
 * @property string|null $body
 * @property string|null $video_url
 * @property string|null $summary
 * @property int $minutes
 * @property-read Course $course
 */
class Lesson extends Model
{
    protected $fillable = ['course_id', 'position', 'title', 'type', 'body', 'video_url', 'summary', 'minutes'];

    protected function casts(): array
    {
        return ['type' => LessonType::class];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return HasMany<QuizQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('position')->orderBy('id');
    }
}
