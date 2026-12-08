<?php

namespace App\Modules\Investing\Models;

use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A closed round with its new cap table (S6-C2). Staff check it; a verified round counts on
 * mentor and investor portfolios and in impact figures.
 *
 * @property int $id
 * @property int $venture_id
 * @property string $status
 * @property string $price_per_share
 * @property list<array{name: string, shares: int}> $holders_before
 * @property list<array{name: string, amount: int}>|null $other_investors
 * @property list<array{name: string, before: int, new: int, total: int, percent: float, investor_id: int|null, amount: int, syndicate_id?: int}> $cap_table
 * @property int $total_raised
 * @property int|null $closed_by
 * @property Carbon $closed_at
 * @property int|null $verified_by
 * @property Carbon|null $verified_at
 * @property string|null $verification_note
 * @property-read Venture $venture
 */
class FundingRound extends Model
{
    protected $fillable = ['venture_id', 'status', 'price_per_share', 'holders_before', 'other_investors', 'cap_table', 'total_raised', 'closed_by', 'closed_at', 'verified_by', 'verified_at', 'verification_note'];

    protected function casts(): array
    {
        return ['holders_before' => 'array', 'other_investors' => 'array', 'cap_table' => 'array', 'closed_at' => 'datetime', 'verified_at' => 'datetime', 'total_raised' => 'integer'];
    }

    /** @param Builder<FundingRound> $query */
    public function scopeVerified(Builder $query): void
    {
        $query->where('status', 'verified');
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** @return HasMany<Commitment, $this> */
    public function commitments(): HasMany
    {
        return $this->hasMany(Commitment::class, 'round_id');
    }
}
