<?php

namespace App\Modules\Ventures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Acceptance of a venture's NDA, tied to the exact text accepted.
 *
 * @property int $id
 * @property int $venture_id
 * @property int $user_id
 * @property string $nda_hash
 * @property Carbon $accepted_at
 * @property string|null $nda_text
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $code_channel
 * @property-read Venture $venture
 */
class NdaAcceptance extends Model
{
    public $timestamps = false;

    protected $fillable = ['venture_id', 'user_id', 'nda_hash', 'nda_text', 'accepted_at', 'ip_address', 'user_agent', 'code_channel'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }
}
