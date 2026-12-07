<?php

namespace App\Modules\Platform\Legal\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $legal_document_id
 * @property int $user_id
 * @property string $role
 * @property string $name
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $code_channel
 * @property Carbon $signed_at
 */
class LegalSignature extends Model
{
    public $timestamps = false;

    protected $fillable = ['legal_document_id', 'user_id', 'role', 'name', 'ip_address', 'user_agent', 'code_channel', 'signed_at'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }
}
