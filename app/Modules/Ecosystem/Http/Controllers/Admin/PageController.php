<?php

namespace App\Modules\Ecosystem\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Page;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Staff publish and edit pages without a developer. */
class PageController extends Controller
{
    public const RESERVED = ['admin', 'login', 'register', 'dashboard', 'settings', 'impact', 'learn', 'ventures', 'mentors', 'funding', 'p'];

    public function index(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/pages/index', [
            'pages' => Page::orderBy('title')->get()->map(fn (Page $p): array => [
                'id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'url' => $p->publicUrl(),
                'published' => $p->published_at !== null, 'updatedAt' => $p->updated_at?->diffForHumans(),
            ]),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/pages/edit', ['page' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('staff');
        $page = Page::create($this->validated($request) + ['updated_by' => $this->user($request)->id]);

        return to_route('ecosystem.admin.pages.edit', $page)->with('status', 'page-saved');
    }

    public function edit(Page $page): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/pages/edit', [
            'page' => $page->only(['id', 'slug', 'title', 'body', 'seo_title', 'seo_description']) + [
                'published' => $page->published_at !== null, 'url' => $page->publicUrl(),
            ],
        ]);
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        Gate::authorize('staff');
        $page->update($this->validated($request, $page) + ['updated_by' => $this->user($request)->id]);

        return back()->with('status', 'page-saved');
    }

    public function destroy(Page $page): RedirectResponse
    {
        Gate::authorize('staff');
        abort_if(in_array($page->slug, Page::SHORT_ROUTES, true), 422, 'Legal pages can be edited but not deleted.');
        $page->delete();

        return to_route('ecosystem.admin.pages.index');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Page $page = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::notIn(self::RESERVED), Rule::unique('pages')->ignore($page?->id)],
            'body' => ['required', 'string', 'max:100000'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:170'],
            'published' => ['boolean'],
        ], ['slug.regex' => 'Use lowercase letters, numbers and dashes, for example "about-us".']);

        $published = (bool) ($data['published'] ?? false);
        unset($data['published']);

        return $data + ['published_at' => $published ? ($page?->published_at ?? now()) : null];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
