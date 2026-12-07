<?php

namespace App\Modules\Ecosystem\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An organisation's call for a pilot (S5-D1).
 *
 * @property int $id
 * @property int $organisation_id
 * @property int|null $created_by
 * @property string $title
 * @property string $slug
 * @property string $problem
 * @property string $success
 * @property int|null $budget
 * @property int $duration_weeks
 * @property string|null $sector
 * @property string|null $province
 * @property Carbon $closes_at
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property-read Organisation $organisation
 */
class PilotBrief extends Model
{
    protected $fillable = ['organisation_id', 'created_by', 'title', 'slug', 'problem', 'success', 'budget', 'duration_weeks', 'sector', 'province', 'closes_at', 'published_at'];

    protected function casts(): array
    {
        return ['closes_at' => 'datetime', 'published_at' => 'datetime', 'budget' => 'integer', 'duration_weeks' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @param Builder<PilotBrief> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('closes_at', '>', now());
    }

    public function isOpen(): bool
    {
        return $this->published_at !== null && $this->closes_at->isFuture();
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return HasMany<Pilot, $this> */
    public function pilots(): HasMany
    {
        return $this->hasMany(Pilot::class);
    }
}
