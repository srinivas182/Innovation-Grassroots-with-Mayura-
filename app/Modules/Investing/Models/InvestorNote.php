<?php

namespace App\Modules\Investing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A private note an investor keeps about a pitch.
 *
 * @property int $id
 * @property int $venture_id
 * @property int $user_id
 * @property string $body
 * @property Carbon|null $created_at
 */
class InvestorNote extends Model
{
    protected $fillable = ['venture_id', 'user_id', 'body'];
}
