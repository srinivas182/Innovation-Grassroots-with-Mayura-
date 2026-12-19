<?php

namespace App\Modules\Ecosystem\Rewards;

use App\Modules\Ecosystem\Models\Organisation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * S22.4 One chapter's payouts for one month.
 *
 * @property int $id
 * @property int $organisation_id
 * @property-read Organisation|null $sponsor
 * @property int|null $sponsor_organisation_id S23.2
 * @property string $month Y-m
 * @property string $status draft, approved or completed
 * @property int $total
 * @property string|null $sponsor_name
 * @property int $cents_per_point
 * @property int $monthly_cap
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property-read Organisation $organisation
 * @property-read Collection<int, PayoutLine> $lines
 */
class PayoutRun extends Model
{
    protected $fillable = ['organisation_id', 'sponsor_organisation_id', 'month', 'status', 'total', 'sponsor_name', 'cents_per_point', 'monthly_cap', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'total' => 'integer'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<Organisation, $this> */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'sponsor_organisation_id');
    }

    /** @return HasMany<PayoutLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PayoutLine::class);
    }

    public function label(): string
    {
        return Carbon::createFromFormat('Y-m', $this->month)?->format('F Y') ?? $this->month;
    }
}
