<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\IdeaBank\IdeaBank;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaTeamInterest;
use App\Support\Labels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S19.4 "Find me a team": an innovator who would rather build than sell lists the idea's teaser for
 * co-founders and mentors (often builders who invest in the prototype). Accepting a co-founder
 * adds them to the idea's team; accepting a mentor tells the innovator how to apply to them.
 */
class IdeaTeamController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $mine = IdeaTeamInterest::where('user_id', $user->id)->pluck('status', 'idea_id');

        return Inertia::render('ideas/teams', [
            'ideas' => Idea::with('owner:id,name')->where('status', 'listed')->where('deal', 'team')->where('owner_id', '!=', $user->id)->latest('registered_at')->limit(100)->get()
                ->map(fn (Idea $i): array => ['slug' => $i->slug, 'title' => $i->title, 'teaser' => $i->teaser, 'sector' => Labels::of($i->sector),
                    'owner' => Str::before($i->owner->name, ' '), 'readiness' => Idea::READINESS[$i->readiness] ?? $i->readiness, 'interest' => $mine[$i->id] ?? null])->values(),
            'roles' => IdeaTeamInterest::ROLES,
            'isMentor' => $user->hasRole('mentor'),
            'protection' => IdeaBank::PROTECTION_NOTICE,
        ]);
    }

    public function interest(Request $request, Idea $idea): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($idea->deal === 'team' && $idea->status === 'listed' && $idea->owner_id !== $user->id, 404);
        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(IdeaTeamInterest::ROLES))],
            'message' => ['required', 'string', 'min:40', 'max:1000'],
        ], ['message.min' => 'Say in a few sentences what you would bring.']);
        abort_if($data['role'] === 'mentor' && ! $user->hasRole('mentor'), 403, 'Only vetted mentors can offer to mentor.');
        IdeaTeamInterest::updateOrCreate(['idea_id' => $idea->id, 'user_id' => $user->id], $data + ['status' => 'open']);
        app(Notifier::class)->send($idea->owner, Category::Ventures, $user->name.' would like to build "'.$idea->title.'" with you',
            IdeaTeamInterest::ROLES[$data['role']].': '.Str::limit($data['message'], 140), '/ideas/'.$idea->slug, 'Read and reply');

        return back()->with('success', 'Sent. You will hear when they reply.');
    }

    public function respond(Request $request, IdeaTeamInterest $interest): RedirectResponse
    {
        $user = $this->user($request);
        $idea = $interest->idea;
        abort_unless($idea->owner_id === $user->id && $interest->status === 'open', 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['accept', 'decline'])]]);
        $interest->update(['status' => $data['decision'] === 'accept' ? 'accepted' : 'declined']);
        $person = $interest->user;

        if ($data['decision'] === 'accept') {
            if ($interest->role === 'cofounder') {
                $team = Team::firstOrCreate(['slug' => 'idea-'.$idea->slug], ['name' => Str::limit($idea->title, 60, ''), 'created_by' => $user->id,
                    'invite_code' => Str::upper(Str::random(8)), 'sector' => $idea->sector]);
                $team->members()->syncWithoutDetaching([$user->id => ['role' => 'lead', 'joined_at' => now()], $person->id => ['role' => 'member', 'joined_at' => now()]]);
                app(Notifier::class)->send($person, Category::Ventures, $user->name.' accepted you as a co-founder', 'You are now in the team for "'.$idea->title.'". Their email: '.$user->email,
                    '/teams/'.$team->slug, 'Open the team');
            } else {
                $profile = MentorProfile::where('user_id', $person->id)->first();
                app(Notifier::class)->send($person, Category::Ventures, $user->name.' would like you to mentor "'.$idea->title.'"',
                    'They will apply to you through the platform. Their email: '.$user->email, '/mentor/inbox', 'Open your inbox');
                app(Notifier::class)->send($user, Category::Ventures, 'Next: apply to '.$person->name, 'Form a team, then apply so their offer and terms are recorded.',
                    $profile !== null ? '/mentors/'.$profile->id : '/mentors', 'See their offer');
            }
        }
        app(RecordAuditEvent::class)->handle('idea.team_'.$data['decision'], $interest);

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
