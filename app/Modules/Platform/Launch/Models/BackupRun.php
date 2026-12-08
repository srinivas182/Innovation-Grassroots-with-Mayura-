<?php

namespace App\Modules\Platform\Launch\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A nightly backup or its restore test (S11.3).
 *
 * @property int $id
 * @property string $kind backup or verify
 * @property string $status ok or failed
 * @property string|null $path
 * @property int|null $bytes
 * @property string|null $message
 * @property Carbon|null $finished_at
 */
class BackupRun extends Model
{
    protected $fillable = ['kind', 'status', 'path', 'bytes', 'message', 'finished_at'];

    protected function casts(): array
    {
        return ['finished_at' => 'datetime', 'bytes' => 'integer'];
    }

    public static function lastGood(string $kind): ?self
    {
        return self::where('kind', $kind)->where('status', 'ok')->latest('finished_at')->latest('id')->first();
    }
}
