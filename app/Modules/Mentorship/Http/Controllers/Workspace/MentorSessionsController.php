<?php

namespace App\Modules\Mentorship\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\TeamQuestion;
use App\Modules\Mentorship\Support\CalendarLinks;
use App\Modules\Mentorship\Support\MeetingSlots;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** ME-09 the mentor's calendar of sessions across teams, and ME-11 the question queue. */
class MentorSessionsController extends Controller
{
    public function sessions(Request $request): Response
    {
        $mentor = $this->mentor($request);
        // S53 Minutes 28 Dec: the full history across teams (not only the last 30 days), filtered on the page.
        $meetings = Meeting::with('team:id,name,slug', 'canceller:id,name', 'log:id,meeting_id,summary')->whereIn('mentorship_id', Mentorship::where('mentor_id', $mentor->id)->pluck('id'))
            ->orderBy('starts_at')->limit(1000)->get();
        $row = fn (Meeting $m): array => [
            'id' => $m->id, 'team' => $m->team->name, 'teamSlug' => $m->team->slug, 'status' => $m->status, 'minutes' => $m->minutes, 'joinUrl' => $m->join_url, 'calendar' => $m->status === 'scheduled' ? CalendarLinks::for($m) : null,
            'label' => $m->starts_at->copy()->setTimezone(MeetingSlots::TIMEZONE)->format('D j M Y, H:i'), 'agenda' => $m->agenda,
            'hasLog' => $m->log?->summary !== null,
        ] + WorkspaceController::history($m);

        return Inertia::render('mentorship/sessions', [
            'upcoming' => $meetings->filter(fn (Meeting $m): bool => $m->outcome() === 'upcoming')->values()->map($row),
            'recent' => $meetings->reject(fn (Meeting $m): bool => $m->outcome() === 'upcoming')->sortByDesc('starts_at')->values()->map($row),
            'meetingLink' => MentorProfile::where('user_id', $mentor->id)->value('meeting_link'),
        ]);
    }

    public function updateLink(Request $request): RedirectResponse
    {
        $mentor = $this->mentor($request);
        $data = $request->validate(['meeting_link' => ['nullable', 'url:https', 'max:300', 'regex:/^https:\/\/([a-z0-9-]+\.)*(meet\.google\.com|zoom\.us|teams\.microsoft\.com|teams\.live\.com|meet\.jit\.si|whereby\.com)\//i']],
            ['meeting_link.regex' => 'Use a Google Meet, Zoom, Microsoft Teams, Jitsi or Whereby link.']);
        MentorProfile::where('user_id', $mentor->id)->update(['meeting_link' => $data['meeting_link'] ?? null]);

        return back()->with('status', 'link-saved');
    }

    public function questions(Request $request): Response
    {
        $mentor = $this->mentor($request);
        $teamIds = Mentorship::where('mentor_id', $mentor->id)->where('status', 'active')->pluck('team_id');

        return Inertia::render('mentorship/questions', [
            'questions' => TeamQuestion::with(['team:id,name,slug', 'asker:id,name'])->whereIn('team_id', $teamIds)->whereNull('answered_at')->oldest()->get()
                ->map(fn (TeamQuestion $q): array => [
                    'id' => $q->id, 'title' => $q->title, 'body' => $q->body, 'team' => $q->team->name, 'teamSlug' => $q->team->slug,
                    'asker' => $q->asker->name, 'waiting' => $q->created_at->diffForHumans(),
                ]),
        ]);
    }

    private function mentor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasRole('mentor'), 403);

        return $user;
    }
}
