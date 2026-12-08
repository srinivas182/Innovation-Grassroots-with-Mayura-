<?php

namespace App\Modules\Ecosystem\Models;

use App\Models\User;
use App\Modules\Platform\Concerns\Auditable;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * S7-D1 A founder story, podcast episode or article, written in the back office. The body uses
 * simple Markdown; raw HTML is stripped.
 *
 * @property int $id
 * @property string $kind
 * @property string $slug
 * @property string $title
 * @property string $summary
 * @property string $body
 * @property int|null $venture_id
 * @property list<int>|null $people
 * @property Carbon|null $people_consent_at
 * @property string|null $audio_url
 * @property int|null $duration_minutes
 * @property list<array{question: string, answer: string}>|null $faqs
 * @property int|null $author_id
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Venture|null $venture
 * @property-read User|null $author
 */
class Story extends Model
{
    use Auditable;

    public const KINDS = ['story' => 'Founder story', 'podcast' => 'Podcast', 'article' => 'Article'];

    protected $fillable = ['kind', 'slug', 'title', 'summary', 'body', 'venture_id', 'people', 'people_consent_at', 'audio_url', 'duration_minutes', 'faqs', 'author_id', 'published_at'];

    protected function casts(): array
    {
        return ['people' => 'array', 'faqs' => 'array', 'people_consent_at' => 'datetime', 'published_at' => 'datetime', 'duration_minutes' => 'integer'];
    }

    /** @return BelongsTo<Venture, $this> */
    public function venture(): BelongsTo
    {
        return $this->belongsTo(Venture::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function html(): string
    {
        return Str::markdown($this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    public function url(): string
    {
        return url('/stories/'.$this->slug);
    }
}
