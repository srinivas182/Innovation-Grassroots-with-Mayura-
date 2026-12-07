<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Messaging\Http\MessagingController;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** SH-07 Notifications centre and notification settings. */
class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $filters = $request->validate(['category' => ['nullable', Rule::enum(Category::class)], 'unread' => ['nullable', 'boolean']]);

        $items = UserNotification::where('user_id', $user->id)
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when((bool) ($filters['unread'] ?? false), fn ($q) => $q->whereNull('read_at'))
            ->latest('id')->limit(200)->get();

        return Inertia::render('notifications/index', [
            'groups' => $items->groupBy(fn (UserNotification $n): string => $n->created_at->isToday() ? 'Today' : ($n->created_at->isYesterday() ? 'Yesterday' : $n->created_at->toFormattedDateString()))
                ->map(fn ($group, string $label): array => ['label' => $label, 'items' => $group->map(fn (UserNotification $n): array => [
                    'id' => $n->id, 'category' => $n->category->value, 'title' => $n->title, 'body' => $n->body,
                    'actionUrl' => $n->action_url, 'actionLabel' => $n->action_label, 'urgent' => $n->urgent,
                    'read' => $n->read_at !== null, 'time' => $n->created_at->format('H:i'),
                ])->values()])->values(),
            'filters' => ['category' => $filters['category'] ?? '', 'unread' => (bool) ($filters['unread'] ?? false)],
            'categories' => array_map(fn (Category $c): array => ['value' => $c->value, 'label' => $c->label()], Category::cases()),
            'unreadCount' => UserNotification::where('user_id', $user->id)->whereNull('read_at')->count(),
        ]);
    }

    public function read(Request $request, UserNotification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === $this->user($request)->id, 403);
        $notification->update(['read_at' => $notification->read_at ?? now()]);

        return $notification->action_url !== null && $request->boolean('open') ? redirect($notification->action_url) : back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        UserNotification::where('user_id', $this->user($request)->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }

    public function settings(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('settings/notifications', [
            'categories' => array_map(fn (Category $c): array => [
                'value' => $c->value, 'label' => $c->label(), 'channels' => Notifier::channelsFor($user, $c),
            ], Category::cases()),
            'quietHours' => $user->quiet_hours,
            'dailyDigest' => $user->daily_digest,
            'mobileVerified' => $user->mobile_verified_at !== null,
            'allowed' => MessagingController::allowed($user),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'channels' => ['required', 'array'],
            'channels.*' => ['array'],
            'channels.*.*' => [Rule::in(['email', 'sms', 'whatsapp'])],
            'quiet_hours' => ['required', 'boolean'],
            'daily_digest' => ['required', 'boolean'],
        ]);
        $valid = array_map(fn (Category $c): string => $c->value, Category::cases());
        $channels = array_intersect_key($data['channels'], array_flip($valid));
        // Safeguarding alerts always reach the person by email.
        $channels['safeguarding'] = array_values(array_unique([...($channels['safeguarding'] ?? []), 'email']));

        $user->forceFill(['notification_channels' => $channels, 'quiet_hours' => $data['quiet_hours'], 'daily_digest' => $data['daily_digest']])->save();

        return back()->with('status', 'notifications-saved');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
