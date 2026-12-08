<?php

namespace App\Modules\Investing\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * S9-C1 A proposal that the club backs a listed venture.
 *
 * @property int $id
 * @property int $investment_club_id
 * @property int $venture_id
 * @property int|null $proposed_by
 * @property int $amount
 * @property string $rationale
 * @property string $status
 * @property Carbon $closes_at
 * @property Carbon|null $decided_at
 * @property string|null $outcome_note
 * @property Carbon|null $created_at
 * @property-read InvestmentClub $club
 * @property-read Venture $venture
 * @property-read User|null $proposer
 */
class ClubProposal extends Model
{
    public const VOTES = ['yes' => 'For', 'no' => 'Against', 'abstain' => 'Abstain'];

    protected $table = 'investment_club_proposals';

    protected $fillable = ['investment_club_id', 'venture_id', 'proposed_by', 'amount', 'rationale', 'status', 'closes_at', 'decided_at', 'outcome_note'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'closes_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<InvestmentClub, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(InvestmentClub::class, 'investment_club_id');
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** @return BelongsTo<User, $this> */
    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    /** @return HasMany<ClubVote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(ClubVote::class, 'investment_club_proposal_id');
    }
}
