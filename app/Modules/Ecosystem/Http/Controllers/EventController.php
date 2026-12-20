<?php

namespace App\Modules\Ecosystem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Ecosystem\Models\EventRegistration;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\ReviewNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S6-D2 Events and demo days: registration with a waiting list, reminders, attendance, the
 * pitching ventures, and a recording link that then shows on each venture's pitch page.
 */
class EventController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('events/index', [
            'upcoming' => Event::published()->where('ends_at', '>=', now())->orderBy('starts_at')->limit(30)->get()->map(fn (Event $e): array => $this->card($e)),
            'past' => Event::published()->where('ends_at', '<', now())->latest('starts_at')->limit(12)->get()->map(fn (Event $e): array => $this->card($e)),
            'canManage' => $user instanceof User && ($user->can('staff') || $this->adminOrganisations($user)->isNotEmpty()),
        ]);
    }

    public function show(Request $request, Event $event): Response
    {
        $user = $request->user();
        $manager = $user instanceof User && $this->canManage($user, $event);
        abort_unless($event->published_at !== null || $manager, 404);
        $registration = $user instanceof User ? EventRegistration::where('event_id', $event->id)->where('user_id', $user->id)->first() : null;

        return Inertia::render('events/show', [
            'event' => $this->card($event) + [
                'id' => $event->id, 'description' => $event->description,
                'streamUrl' => $registration?->status === 'registered' || $manager ? $event->stream_url : null,
                'recordingUrl' => $event->recording_url,
                'published' => $event->published_at !== null,
            ],
            'ventures' => $event->ventures->map(fn (Venture $v): array => ['name' => $v->name, 'slug' => $v->slug, 'tagline' => $v->tagline]),
            'registration' => $registration?->status,
            'signedIn' => $user instanceof User,
            'manage' => ! $manager ? null : [
                'registrations' => $event->registrations()->with('user:id,name,email')->orderBy('created_at')->get()->map(fn (EventRegistration $r): array => [
                    'id' => $r->id, 'name' => $r->user->name, 'email' => $r->user->email, 'status' => $r->status, 'attended' => $r->attended_at !== null,
                ]),
                'listed' => Venture::where('status', VentureStatus::Live)->orderBy('name')->get(['id', 'name'])->map(fn (Venture $v): array => ['id' => $v->id, 'name' => $v->name]),
                'kinds' => Event::KINDS,
                'raw' => [
                    'title' => $event->title, 'kind' => $event->kind, 'description' => $event->description,
                    'starts_at' => $event->starts_at->setTimezone((string) config('app.timezone'))->format('Y-m-d\TH:i'),
                    'ends_at' => $event->ends_at->setTimezone((string) config('app.timezone'))->format('Y-m-d\TH:i'),
                    'location' => $event->location, 'online' => $event->online, 'stream_url' => $event->stream_url, 'capacity' => $event->capacity,
                    'recording_url' => $event->recording_url,
                ],
            ],
        ]);
    }

    /** Registration; a full event puts people on the waiting list. */
    public function register(Request $request, Event $event): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($event->published_at !== null && $event->ends_at->isFuture(), 403);
        $existing = EventRegistration::where('event_id', $event->id)->where('user_id', $user->id)->first();
        if ($existing !== null && $existing->status !== 'cancelled') {
            return back();
        }
        $status = $event->isFull() ? 'waitlist' : 'registered';
        EventRegistration::updateOrCreate(['event_id' => $event->id, 'user_id' => $user->id], ['status' => $status]);

        return back()->with('status', $status === 'waitlist' ? 'event-waitlist' : 'event-registered');
    }

    public function cancel(Request $request, Event $event): RedirectResponse
    {
        $user = $this->user($request);
        $registration = EventRegistration::where('event_id', $event->id)->where('user_id', $user->id)->firstOrFail();
        $wasRegistered = $registration->status === 'registered';
        $registration->update(['status' => 'cancelled']);
        if ($wasRegistered) {
            $next = EventRegistration::with('user')->where('event_id', $event->id)->where('status', 'waitlist')->oldest()->first();
            if ($next !== null) {
                $next->update(['status' => 'registered']);
                app(Notifier::class)->send($next->user, Category::Applications, 'A place opened for '.$event->title, 'You are now registered.', '/events/'.$event->slug, 'See the event');
            }
        }

        return back();
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $this->validated($request, $user);
        $event = Event::create($data + ['created_by' => $user->id, 'slug' => Str::slug($data['title']).'-'.Str::lower(Str::random(4))]);

        return to_route('ecosystem.events.show', $event)->with('status', 'event-saved');
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($this->canManage($user, $event), 403);
        $data = $this->validated($request, $user, $event);
        $hadRecording = $event->recording_url !== null;
        $event->update($data);

        // When the recording is added, tell the pitching founders it is on their pitch page.
        if (! $hadRecording && filled($data['recording_url'] ?? null)) {
            foreach ($event->ventures as $venture) {
                foreach (ReviewNotifications::founders($venture) as $founder) {
                    app(Notifier::class)->send($founder, Category::Ventures, 'The '.$event->title.' recording is on your pitch page', null, '/ventures/'.$venture->slug.'/preview', 'See your listing');
                }
            }
        }

        return back()->with('status', 'event-saved');
    }

    /** Demo days: the ventures that pitch. Only listed ventures can be added. */
    public function pitches(Request $request, Event $event): RedirectResponse
    {
        abort_unless($this->canManage($this->user($request), $event), 403);
        $data = $request->validate(['ventures' => ['array', 'max:30'], 'ventures.*' => ['integer', Rule::exists('ventures', 'id')->where('status', VentureStatus::Live->value)]]);
        $sync = [];
        foreach (array_values($data['ventures'] ?? []) as $i => $id) {
            $sync[(int) $id] = ['position' => $i];
        }
        $event->ventures()->sync($sync);

        return back();
    }

    public function attendance(Request $request, Event $event): RedirectResponse
    {
        abort_unless($this->canManage($this->user($request), $event), 403);
        $data = $request->validate(['attended' => ['array'], 'attended.*' => ['integer']]);
        DB::transaction(function () use ($event, $data): void {
            $event->registrations()->update(['attended_at' => null]);
            $event->registrations()->whereIn('id', $data['attended'] ?? [])->where('status', 'registered')->update(['attended_at' => now()]);
        });

        return back();
    }

    public function create(Request $request): Response
    {
        $user = $this->user($request);
        abort_unless($user->can('staff') || $this->adminOrganisations($user)->isNotEmpty(), 403);

        return Inertia::render('events/create', [
            'kinds' => Event::KINDS,
            'organisations' => $this->adminOrganisations($user)->map(fn (Organisation $o): array => ['id' => $o->id, 'name' => $o->name])->values(),
            'isStaff' => $user->can('staff'),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, User $user, ?Event $event = null): array
    {
        $orgIds = $this->adminOrganisations($user)->pluck('id')->all();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'kind' => ['required', Rule::in(array_keys(Event::KINDS))],
            'description' => ['required', 'string', 'min:20', 'max:5000'],
            'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'location' => ['nullable', 'required_unless:online,true', 'string', 'max:255'], 'online' => ['boolean'],
            'stream_url' => ['nullable', 'url:https', 'max:255'], 'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'recording_url' => ['nullable', 'regex:'.Event::RECORDING_PATTERN, 'max:255'],
            'organisation_id' => [$user->can('staff') ? 'nullable' : 'required', 'integer', Rule::in($orgIds)],
            'publish' => ['boolean'],
        ], ['recording_url.regex' => 'Use a YouTube or Vimeo link (unlisted is fine).', 'location.required_unless' => 'Add the place, or mark the event as online.']);
        $tz = (string) config('app.timezone');
        $data['starts_at'] = Carbon::parse((string) $data['starts_at'], $tz);
        $data['ends_at'] = Carbon::parse((string) $data['ends_at'], $tz);
        $data['published_at'] = ! empty($data['publish']) ? ($event->published_at ?? now()) : null;
        unset($data['publish']);
        if ($event !== null && ! array_key_exists('organisation_id', $request->all())) {
            unset($data['organisation_id']);
        }

        return $data;
    }

    private function canManage(User $user, Event $event): bool
    {
        return $user->can('staff') || $event->created_by === $user->id
            || ($event->organisation_id !== null && $event->organisation !== null && $event->organisation->isAdmin($user));
    }

    /** @return Collection<int, Organisation> */
    private function adminOrganisations(User $user): Collection
    {
        // QA E2E-48 Campus ambassadors host events for their own chapter (attendance earns chapter points).
        return Organisation::where(fn ($w) => $w->whereHas('members', fn ($q) => $q->where('users.id', $user->id)->where('organisation_user.role', 'admin'))
            ->orWhereIn('id', ReferralCode::where('user_id', $user->id)->whereNotNull('organisation_id')->select('organisation_id')))->get()->toBase();
    }

    /** @return array<string, mixed> */
    private function card(Event $e): array
    {
        $tz = (string) config('app.timezone');

        return [
            'slug' => $e->slug, 'title' => $e->title, 'kind' => $e->kind, 'kindLabel' => Event::KINDS[$e->kind] ?? $e->kind,
            'startsAt' => $e->starts_at->setTimezone($tz)->format('D j M Y, H:i'), 'endsAt' => $e->ends_at->setTimezone($tz)->format('H:i'),
            'location' => $e->location, 'online' => $e->online, 'organisation' => $e->organisation?->name, 'hasRecording' => $e->recording_url !== null,
            'spaces' => $e->capacity === null ? null : max(0, $e->capacity - $e->registrations()->where('status', 'registered')->count()),
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
