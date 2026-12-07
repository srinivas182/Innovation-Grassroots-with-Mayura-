<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Messaging\ContactSharingDetector;
use App\Modules\Platform\Messaging\MessagingRules;
use App\Modules\Platform\Models\Conversation;
use App\Modules\Platform\Models\Message;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Document;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** SH-08 Messages: direct and group conversations, attachments, report and block. */
class MessageController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $conversations = Conversation::whereHas('participants', fn ($q) => $q->where('users.id', $user->id))
            ->with('participants:id,name')
            ->orderByDesc('last_message_at')->limit(100)->get();

        return Inertia::render('messages/index', [
            'conversations' => $conversations->map(fn (Conversation $c): array => $this->summary($c, $user)),
            'contacts' => User::whereIn('id', MessagingRules::workContactIds($user))->orderBy('name')->get(['id', 'name']),
            'presetTo' => $request->integer('to') ?: null,
        ]);
    }

    public function show(Request $request, Conversation $conversation, DocumentStorage $storage): Response
    {
        $user = $this->user($request);
        abort_unless($conversation->hasParticipant($user) || $user->can('staff'), 403);

        $conversation->participants()->updateExistingPivot($user->id, ['last_read_at' => now()]);
        UserNotification::where('user_id', $user->id)->whereNull('read_at')->where('action_url', '/messages/'.$conversation->id)->update(['read_at' => now()]);

        $messages = $conversation->messages()->withTrashed()->with(['user:id,name', 'attachments'])->latest('id')->limit(200)->get()->reverse()->values();
        $others = $conversation->participants->reject(fn (User $p): bool => $p->id === $user->id);

        return Inertia::render('messages/show', [
            'conversation' => $this->summary($conversation, $user),
            'messages' => $messages->map(fn (Message $m): array => [
                'id' => $m->id, 'mine' => $m->user_id === $user->id, 'author' => $m->user->name,
                'body' => $m->trashed() ? null : $m->body, 'deleted' => $m->trashed(), 'flagged' => $m->flagged,
                'time' => $m->created_at->format('d M H:i'),
                'attachments' => $m->trashed() ? [] : $m->attachments->map(fn (Document $d): array => ['name' => $d->original_name, 'url' => $storage->temporaryLink($d)])->values(),
            ]),
            'canDelete' => ! $conversation->involves_minor,
            'blocked' => $others->filter(fn (User $o): bool => MessagingRules::isBlocked($user, $o))->pluck('id')->values(),
            'reasons' => SafeguardingCase::REASONS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'participant_ids' => ['required', 'array', 'min:1', 'max:20'],
            'participant_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:4000'],
        ]);

        $people = User::whereIn('id', $data['participant_ids'])->get();
        foreach ($people as $person) {
            if (! MessagingRules::canMessage($user, $person)) {
                throw ValidationException::withMessages(['participant_ids' => "You can't start a conversation with {$person->name}. Under-18s can only be messaged by their team and mentors."]);
            }
        }

        $all = $people->push($user);
        $type = $people->count() > 2 ? 'group' : 'direct';

        // Reuse an existing direct conversation between the same two people.
        if ($type === 'direct') {
            $other = $people->first(fn (User $p): bool => $p->id !== $user->id);
            $existing = Conversation::where('type', 'direct')
                ->whereHas('participants', fn ($q) => $q->where('users.id', $user->id))
                ->whereHas('participants', fn ($q) => $q->where('users.id', $other?->id))->first();
            if ($existing !== null) {
                $this->post($existing, $user, $data['body'], null);

                return to_route('platform.messages.show', $existing);
            }
        }

        $conversation = DB::transaction(function () use ($user, $all, $type, $data): Conversation {
            $conversation = Conversation::create([
                'type' => $type, 'title' => $type === 'group' ? ($data['title'] ?? null) : null, 'created_by' => $user->id,
                'involves_minor' => $all->contains(fn (User $p): bool => MessagingRules::isMinor($p)),
            ]);
            $conversation->participants()->attach($all->pluck('id')->unique()->all());

            return $conversation;
        });
        $this->post($conversation, $user, $data['body'], null);

        return to_route('platform.messages.show', $conversation);
    }

    public function send(Request $request, Conversation $conversation): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($conversation->hasParticipant($user), 403);
        $data = $request->validate([
            'body' => ['required_without:attachment', 'nullable', 'string', 'max:4000'],
            'attachment' => ['nullable', ...array_slice(DocumentStorage::rules(), 1)],
        ]);

        $others = $conversation->participants()->where('users.id', '!=', $user->id)->get();
        if ($conversation->type === 'direct' && $others->contains(fn (User $o): bool => MessagingRules::isBlocked($user, $o))) {
            return back()->withErrors(['body' => 'You cannot message this person.']);
        }

        $file = $request->file('attachment');
        $message = $this->post($conversation, $user, (string) ($data['body'] ?? ''), $file instanceof UploadedFile ? $file : null);

        return back()->with('status', $message->flagged ? 'message-flagged' : null);
    }

    public function destroy(Request $request, Message $message): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($message->user_id === $user->id, 403);

        if ($message->conversation->involves_minor) {
            return back()->withErrors(['message' => 'Messages in conversations with under-18s are kept for safety and cannot be deleted.']);
        }
        $message->delete();

        return back();
    }

    public function report(Request $request, Message $message): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($message->conversation->hasParticipant($user), 403);
        $data = $request->validate(['reason' => ['required', Rule::in(SafeguardingCase::REASONS)], 'details' => ['nullable', 'string', 'max:2000']]);

        $case = SafeguardingCase::create([
            'reporter_id' => $user->id, 'message_id' => $message->id, 'conversation_id' => $message->conversation_id,
            'source' => 'report', 'reason' => $data['reason'], 'details' => $data['details'] ?? null,
            'involves_minor' => $message->conversation->involves_minor,
        ]);
        app(RecordAuditEvent::class)->handle('safeguarding.reported', $case);
        $this->alertStaff($case);

        return back()->with('status', 'reported');
    }

    public function block(Request $request, User $person): RedirectResponse
    {
        $user = $this->user($request);
        abort_if($person->id === $user->id, 422);
        if ($request->boolean('unblock')) {
            DB::table('user_blocks')->where('blocker_id', $user->id)->where('blocked_id', $person->id)->delete();
        } else {
            DB::table('user_blocks')->insertOrIgnore(['blocker_id' => $user->id, 'blocked_id' => $person->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return back();
    }

    private function post(Conversation $conversation, User $author, string $body, ?UploadedFile $file): Message
    {
        $flagged = $conversation->involves_minor && ContactSharingDetector::detect($body);
        $message = $conversation->messages()->create(['user_id' => $author->id, 'body' => $body, 'flagged' => $flagged]);
        if ($file !== null) {
            app(DocumentStorage::class)->store($file, $message, $author);
        }
        $conversation->update(['last_message_at' => now()]);
        $conversation->participants()->updateExistingPivot($author->id, ['last_read_at' => now()]);

        if ($flagged) {
            $case = SafeguardingCase::create([
                'message_id' => $message->id, 'conversation_id' => $conversation->id, 'source' => 'automatic',
                'reason' => 'contact_sharing', 'involves_minor' => true,
            ]);
            $this->alertStaff($case);
        }

        foreach ($conversation->participants()->where('users.id', '!=', $author->id)->get() as $recipient) {
            $url = '/messages/'.$conversation->id;
            $open = UserNotification::where('user_id', $recipient->id)->whereNull('read_at')->where('action_url', $url)->first();
            if ($open !== null) {
                $open->update(['title' => 'New messages from '.$author->name, 'body' => Str::limit($body, 120)]);
            } else {
                app(Notifier::class)->send($recipient, Category::Messages, 'New message from '.$author->name, Str::limit($body, 120), $url, 'Reply');
            }
        }

        return $message;
    }

    private function alertStaff(SafeguardingCase $case): void
    {
        $staff = User::role(['moderator', 'admin'])->get();
        foreach ($staff as $member) {
            app(Notifier::class)->send($member, Category::Safeguarding, 'Safeguarding case #'.$case->id.($case->involves_minor ? ' (under-18)' : ''), str_replace('_', ' ', $case->reason), '/admin/cases/'.$case->id, 'Review', $case->involves_minor);
        }
    }

    /** @return array<string, mixed> */
    private function summary(Conversation $c, User $user): array
    {
        $others = $c->participants->reject(fn (User $p): bool => $p->id === $user->id);
        $lastRead = $c->participants->firstWhere('id', $user->id)?->getRelationValue('pivot')?->last_read_at;
        $last = $c->messages()->latest('id')->first();

        return [
            'id' => $c->id, 'type' => $c->type,
            'title' => $c->title ?? $others->pluck('name')->implode(', '),
            'people' => $others->map(fn (User $p): array => ['id' => $p->id, 'name' => $p->name])->values(),
            'involvesMinor' => $c->involves_minor,
            'lastMessage' => $last !== null ? Str::limit($last->body, 80) : null,
            'lastAt' => $c->last_message_at?->diffForHumans(),
            'unread' => $c->messages()->where('user_id', '!=', $user->id)->when($lastRead, fn ($q, $at) => $q->where('created_at', '>', $at))->count(),
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
