<?php

namespace App\Modules\Investing\Models;

use App\Models\User;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A lead investor's syndicate for one venture (S14). Backers' commitments carry the syndicate; their
 * money goes to escrow and the nominee partner holds the shares in one account for the syndicate.
 *
 * @property int $id
 * @property string $name
 * @property string|null $slug
 * @property int $venture_id
 * @property int $lead_id
 * @property int $target
 * @property int $minimum_ticket
 * @property string $carry_percent
 * @property string|null $terms
 * @property string $status draft, open, closed, invested or cancelled
 * @property Carbon|null $closes_at
 * @property int|null $club_proposal_id
 * @property int|null $nominee_partner_id
 * @property string|null $nominee_reference
 * @property Carbon|null $opened_at
 * @property Carbon|null $closed_at
 * @property string|null $cancel_reason
 * @property int|null $lead_amount what the lead puts in themselves (S15.5)
 * @property string|null $conflicts the lead's declared conflicts of interest
 * @property-read Venture $venture
 * @property-read User $lead
 * @property-read InvestmentPartner|null $nominee
 */
class Syndicate extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'open' => 'Open to backers', 'closed' => 'Closed to new backers', 'invested' => 'Invested', 'cancelled' => 'Cancelled'];

    protected $fillable = ['name', 'slug', 'venture_id', 'lead_id', 'target', 'minimum_ticket', 'carry_percent', 'terms', 'status', 'closes_at', 'club_proposal_id',
        'nominee_partner_id', 'nominee_reference', 'opened_at', 'closed_at', 'cancel_reason', 'lead_amount', 'conflicts'];

    protected function casts(): array
    {
        return ['closes_at' => 'datetime', 'opened_at' => 'datetime', 'closed_at' => 'datetime', 'target' => 'integer', 'minimum_ticket' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** @return BelongsTo<User, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_id');
    }

    /** @return BelongsTo<InvestmentPartner, $this> */
    public function nominee(): BelongsTo
    {
        return $this->belongsTo(InvestmentPartner::class, 'nominee_partner_id');
    }

    /** @return HasMany<Commitment, $this> */
    public function backings(): HasMany
    {
        return $this->hasMany(Commitment::class);
    }

    /** @return HasMany<SyndicateUpdate, $this> */
    public function updates(): HasMany
    {
        return $this->hasMany(SyndicateUpdate::class)->latest('id');
    }

    public function label(): string
    {
        return $this->name.' syndicate'.($this->nominee !== null ? ' (held by '.$this->nominee->name.')' : '');
    }

    public function carry(): string
    {
        return rtrim(rtrim(number_format((float) $this->carry_percent, 2, '.', ''), '0'), '.').'%';
    }
}
