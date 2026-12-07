<?php

namespace App\Modules\Ecosystem\Models;

use App\Modules\Platform\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A public page managed by staff. The body uses simple Markdown; raw HTML is stripped.
 *
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property string $body
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property Carbon|null $published_at
 * @property Carbon|null $updated_at
 */
class Page extends Model
{
    use Auditable;

    /** Pages with their own short address. */
    public const SHORT_ROUTES = ['privacy', 'terms', 'code-of-conduct'];

    protected $fillable = ['slug', 'title', 'body', 'seo_title', 'seo_description', 'published_at', 'updated_by'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public function html(): string
    {
        return Str::markdown($this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    public function publicUrl(): string
    {
        return in_array($this->slug, self::SHORT_ROUTES, true) ? url('/'.$this->slug) : url('/p/'.$this->slug);
    }
}
