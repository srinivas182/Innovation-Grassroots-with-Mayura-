<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $cohort_id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $email
 * @property string|null $mobile
 * @property string $status
 * @property Carbon|null $completed_at
 * @property Carbon|null $invited_at
 * @property Carbon|null $joined_at
 * @property-read User|null $user
 * @property-read Cohort|null $cohort
 */
class CohortParticipant extends Model
{
    protected $fillable = ['cohort_id', 'user_id', 'name', 'email', 'mobile', 'status', 'invited_at', 'joined_at', 'completed_at'];

    protected function casts(): array
    {
        return ['invited_at' => 'datetime', 'joined_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<Cohort, $this> */
    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
