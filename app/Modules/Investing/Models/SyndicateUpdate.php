<?php

namespace App\Modules\Investing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A lead's update to the backers of a syndicate (S14.3).
 *
 * @property int $id
 * @property int $syndicate_id
 * @property int|null $user_id
 * @property string $title
 * @property string $body
 * @property Carbon $created_at
 */
class SyndicateUpdate extends Model
{
    protected $fillable = ['syndicate_id', 'user_id', 'title', 'body'];
}
