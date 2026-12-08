<?php

namespace App\Modules\Ecosystem\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Story;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** S7-D1 Staff write stories, podcast episodes and articles, linked to live ventures and to people who agreed. */
class StoryAdminController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/stories/index', [
            'stories' => Story::with('venture:id,name')->latest('id')->get()->map(fn (Story $s): array => [
                'id' => $s->id, 'title' => $s->title, 'kind' => Story::KINDS[$s->kind] ?? $s->kind, 'slug' => $s->slug,
                'venture' => $s->venture?->name, 'published' => $s->published_at !== null, 'url' => $s->url(),
            ])->values(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/stories/edit', ['story' => null] + $this->options());
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('staff');
        /** @var User $user */
        $user = $request->user();
        $story = Story::create($this->validated($request) + ['author_id' => $user->id]);

        return to_route('ecosystem.admin.stories.edit', $story)->with('status', 'story-saved');
    }

    public function edit(Story $story): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/stories/edit', [
            'story' => $story->only(['id', 'kind', 'slug', 'title', 'summary', 'body', 'venture_id', 'audio_url', 'duration_minutes']) + [
                'faqs' => $story->faqs ?? [], 'people' => User::whereIn('id', $story->people ?? [])->pluck('email')->implode(', '),
                'consent' => $story->people_consent_at !== null, 'published' => $story->published_at !== null, 'url' => $story->url(),
            ],
        ] + $this->options());
    }

    public function update(Request $request, Story $story): RedirectResponse
    {
        Gate::authorize('staff');
        $story->update($this->validated($request, $story));

        return back()->with('status', 'story-saved');
    }

    public function destroy(Story $story): RedirectResponse
    {
        Gate::authorize('staff');
        $story->delete();

        return to_route('ecosystem.admin.stories.index');
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'kinds' => Story::KINDS,
            'ventures' => Venture::where('status', VentureStatus::Live->value)->orderBy('name')->get(['id', 'name'])->map(fn (Venture $v): array => ['id' => $v->id, 'name' => $v->name])->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Story $story = null): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Story::KINDS))],
            'title' => ['required', 'string', 'max:160'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('stories')->ignore($story?->id)],
            'summary' => ['required', 'string', 'max:300'],
            'body' => ['required', 'string', 'max:60000'],
            // ★ Only live ventures, so every story links to a public venture page.
            'venture_id' => ['nullable', Rule::exists('ventures', 'id')->where('status', VentureStatus::Live->value)],
            'people' => ['nullable', 'string', 'max:1000'],
            'consent' => ['boolean'],
            'audio_url' => ['nullable', 'url:https', 'max:255', 'required_if:kind,podcast'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'faqs' => ['nullable', 'array', 'max:10'],
            'faqs.*.question' => ['required', 'string', 'max:200'],
            'faqs.*.answer' => ['required', 'string', 'max:1000'],
            'published' => ['boolean'],
        ], ['venture_id.exists' => 'Link a live venture, so readers can visit its public page.']);

        $emails = array_values(array_filter(array_map('trim', explode(',', (string) ($data['people'] ?? '')))));
        $people = User::whereIn('email', $emails)->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
        if (count($people) !== count(array_unique($emails))) {
            throw ValidationException::withMessages(['people' => 'Every email must belong to someone on the platform.']);
        }
        $consent = (bool) ($data['consent'] ?? false);
        if ($people !== [] && ($data['published'] ?? false) && ! $consent) {
            throw ValidationException::withMessages(['consent' => 'Confirm that everyone named agreed to be featured before publishing.']);
        }

        return [
            'kind' => $data['kind'], 'title' => $data['title'], 'slug' => $data['slug'], 'summary' => $data['summary'], 'body' => $data['body'],
            'venture_id' => $data['venture_id'] ?? null, 'people' => $people === [] ? null : $people,
            'people_consent_at' => $consent ? ($story?->people_consent_at ?? now()) : null,
            'audio_url' => $data['audio_url'] ?? null, 'duration_minutes' => $data['duration_minutes'] ?? null,
            'faqs' => array_values($data['faqs'] ?? []) ?: null,
            'published_at' => ($data['published'] ?? false) ? ($story?->published_at ?? now()) : null,
        ];
    }
}
