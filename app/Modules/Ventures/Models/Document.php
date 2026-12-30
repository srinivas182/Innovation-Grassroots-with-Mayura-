<?php

namespace App\Modules\Ventures\Models;

use App\Models\User;
use App\Modules\Platform\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A file kept on the private documents disk. The stored name is random; the
 * original name is only used when downloading.
 *
 * @property int $id
 * @property string $documentable_type
 * @property int $documentable_id
 * @property int|null $folder_id
 * @property string|null $checklist_item
 * @property int|null $uploaded_by
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 * @property string $checksum
 * @property string|null $review_status S59 HQ's check: verified, or resubmit (a new file is needed)
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_note
 * @property Carbon $created_at
 * @property-read Model $documentable
 */
class Document extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = ['documentable_type', 'documentable_id', 'folder_id', 'checklist_item', 'uploaded_by', 'disk', 'path', 'original_name', 'mime_type', 'size', 'checksum', 'review_status', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected $hidden = ['disk', 'path'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    /** @return MorphTo<Model, $this> */
    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<DataRoomFolder, $this> */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(DataRoomFolder::class);
    }

    /** @return HasMany<DocumentView, $this> */
    public function views(): HasMany
    {
        return $this->hasMany(DocumentView::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
