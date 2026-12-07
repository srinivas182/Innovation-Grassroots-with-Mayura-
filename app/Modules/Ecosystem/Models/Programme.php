<?php

namespace App\Modules\Ecosystem\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $organisation_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property bool $published
 * @property-read Organisation $organisation
 */
class Programme extends Model
{
    protected $fillable = ['organisation_id', 'name', 'slug', 'description', 'published'];

    protected function casts(): array
    {
        return ['published' => 'boolean'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return HasMany<Cohort, $this> */
    public function cohorts(): HasMany
    {
        return $this->hasMany(Cohort::class)->orderByDesc('starts_on');
    }
}
