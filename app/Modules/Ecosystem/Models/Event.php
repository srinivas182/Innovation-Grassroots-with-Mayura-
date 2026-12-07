<?php

namespace App\Modules\Ecosystem\Models;

use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An event or demo day (S6-D2). Recordings are links only (decision 4).
 *
 * @property int $id
 * @property int|null $organisation_id
 * @property int|null $created_by
 * @property string $title
 * @property string $slug
 * @property string $kind
 * @property string $description
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string|null $location
 * @property bool $online
 * @property string|null $stream_url
 * @property int|null $capacity
 * @property string|null $recording_url
 * @property Carbon|null $published_at
 * @property-read Organisation|null $organisation
 * @property-read Collection<int, Venture> $ventures
 */
class Event extends Model
{
    public const KINDS = ['demo_day' => 'Demo day', 'workshop' => 'Workshop', 'webinar' => 'Webinar', 'meetup' => 'Meet-up'];

    /** YouTube or Vimeo links only. */
    public const RECORDING_PATTERN = '/^https:\/\/(www\.)?(youtube\.com\/(watch\?v=|live\/)|youtu\.be\/|vimeo\.com\/)[\w\-?=&\/]+$/';

    protected $fillable = ['organisation_id', 'created_by', 'title', 'slug', 'kind', 'description', 'starts_at', 'ends_at', 'location', 'online', 'stream_url', 'capacity', 'recording_url', 'published_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'published_at' => 'datetime', 'online' => 'boolean', 'capacity' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @param Builder<Event> $query */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return HasMany<EventRegistration, $this> */
    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    /** @return BelongsToMany<Venture, $this> */
    public function ventures(): BelongsToMany
    {
        return $this->belongsToMany(Venture::class, 'event_pitches')->withPivot('position')->orderByPivot('position');
    }

    public function isFull(): bool
    {
        return $this->capacity !== null && $this->registrations()->where('status', 'registered')->count() >= $this->capacity;
    }
}
