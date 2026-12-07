<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A staff note or event on a case (note, assigned, escalated, resolved, dismissed).
 *
 * @property int $id
 * @property int $case_id
 * @property int|null $user_id
 * @property string $kind
 * @property string $body
 * @property Carbon $created_at
 * @property-read User|null $user
 */
class CaseNote extends Model
{
    protected $fillable = ['case_id', 'user_id', 'kind', 'body'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
