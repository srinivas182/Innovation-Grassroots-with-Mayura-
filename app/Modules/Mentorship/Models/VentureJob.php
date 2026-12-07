<?php

namespace App\Modules\Mentorship\Models;

use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An internship, learnership or job at a venture (S6-B2).
 *
 * @property int $id
 * @property int $venture_id
 * @property int|null $posted_by
 * @property string $title
 * @property string $slug
 * @property string $kind
 * @property string $description
 * @property int $pay_amount
 * @property string $pay_period
 * @property string|null $province
 * @property bool $remote
 * @property list<string>|null $skills
 * @property string|null $seta
 * @property Carbon $closes_on
 * @property string $status
 * @property Carbon|null $created_at
 * @property-read Venture $venture
 */
class VentureJob extends Model
{
    public const KINDS = ['internship' => 'Internship', 'learnership' => 'Learnership', 'part_time' => 'Part-time job', 'full_time' => 'Full-time job'];

    public const PERIODS = ['hour' => 'per hour', 'month' => 'per month', 'once' => 'once-off'];

    protected $fillable = ['venture_id', 'posted_by', 'title', 'slug', 'kind', 'description', 'pay_amount', 'pay_period', 'province', 'remote', 'skills', 'seta', 'closes_on', 'status'];

    protected function casts(): array
    {
        return ['remote' => 'boolean', 'skills' => 'array', 'closes_on' => 'date', 'pay_amount' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @param Builder<VentureJob> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', 'open')->whereDate('closes_on', '>=', today());
    }

    public function isOpen(): bool
    {
        return $this->status === 'open' && ! $this->closes_on->endOfDay()->isPast();
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** @return HasMany<JobApplication, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }
}
