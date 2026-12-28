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
 * @property list<string>|null $kinds S55 idea and/or prototype
 * @property list<string>|null $deals
 * @property int|null $budget_max
 * @property int $extra_unlocks
 */
class IdeaBuyerProfile extends Model
{
    protected $fillable = ['user_id', 'organisation', 'interests', 'about', 'kinds', 'deals', 'budget_max', 'extra_unlocks'];

    protected function casts(): array
    {
        return ['interests' => 'array', 'kinds' => 'array', 'deals' => 'array', 'budget_max' => 'integer', 'extra_unlocks' => 'integer'];
    }
}
