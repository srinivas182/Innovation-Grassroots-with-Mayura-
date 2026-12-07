<?php

namespace App\Modules\Ecosystem\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * A public image in the media library.
 *
 * @property int $id
 * @property string $path
 * @property string $original_name
 * @property string|null $alt
 * @property string $mime_type
 * @property int $size
 */
class Media extends Model
{
    protected $table = 'media';

    protected $fillable = ['path', 'original_name', 'alt', 'mime_type', 'size', 'uploaded_by'];

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
