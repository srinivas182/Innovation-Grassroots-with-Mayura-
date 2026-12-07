<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ecosystem\Models\Page;
use App\Modules\Ecosystem\Support\Seo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Public pages managed in the content system. Drafts are visible only to staff. */
class PageController extends Controller
{
    public function show(Request $request, string $slug): Response
    {
        $page = Page::where('slug', $slug)->first();
        abort_if($page === null, 404);
        abort_if($page->published_at === null && ! ($request->user()?->can('staff') ?? false), 404);

        return Inertia::render('public/page', [
            'page' => [
                'title' => $page->title, 'html' => $page->html(), 'draft' => $page->published_at === null,
                'updatedAt' => $page->updated_at?->toFormattedDateString(),
            ],
        ])->withViewData(['meta' => Seo::page($page->seo_title ?: $page->title, $page->seo_description)]);
    }
}
