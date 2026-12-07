<?php

namespace App\Modules\Platform\Legal\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $key
 * @property string $title
 * @property string $description
 */
class LegalTemplate extends Model
{
    protected $fillable = ['key', 'title', 'description'];

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    /** @return HasMany<LegalTemplateVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(LegalTemplateVersion::class)->orderByDesc('version');
    }

    public function current(): LegalTemplateVersion
    {
        return $this->versions()->firstOrFail();
    }

    public static function currentFor(string $key): LegalTemplateVersion
    {
        return self::where('key', $key)->firstOrFail()->current();
    }
}
