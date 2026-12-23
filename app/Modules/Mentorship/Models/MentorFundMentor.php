<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S44 A mentor in a fund. The mentor accepts the invitation first; a mentor is active in one fund at a time, so it is
 * always clear whose name a stake goes under.
 *
 * @property int $id
 * @property int $mentor_fund_id
 * @property int $mentor_id
 * @property string $status
 * @property int|null $invited_by
 * @property Carbon|null $joined_at
 * @property Carbon|null $created_at
 * @property-read MentorFund $fund
 * @property-read User $mentor
 */
class MentorFundMentor extends Model
{
    protected $fillable = ['mentor_fund_id', 'mentor_id', 'status', 'invited_by', 'joined_at'];

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }

    /** @return BelongsTo<MentorFund, $this> */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(MentorFund::class, 'mentor_fund_id');
    }

    /** @return BelongsTo<User, $this> */
    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }
}
