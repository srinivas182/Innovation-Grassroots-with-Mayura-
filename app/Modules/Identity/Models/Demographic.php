<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * S22.1 A person's optional demographics. Never shown to other members; reports use totals only.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $gender
 * @property string|null $disability
 * @property list<string>|null $disability_types
 * @property string|null $population_group
 */
class Demographic extends Model
{
    protected $fillable = ['user_id', 'gender', 'disability', 'disability_types', 'population_group'];

    protected function casts(): array
    {
        return ['disability_types' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
