<?php

namespace App\Modules\Ventures\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A question or reply between the founders and the reviewer.
 *
 * @property int $id
 * @property int $venture_review_id
 * @property int|null $user_id
 * @property bool $from_staff
 * @property string $body
 * @property Carbon $created_at
 * @property-read User|null $user
 */
class ReviewMessage extends Model
{
    protected $fillable = ['venture_review_id', 'user_id', 'from_staff', 'body'];

    protected function casts(): array
    {
        return ['from_staff' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
