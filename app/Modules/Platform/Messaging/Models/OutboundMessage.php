<?php

namespace App\Modules\Platform\Messaging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One WhatsApp or SMS message we sent, or blocked (S6-A2 delivery log).
 *
 * @property int $id
 * @property string $channel
 * @property string $to
 * @property string|null $template
 * @property string $body
 * @property string $status
 * @property string|null $reason
 * @property string|null $provider_id
 * @property Carbon $created_at
 * @property Carbon|null $status_at
 */
class OutboundMessage extends Model
{
    public const UPDATED_AT = null;

    public const STATUSES = ['sent', 'delivered', 'read', 'failed', 'blocked'];

    protected $fillable = ['channel', 'to', 'template', 'body', 'status', 'reason', 'provider_id', 'status_at'];

    protected function casts(): array
    {
        return ['status_at' => 'datetime'];
    }
}
