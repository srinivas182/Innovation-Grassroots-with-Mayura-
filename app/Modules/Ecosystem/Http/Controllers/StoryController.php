<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Story;
use App\Modules\Ecosystem\Support\Seo;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\VentureExit;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** S7-D1 Public founder stories, podcasts and articles, and the public page of each live venture. */
class StoryController extends Controller
{
    public function index(Request $request): Response
    {
        $kind = $request->validate(['kind' => ['nullable', Rule::in(array_keys(Story::KINDS))]])['kind'] ?? null;

        return Inertia::render('public/stories', [
            'stories' => Story::with('venture:id,name,slug')->whereNotNull('published_at')->when($kind, fn ($q) => $q->where('kind', $kind))
                ->latest('published_at')->limit(60)->get()->map(fn (Story $s): array => self::card($s))->values(),
            'kind' => $kind,
            'kinds' => Story::KINDS,
        ])->withViewData(['meta' => Seo::page('Founder stories, podcasts and articles',
            'How South African founders built their ventures with mentors and investors: stories, podcast episodes and practical articles.', [Seo::organization()])]);
    }

    public function show(Request $request, string $slug): Response
    {
        $story = Story::with(['venture', 'author:id,name'])->where('slug', $slug)->first();
        abort_if($story === null, 404);
        abort_if($story->published_at === null && ! ($request->user()?->can('staff') ?? false), 404);
        $venture = $story->venture !== null && $story->venture->status === VentureStatus::Live ? $story->venture : null;
        $people = User::whereIn('id', $story->people ?? [])->pluck('name')->values()->all();
        $faqs = $story->faqs ?? [];

        $jsonLd = [self::structured($story, $venture, $people)];
        if ($faqs !== []) {
            $jsonLd[] = Seo::faqPage($faqs);
        }

        return Inertia::render('public/story', [
            'story' => [
                'kind' => $story->kind, 'kindLabel' => Story::KINDS[$story->kind] ?? $story->kind, 'title' => $story->title, 'summary' => $story->summary,
                'html' => $story->html(), 'audioUrl' => $story->audio_url, 'minutes' => $story->duration_minutes, 'faqs' => $faqs, 'people' => $people,
                'publishedOn' => $story->published_at?->toFormattedDateString(), 'draft' => $story->published_at === null,
            ],
            'venture' => $venture === null ? null : ['name' => $venture->name, 'slug' => $venture->slug, 'tagline' => $venture->tagline],
            'related' => Story::whereNotNull('published_at')->where('id', '!=', $story->id)->latest('published_at')->limit(3)->get()->map(fn (Story $s): array => self::card($s))->values(),
        ])->withViewData(['meta' => Seo::page($story->title, $story->summary, $jsonLd)]);
    }

    public function ventures(): Response
    {
        return Inertia::render('public/startups', [
            'ventures' => Venture::where('status', VentureStatus::Live->value)->orderBy('name')->get(['id', 'name', 'slug', 'tagline', 'sector', 'province'])
                ->map(fn (Venture $v): array => ['name' => $v->name, 'slug' => $v->slug, 'tagline' => $v->tagline, 'sector' => $v->sector === null ? null : Str::headline($v->sector)])->values(),
        ])->withViewData(['meta' => Seo::page('South African startups', 'Live ventures on Grassroots Enterprise, guided by vetted mentors.', [Seo::organization()])]);
    }

    /** ★ The public page of a live venture: what it does and its stories, never its pitch, data room or amounts. */
    public function venture(string $slug): Response
    {
        $venture = Venture::where('slug', $slug)->where('status', VentureStatus::Live->value)->first();
        abort_if($venture === null, 404);
        $exit = VentureExit::where('venture_id', $venture->id)->where('status', 'checked')->first();
        $stories = Story::whereNotNull('published_at')->where('venture_id', $venture->id)->latest('published_at')->get();

        return Inertia::render('public/startup', [
            'venture' => [
                'name' => $venture->name, 'tagline' => $venture->tagline, 'description' => $venture->description,
                'sector' => $venture->sector === null ? null : Str::headline($venture->sector),
                'province' => $venture->province === null ? null : Str::headline($venture->province),
                'stage' => Str::headline($venture->stage->value), 'founded' => $venture->founded_on?->year, 'website' => $venture->website,
                'checkedRounds' => FundingRound::verified()->where('venture_id', $venture->id)->count(),
                'exit' => $exit === null ? null : (VentureExit::KINDS[$exit->kind] ?? $exit->kind).' in '.$exit->exit_on->format('F Y'),
            ],
            'stories' => $stories->map(fn (Story $s): array => self::card($s))->values(),
        ])->withViewData(['meta' => Seo::page($venture->name, $venture->tagline ?? Str::limit((string) $venture->description, 155), [[
            '@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $venture->name, 'url' => url('/startups/'.$venture->slug),
            'description' => $venture->tagline ?? Str::limit((string) $venture->description, 300), 'sameAs' => $venture->website === null ? [] : [$venture->website],
            'address' => ['@type' => 'PostalAddress', 'addressCountry' => 'ZA'],
        ]])]);
    }

    /**
     * S20 The newest published stories, for the home page.
     *
     * @return list<array<string, mixed>>
     */
    public static function latest(int $limit = 3): array
    {
        return Story::with('venture:id,name,slug')->whereNotNull('published_at')->latest('published_at')->limit($limit)->get()
            ->map(fn (Story $s): array => self::card($s))->values()->all();
    }

    /** @return array<string, mixed> */
    private static function card(Story $s): array
    {
        return [
            'slug' => $s->slug, 'kind' => $s->kind, 'kindLabel' => Story::KINDS[$s->kind] ?? $s->kind, 'title' => $s->title, 'summary' => $s->summary,
            'publishedOn' => $s->published_at?->toFormattedDateString(), 'venture' => $s->venture?->name,
        ];
    }

    /**
     * Article or PodcastEpisode structured data for answer engines.
     *
     * @param  list<string>  $people
     * @return array<string, mixed>
     */
    private static function structured(Story $story, ?Venture $venture, array $people): array
    {
        $about = $venture === null ? [] : ['about' => ['@type' => 'Organization', 'name' => $venture->name, 'url' => url('/startups/'.$venture->slug)]];
        $mentions = $people === [] ? [] : ['mentions' => array_map(fn (string $n): array => ['@type' => 'Person', 'name' => $n], $people)];
        $base = [
            '@context' => 'https://schema.org', 'name' => $story->title, 'description' => $story->summary, 'url' => $story->url(),
            'datePublished' => $story->published_at?->toIso8601String(), 'dateModified' => $story->updated_at?->toIso8601String(),
            'publisher' => ['@type' => 'Organization', 'name' => Seo::SITE_NAME, 'url' => url('/')], 'inLanguage' => 'en-ZA',
        ] + $about + $mentions;

        if ($story->kind === 'podcast') {
            return $base + ['@type' => 'PodcastEpisode', 'timeRequired' => $story->duration_minutes === null ? null : 'PT'.$story->duration_minutes.'M',
                'associatedMedia' => $story->audio_url === null ? null : ['@type' => 'MediaObject', 'contentUrl' => $story->audio_url]];
        }

        return $base + ['@type' => 'Article', 'headline' => $story->title, 'author' => ['@type' => 'Organization', 'name' => Seo::SITE_NAME]];
    }
}
