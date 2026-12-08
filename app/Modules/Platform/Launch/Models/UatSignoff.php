<?php

namespace App\Modules\Platform\Launch\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The client's sign-off of one role (S11.1).
 *
 * @property int $id
 * @property string $role
 * @property int|null $user_id
 * @property string $signed_by
 * @property string|null $notes
 * @property Carbon $signed_at
 */
class UatSignoff extends Model
{
    protected $fillable = ['role', 'user_id', 'signed_by', 'notes', 'signed_at'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }
}
