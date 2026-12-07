<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use App\Modules\Ecosystem\Enums\FundingType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $provider
 * @property FundingType $type
 * @property string $summary
 * @property string|null $description
 * @property int|null $amount_min
 * @property int|null $amount_max
 * @property int|null $min_age
 * @property int|null $max_age
 * @property list<string>|null $provinces
 * @property list<string>|null $sectors
 * @property list<string>|null $stages
 * @property string|null $ownership
 * @property Carbon|null $deadline
 * @property bool $always_open
 * @property string $url
 * @property list<string>|null $checklist
 * @property bool $published
 * @property Carbon|null $last_checked_on
 */
class FundingProgramme extends Model
{
    protected $fillable = [
        'slug', 'name', 'provider', 'type', 'summary', 'description', 'amount_min', 'amount_max', 'min_age', 'max_age',
        'provinces', 'sectors', 'stages', 'ownership', 'deadline', 'always_open', 'url', 'checklist', 'published', 'last_checked_on',
    ];

    protected function casts(): array
    {
        return [
            'type' => FundingType::class, 'provinces' => 'array', 'sectors' => 'array', 'stages' => 'array', 'checklist' => 'array',
            'deadline' => 'date', 'always_open' => 'boolean', 'published' => 'boolean', 'last_checked_on' => 'date',
        ];
    }

    /** @return HasMany<FundingApplication, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(FundingApplication::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Published and not yet closed.
     *
     * @param  Builder<FundingProgramme>  $query
     * @return Builder<FundingProgramme>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('published', true)->where(fn (Builder $q) => $q->whereNull('deadline')->orWhereDate('deadline', '>=', today()));
    }

    /** Whether the person's age and province fit this programme. */
    public function fits(User $user, ?string $province): bool
    {
        $age = $user->date_of_birth?->age;
        if ($age !== null && (($this->min_age !== null && $age < $this->min_age) || ($this->max_age !== null && $age > $this->max_age))) {
            return false;
        }

        return $this->provinces === null || $this->provinces === [] || ($province !== null && in_array($province, $this->provinces, true));
    }
}
