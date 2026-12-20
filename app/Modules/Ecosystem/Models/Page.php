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
        return Str::markdown(self::fillLegal($this->body), ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    /** QA WEB-003 The legal pages' blanks come from settings, so no visitor sees a [placeholder]. */
    public static function fillLegal(string $body): string
    {
        $email = static fn (?string $value): string => $value !== null && $value !== '' && ! str_ends_with($value, '@example.com') ? $value : 'the help page ('.url('/help').')';
        $legal = (array) config('launch.legal');
        $region = (string) ($legal['hosting_region'] ?? '');
        $retention = (string) ($legal['id_retention'] ?? '');

        return strtr($body, [
            '[Information Officer email]' => $email($legal['information_officer_email'] ?? null),
            '[support email]' => $email($legal['support_email'] ?? null),
            ' in [hosting region].' => $region !== '' ? ' in '.$region.'.' : '.',
            '[hosting region]' => $region !== '' ? $region : 'our hosting provider\'s data centre',
            'deleted [retention period] after the check is complete' => $retention !== '' ? 'deleted '.$retention.' after the check is complete' : 'deleted once they are no longer needed for the check',
            '[retention period]' => $retention !== '' ? $retention : 'once no longer needed',
        ]);
    }

    public function publicUrl(): string
    {
        return in_array($this->slug, self::SHORT_ROUTES, true) ? url('/'.$this->slug) : url('/p/'.$this->slug);
    }
}
