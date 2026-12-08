<?php

namespace App\Modules\Platform\Api\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * S16.1 A signed-in phone. The token is shown to the app once and only its SHA-256 hash is kept, so a
 * leaked database cannot be used to sign in. A token lapses after 90 days without use.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $platform
 * @property string|null $app_version
 * @property string $token_hash
 * @property Carbon|null $last_used_at
 * @property string|null $last_ip
 * @property Carbon|null $revoked_at
 * @property Carbon $created_at
 * @property-read User $user
 */
class DeviceToken extends Model
{
    public const IDLE_DAYS = 90;

    protected $fillable = ['user_id', 'name', 'platform', 'app_version', 'token_hash', 'last_used_at', 'last_ip', 'revoked_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Creates a token for a phone and returns it with the plain token, which is never stored.
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(User $user, string $name, string $platform, ?string $version, ?string $ip): array
    {
        $plain = $user->id.'|'.Str::random(48);
        $token = self::create(['user_id' => $user->id, 'name' => $name, 'platform' => $platform, 'app_version' => $version,
            'token_hash' => hash('sha256', $plain), 'last_used_at' => now(), 'last_ip' => $ip]);

        return [$token, $plain];
    }

    /** The live token for a plain token, or null when it is unknown, revoked or idle too long. */
    public static function findLive(string $plain): ?self
    {
        $token = self::with('user')->where('token_hash', hash('sha256', $plain))->first();
        if ($token === null || $token->revoked_at !== null || ($token->last_used_at ?? $token->created_at)->lt(now()->subDays(self::IDLE_DAYS))) {
            return null;
        }

        return $token;
    }
}
