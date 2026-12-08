<?php

namespace App\Modules\Ventures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * S8-C2 What a buyer is looking for.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $organisation
 * @property list<string>|null $interests
 * @property string|null $about
 */
class IdeaBuyerProfile extends Model
{
    protected $fillable = ['user_id', 'organisation', 'interests', 'about'];

    protected function casts(): array
    {
        return ['interests' => 'array'];
    }
}
