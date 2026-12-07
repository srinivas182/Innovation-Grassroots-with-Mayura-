<?php

namespace App\Modules\Ventures\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $document_id
 * @property int $user_id
 * @property string|null $ip_address
 * @property Carbon $viewed_at
 * @property string|null $file_name
 * @property bool $watermarked
 * @property-read User $user
 */
class DocumentView extends Model
{
    public $timestamps = false;

    protected $fillable = ['document_id', 'user_id', 'ip_address', 'viewed_at', 'file_name', 'watermarked'];

    protected function casts(): array
    {
        return ['viewed_at' => 'datetime', 'watermarked' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
