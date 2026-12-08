<?php

namespace App\Modules\Mentorship\Http\Controllers\Talent;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Province;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Mentorship\Models\CofounderIntro;
use App\Modules\Mentorship\Models\CofounderProfile;
use App\Modules\Platform\Messaging\MessagingRules;
use App\Modules\Platform\Models\Conversation;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S6-B1 Co-founder matching. ★ Only adults who opted in and verified their mobile see each other;
 * suggestions show a first name only, and the full name and a conversation open when an
 * introduction is accepted.
 */
class CofounderController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $profile = CofounderProfile::where('user_id', $user->id)->first();
        $blocked = $this->blocker($user);
        $filters = $request->validate(['province' => ['nullable', 'string', 'max:40'], 'skill' => ['nullable', Rule::in(array_keys(CofounderProfile::SKILLS))]]);

        $suggestions = [];
        if ($blocked === null && $profile?->active) {
            $contacted = CofounderIntro::where('from_user_id', $user->id)->pluck('to_user_id')
                ->merge(CofounderIntro::where('to_user_id', $user->id)->pluck('from_user_id'))->all();
            $suggestions = CofounderProfile::with('user')->where('active', true)->where('user_id', '!=', $user->id)
                ->whereHas('user', fn ($q) => $q->whereNotNull('mobile_verified_at'))
                ->when($filters['province'] ?? null, fn ($q, $p) => $q->where('province', $p))
                ->get()
                ->filter(fn (CofounderProfile $p): bool => ! MessagingRules::isMinor($p->user) && ! MessagingRules::isBlocked($user, $p->user)
                    && (empty($filters['skill']) || in_array($filters['skill'], $p->skills, true)))
                ->map(fn (CofounderProfile $p): array => ['profile' => $p, 'fit' => $profile->fit($p)])
                ->filter(fn (array $s): bool => $s['fit']['theyBring'] !== [] || $s['fit']['youBring'] !== [])
                ->sortByDesc(fn (array $s): int => $s['fit']['score'])->take(30)
                ->map(fn (array $s): array => $this->card($s['profile']) + ['fit' => $s['fit'], 'contacted' => in_array($s['profile']->user_id, $contacted, true)])
                ->values()->all();
        }

        return Inertia::render('talent/cofounders', [
            'blocked' => $blocked,
            'profile' => $profile === null ? null : [
                'active' => $profile->active, 'skills' => $profile->skills, 'lookingFor' => $profile->looking_for, 'commitment' => $profile->commitment,
                'stage' => $profile->stage, 'pitch' => $profile->pitch, 'sectors' => $profile->sectors ?? [], 'province' => $profile->province,
            ],
            'suggestions' => $suggestions,
            'received' => $this->received($user),
            'connections' => CofounderIntro::with(['from', 'to'])->where('status', 'accepted')
                ->where(fn ($q) => $q->where('from_user_id', $user->id)->orWhere('to_user_id', $user->id))->latest('responded_at')->get()
                ->map(fn (CofounderIntro $i): array => ['id' => $i->id, 'name' => ($i->from_user_id === $user->id ? $i->to : $i->from)->name, 'conversation' => $i->conversation_id]),
            'sent' => CofounderIntro::where('from_user_id', $user->id)->where('status', 'pending')->count(),
            'filters' => (object) array_filter($filters, fn ($v): bool => filled($v)),
            'options' => [
                'skills' => CofounderProfile::SKILLS, 'commitments' => CofounderProfile::COMMITMENTS, 'stages' => CofounderProfile::STAGES,
                'sectors' => ProfileWizardController::SECTORS, 'provinces' => Province::options(),
            ],
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_if($this->blocker($user) !== null, 403);
        $skills = array_keys(CofounderProfile::SKILLS);
        $data = $request->validate([
            'active' => ['required', 'boolean'],
            'skills' => ['required', 'array', 'min:1', 'max:5'], 'skills.*' => [Rule::in($skills)],
            'looking_for' => ['required', 'array', 'min:1', 'max:5'], 'looking_for.*' => [Rule::in($skills)],
            'commitment' => ['required', Rule::in(array_keys(CofounderProfile::COMMITMENTS))],
            'stage' => ['required', Rule::in(array_keys(CofounderProfile::STAGES))],
            'pitch' => ['required', 'string', 'min:40', 'max:1000'],
            'sectors' => ['nullable', 'array', 'max:3'], 'sectors.*' => [Rule::in(ProfileWizardController::SECTORS)],
            'province' => ['nullable', 'string', 'max:40'],
        ], [], ['looking_for' => 'skills you are looking for', 'pitch' => 'what you are building']);
        CofounderProfile::updateOrCreate(['user_id' => $user->id], $data);

        return back()->with('status', 'cofounder-saved');
    }

    public function introduce(Request $request, User $person): RedirectResponse
    {
        $user = $this->user($request);
        abort_if($this->blocker($user) !== null || $person->id === $user->id, 403);
        $theirs = CofounderProfile::where('user_id', $person->id)->where('active', true)->first();
        abort_unless($theirs !== null && $person->mobile_verified_at !== null && ! MessagingRules::isMinor($person) && ! MessagingRules::isBlocked($user, $person), 404);
        abort_unless(CofounderProfile::where('user_id', $user->id)->where('active', true)->exists(), 403);
        $data = $request->validate(['message' => ['required', 'string', 'min:20', 'max:600']]);
        if (CofounderIntro::where(fn ($q) => $q->where('from_user_id', $user->id)->where('to_user_id', $person->id))
            ->orWhere(fn ($q) => $q->where('from_user_id', $person->id)->where('to_user_id', $user->id))->exists()) {
            return back()->withErrors(['message' => 'You have already been in touch about this.']);
        }

        CofounderIntro::create(['from_user_id' => $user->id, 'to_user_id' => $person->id, 'message' => $data['message']]);
        app(Notifier::class)->send($person, Category::Messages, Str::before($user->name, ' ').' would like to meet you as a possible co-founder',
            $data['message'], '/cofounders', 'Reply');

        return back()->with('status', 'intro-sent');
    }

    /** Accepting opens a conversation; only then do both see each other's full name. */
    public function respond(Request $request, CofounderIntro $intro): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($intro->to_user_id === $user->id && $intro->status === 'pending', 403);
        $data = $request->validate(['decision' => ['required', Rule::in(['accept', 'decline'])]]);

        if ($data['decision'] === 'decline') {
            $intro->update(['status' => 'declined', 'responded_at' => now()]);

            return back();
        }

        $conversation = DB::transaction(function () use ($intro): Conversation {
            $conversation = Conversation::create(['type' => 'direct', 'created_by' => $intro->from_user_id, 'involves_minor' => false, 'last_message_at' => now()]);
            $conversation->participants()->attach([$intro->from_user_id, $intro->to_user_id]);
            $conversation->messages()->create(['user_id' => $intro->from_user_id, 'body' => $intro->message, 'flagged' => false]);
            $intro->update(['status' => 'accepted', 'responded_at' => now(), 'conversation_id' => $conversation->id]);

            return $conversation;
        });
        app(Notifier::class)->send($intro->from, Category::Messages, $user->name.' accepted your introduction', 'You can now message each other.', '/messages/'.$conversation->id, 'Open the conversation');

        return to_route('platform.messages.show', $conversation);
    }

    /** @return list<array<string, mixed>> */
    private function received(User $user): array
    {
        $intros = CofounderIntro::with('from')->where('to_user_id', $user->id)->where('status', 'pending')->latest()->get();
        $profiles = CofounderProfile::with('user')->whereIn('user_id', $intros->pluck('from_user_id'))->get()->keyBy('user_id');

        return $intros->map(function (CofounderIntro $i) use ($profiles): array {
            $profile = $profiles->get($i->from_user_id);

            return ['id' => $i->id, 'message' => $i->message, 'at' => $i->created_at?->toFormattedDateString()]
                + ($profile !== null ? $this->card($profile) : ['name' => Str::before($i->from->name, ' ')]);
        })->values()->all();
    }

    /** Why someone cannot use co-founder matching, or null. */
    private function blocker(User $user): ?string
    {
        return match (true) {
            MessagingRules::isMinor($user) => 'Co-founder matching is for people aged 18 and over.',
            $user->mobile_verified_at === null => 'Verify your mobile number first, so others know you are real.',
            default => null,
        };
    }

    /** @return array<string, mixed> */
    private function card(CofounderProfile $p): array
    {
        return [
            'profileId' => $p->id, 'userId' => $p->user_id, 'name' => Str::before($p->user->name, ' '), 'skills' => $p->skills, 'lookingFor' => $p->looking_for,
            'commitment' => $p->commitment, 'stage' => $p->stage, 'pitch' => $p->pitch, 'sectors' => $p->sectors ?? [], 'province' => $p->province,
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
