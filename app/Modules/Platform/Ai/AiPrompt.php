<?php

namespace App\Modules\Platform\Ai;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * S9.2 One version of an AI instruction.
 *
 * @property int $id
 * @property string $key
 * @property int $version
 * @property string $body
 * @property int|null $created_by
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $created_at
 */
class AiPrompt extends Model
{
    protected $fillable = ['key', 'version', 'body', 'created_by', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'reviewed_at' => 'datetime'];
    }
}
