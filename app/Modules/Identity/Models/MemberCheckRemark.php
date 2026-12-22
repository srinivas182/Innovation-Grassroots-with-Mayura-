<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S28 A staff remark on one step of a member's verification. Staff only; never shown to the member.
 *
 * @property int $id
 * @property int $member_check_id
 * @property string $step
 * @property int|null $user_id
 * @property string $body
 * @property Carbon|null $created_at
 * @property-read User|null $author
 */
class MemberCheckRemark extends Model
{
    protected $fillable = ['member_check_id', 'step', 'user_id', 'body'];

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
