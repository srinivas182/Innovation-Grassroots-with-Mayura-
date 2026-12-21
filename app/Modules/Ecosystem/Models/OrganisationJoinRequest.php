<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S25 Part B Someone asked, at sign-up, to belong to an organisation: a mentor to a support organisation or service
 * provider, a student to their university, college, incubator or hub. The organisation's admins approve or decline.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $user_id
 * @property string $kind
 * @property string $status
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property-read Organisation $organisation
 * @property-read User $user
 */
class OrganisationJoinRequest extends Model
{
    public const MENTOR = 'mentor';

    public const STUDENT = 'student';

    public const REQUESTED = 'requested';

    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    protected $fillable = ['organisation_id', 'user_id', 'kind', 'status', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
