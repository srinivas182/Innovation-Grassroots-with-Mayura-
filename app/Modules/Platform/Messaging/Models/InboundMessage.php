<?php

namespace App\Modules\Platform\Messaging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A message someone sent us on WhatsApp or SMS.
 *
 * @property int $id
 * @property string $channel
 * @property string $from
 * @property string $body
 * @property string|null $provider_id
 * @property Carbon $created_at
 */
class InboundMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['channel', 'from', 'body', 'provider_id'];
}
