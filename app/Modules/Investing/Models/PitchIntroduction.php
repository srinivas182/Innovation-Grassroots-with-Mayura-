<?php

namespace App\Modules\Investing\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * S54 A team's pitch sent to one investor, and the team's answer to that investor's interest.
 *
 * @property int $id
 * @property int $venture_id
 * @property int $investor_id
 * @property int|null $sent_by
 * @property string|null $message
 * @property Carbon|null $sent_at
 * @property Carbon|null $viewed_at
 * @property string|null $founder_response accepted or declined
 * @property string|null $founder_reason
 * @property int|null $responded_by
 * @property Carbon|null $responded_at
 * @property-read User $investor
 * @property-read Venture $venture
 */
class PitchIntroduction extends Model
{
    protected $fillable = ['venture_id', 'investor_id', 'sent_by', 'message', 'sent_at', 'viewed_at', 'founder_response', 'founder_reason', 'responded_by', 'responded_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'viewed_at' => 'datetime', 'responded_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function investor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'investor_id');
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }
}
