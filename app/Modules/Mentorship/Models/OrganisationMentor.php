<?php

namespace App\Modules\Mentorship\Models;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S19.3 A mentor in a support organisation's community: invited, active or left.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $mentor_id
 * @property string $status
 * @property int|null $invited_by
 * @property Carbon|null $joined_at
 */
class OrganisationMentor extends Model
{
    public const INVITED = 'invited';

    public const ACTIVE = 'active';

    public const LEFT = 'left';

    protected $fillable = ['organisation_id', 'mentor_id', 'status', 'invited_by', 'joined_at'];

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }

    /** @return BelongsTo<Organisation, $this> */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }
}
