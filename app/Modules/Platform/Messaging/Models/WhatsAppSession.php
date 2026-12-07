<?php

namespace App\Modules\Platform\Messaging\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Where a person is in a conversation with the learning bot (S6-A1).
 *
 * @property int $id
 * @property string $phone
 * @property int|null $user_id
 * @property string $state
 * @property array<string, mixed>|null $data
 * @property Carbon|null $last_inbound_at
 * @property-read User|null $user
 */
class WhatsAppSession extends Model
{
    protected $table = 'whatsapp_sessions';

    protected $fillable = ['phone', 'user_id', 'state', 'data', 'last_inbound_at'];

    protected function casts(): array
    {
        return ['data' => 'array', 'last_inbound_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return ($this->data ?? [])[$key] ?? $default;
    }

    /** @param array<string, mixed> $data */
    public function moveTo(string $state, array $data = []): void
    {
        $this->update(['state' => $state, 'data' => $data]);
    }
}
