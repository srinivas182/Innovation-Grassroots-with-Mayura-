<?php

namespace App\Modules\Learning\Models;

use App\Modules\Learning\Enums\CourseLevel;
use App\Modules\Learning\Enums\CourseTrack;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property string|null $summary
 * @property CourseTrack $track
 * @property CourseLevel $level
 * @property string $language
 * @property int $minutes
 * @property int $position
 * @property Carbon|null $published_at
 */
class Course extends Model
{
    protected $fillable = ['slug', 'title', 'summary', 'track', 'level', 'language', 'minutes', 'position', 'created_by', 'published_at'];

    protected function casts(): array
    {
        return ['track' => CourseTrack::class, 'level' => CourseLevel::class, 'published_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return HasMany<Lesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * @param  Builder<Course>  $query
     * @return Builder<Course>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at');
    }

    /** True when no lesson needs video: safe on a small data bundle. */
    public function isLowData(): bool
    {
        return $this->lessons->every(fn (Lesson $l): bool => $l->video_url === null || $l->summary !== null);
    }
}
