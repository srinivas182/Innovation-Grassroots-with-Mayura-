<?php

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Support\Industries;
use Illuminate\Database\Eloquent\Model;

/**
 * S25 Part A An industry people choose from (sectors of ideas, mentoring, investing). Run by HQ; the slug never changes.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property bool $active
 * @property int $sort
 */
class Industry extends Model
{
    protected $fillable = ['slug', 'name', 'active', 'sort'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'sort' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Industries::forget());
        static::deleted(fn () => Industries::forget());
    }
}
