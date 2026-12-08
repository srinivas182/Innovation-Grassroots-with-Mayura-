<?php

namespace App\Modules\Platform\Launch\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One tester's result for one step of a role's test script (S11.1).
 *
 * @property int $id
 * @property int $user_id
 * @property string $role
 * @property string $step
 * @property string $result pass or fail
 * @property string|null $note
 */
class UatStepResult extends Model
{
    protected $fillable = ['user_id', 'role', 'step', 'result', 'note'];
}
