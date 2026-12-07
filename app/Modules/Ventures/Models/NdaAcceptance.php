<?php

namespace App\Modules\Ventures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Acceptance of a venture's NDA, tied to the exact text accepted.
 *
 * @property int $id
 * @property int $venture_id
 * @property int $user_id
 * @property string $nda_hash
 * @property Carbon $accepted_at
 */
class NdaAcceptance extends Model
{
    public $timestamps = false;

    protected $fillable = ['venture_id', 'user_id', 'nda_hash', 'accepted_at'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }
}
