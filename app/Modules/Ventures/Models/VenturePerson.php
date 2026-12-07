<?php

namespace App\Modules\Ventures\Models;

use App\Modules\Ventures\Enums\PersonRole;
use Illuminate\Database\Eloquent\Model;

/**
 * A director, shareholder or team member of a venture.
 *
 * @property int $id
 * @property int $venture_id
 * @property int|null $user_id
 * @property string $name
 * @property PersonRole $role
 * @property bool $is_founder
 * @property string|null $shareholding
 */
class VenturePerson extends Model
{
    protected $table = 'venture_people';

    protected $fillable = ['venture_id', 'user_id', 'name', 'role', 'is_founder', 'shareholding'];

    protected function casts(): array
    {
        return ['role' => PersonRole::class, 'is_founder' => 'boolean', 'shareholding' => 'decimal:2'];
    }
}
