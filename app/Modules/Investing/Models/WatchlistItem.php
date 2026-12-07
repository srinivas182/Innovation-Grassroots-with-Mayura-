<?php

namespace App\Modules\Investing\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A venture an investor follows.
 *
 * @property int $id
 * @property int $user_id
 * @property int $venture_id
 * @property Carbon|null $created_at
 * @property-read Venture $venture
 */
class WatchlistItem extends Model
{
    protected $fillable = ['user_id', 'venture_id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }
}
