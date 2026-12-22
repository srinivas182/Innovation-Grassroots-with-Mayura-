<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $mentor_application_id
 * @property string $name
 * @property string $relationship
 * @property string|null $email
 * @property string $mobile
 * @property Carbon|null $checked_at
 * @property int|null $checked_by
 */
class MentorReference extends Model
{
    protected $fillable = ['mentor_application_id', 'name', 'relationship', 'email', 'mobile', 'checked_at', 'checked_by'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime'];
    }
}
