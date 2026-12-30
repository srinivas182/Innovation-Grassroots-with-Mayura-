<?php

namespace App\Modules\Ventures\Models;

use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\Organisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * S60 An incubator's intake that approved ventures can apply to. HQ's own incubation is an organisation like any other.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int|null $cohort_id
 * @property string $title
 * @property string $description
 * @property list<string>|null $sectors
 * @property int|null $seats
 * @property Carbon|null $closes_on
 * @property string $status open|closed
 * @property int|null $created_by
 * @property-read Organisation $organisation
 * @property-read Cohort|null $cohort
 */
class IncubationIntake extends Model
{
    protected $fillable = ['organisation_id', 'cohort_id', 'title', 'description', 'sectors', 'seats', 'closes_on', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['sectors' => 'array', 'closes_on' => 'date'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<Cohort, $this> */
    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    /** @return HasMany<IncubationApplication, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(IncubationApplication::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open' && ($this->closes_on === null || $this->closes_on->endOfDay()->isFuture());
    }
}
