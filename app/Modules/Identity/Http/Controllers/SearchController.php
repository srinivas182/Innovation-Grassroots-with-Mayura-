<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Investing\Support\PitchFeed;
use App\Modules\Learning\Models\Course;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * S21.1 Search from the top bar (Ctrl K). Only what the person may already see elsewhere: listed ventures and their own,
 * listed mentors, published courses, challenges and events, and Idea Bank titles and teasers (never the full idea).
 */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:80']])['q']);
        /** @var User $user */
        $user = $request->user();
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        $results = [];

        $ventures = Venture::query()->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('tagline', 'like', $like))
            // Investors see listed pitches; everyone sees their own ventures. No one gets a link they cannot open.
            ->where(fn ($w) => $w->when($user->hasRole('investor'), fn ($i) => $i->whereIn('id', PitchFeed::listed()->select('id')))->orWhere('created_by', $user->id)
                ->orWhereHas('team.members', fn ($m) => $m->where('users.id', $user->id)))
            ->limit(5)->get(['id', 'name', 'slug', 'tagline', 'created_by']);
        foreach ($ventures as $v) {
            $own = $v->isFounder($user);
            $results[] = ['group' => 'Ventures', 'title' => $v->name, 'text' => $v->tagline, 'href' => $own ? '/ventures/'.$v->slug.'/pitch' : '/investor/pitches/'.$v->slug, 'icon' => 'rocket'];
        }
        foreach (MentorVetting::listed()->with('user:id,name')->where(fn ($w) => $w->whereHas('user', fn ($u) => $u->where('name', 'like', $like))
            ->orWhere('headline', 'like', $like))->limit(5)->get() as $m) {
            /** @var MentorProfile $m */
            $results[] = ['group' => 'Mentors', 'title' => $m->user->name, 'text' => $m->headline, 'href' => '/mentors/'.$m->user_id, 'icon' => 'star'];
        }
        foreach (Course::whereNotNull('published_at')->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('summary', 'like', $like))->limit(4)->get() as $c) {
            $results[] = ['group' => 'Courses', 'title' => $c->title, 'text' => $c->summary, 'href' => '/learn/courses/'.$c->slug, 'icon' => 'book'];
        }
        foreach (Challenge::whereNotNull('published_at')->where('title', 'like', $like)->latest('id')->limit(4)->get() as $c) {
            $results[] = ['group' => 'Challenges', 'title' => $c->title, 'text' => $c->prize_description, 'href' => '/challenges/'.$c->slug, 'icon' => 'flag'];
        }
        foreach (Event::whereNotNull('published_at')->where('title', 'like', $like)->latest('starts_at')->limit(4)->get() as $e) {
            $results[] = ['group' => 'Events', 'title' => $e->title, 'text' => $e->starts_at?->format('D j M Y'), 'href' => '/events/'.$e->slug, 'icon' => 'calendar'];
        }
        foreach (Idea::where('status', 'listed')->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('teaser', 'like', $like))->latest('id')->limit(4)->get() as $i) {
            $results[] = ['group' => 'Idea Bank', 'title' => $i->title, 'text' => $i->teaser, 'href' => $user->hasRole('idea_buyer') ? '/idea-bank/'.$i->slug : '/idea-teams', 'icon' => 'bulb'];
        }

        return response()->json(['results' => array_map(fn (array $r): array => ['text' => $r['text'] === null ? null : mb_strimwidth((string) $r['text'], 0, 90, '…')] + $r, $results)]);
    }
}
