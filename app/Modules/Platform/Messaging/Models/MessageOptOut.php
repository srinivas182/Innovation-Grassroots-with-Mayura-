<?php

namespace App\Modules\Platform\Messaging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A phone number or email address that asked us to stop on a channel (S6-A2).
 *
 * @property int $id
 * @property string $channel
 * @property string $address
 * @property string $source
 * @property Carbon $opted_out_at
 */
class MessageOptOut extends Model
{
    public $timestamps = false;

    protected $fillable = ['channel', 'address', 'source', 'opted_out_at'];

    protected function casts(): array
    {
        return ['opted_out_at' => 'datetime'];
    }

    public static function isOptedOut(string $channel, string $address): bool
    {
        return self::where('channel', $channel)->where('address', self::key($channel, $address))->exists();
    }

    /** Opts out; returns false when the address had already opted out. */
    public static function add(string $channel, string $address, string $source): bool
    {
        $row = self::firstOrCreate(['channel' => $channel, 'address' => self::key($channel, $address)], ['source' => $source, 'opted_out_at' => now()]);

        return $row->wasRecentlyCreated;
    }

    /** Opts back in; returns false when the address had not opted out. */
    public static function remove(string $channel, string $address): bool
    {
        return self::where('channel', $channel)->where('address', self::key($channel, $address))->delete() > 0;
    }

    public static function key(string $channel, string $address): string
    {
        return $channel === 'email' ? mb_strtolower(trim($address)) : trim($address);
    }
}
