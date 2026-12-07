<?php

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A POPIA consent or code-of-conduct acceptance, with its version and history.
 *
 * @property int $id
 * @property int $user_id
 * @property string $purpose
 * @property string $version
 * @property Carbon|null $granted_at
 * @property Carbon|null $withdrawn_at
 */
class Consent extends Model
{
    protected $fillable = ['user_id', 'purpose', 'version', 'granted_at', 'withdrawn_at'];

    protected function casts(): array
    {
        return ['granted_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return $this->granted_at !== null && $this->withdrawn_at === null;
    }
}
