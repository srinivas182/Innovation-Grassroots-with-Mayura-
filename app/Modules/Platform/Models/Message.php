<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use App\Modules\Ventures\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $conversation_id
 * @property int $user_id
 * @property string $body
 * @property bool $flagged
 * @property Carbon $created_at
 * @property-read Conversation $conversation
 * @property-read User $user
 */
class Message extends Model
{
    use SoftDeletes;

    protected $fillable = ['conversation_id', 'user_id', 'body', 'flagged'];

    protected function casts(): array
    {
        return ['flagged' => 'boolean'];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphMany<Document, $this> */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
