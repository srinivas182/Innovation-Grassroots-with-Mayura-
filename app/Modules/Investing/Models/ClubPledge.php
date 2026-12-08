<?php

namespace App\Modules\Investing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S9-C1 What a member says they intend to put towards the club's investments. A record only:
 * no money is collected or held.
 *
 * @property int $id
 * @property int $investment_club_id
 * @property int $user_id
 * @property int $amount
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property-read User $user
 */
class ClubPledge extends Model
{
    protected $table = 'investment_club_pledges';

    protected $fillable = ['investment_club_id', 'user_id', 'amount', 'note'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
