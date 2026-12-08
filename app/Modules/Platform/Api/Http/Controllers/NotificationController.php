<?php

namespace App\Modules\Platform\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Platform\Notifications\NotificationSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** S16.2 Notifications in the app, and the data-saver preference shared with the website. */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $page = UserNotification::where('user_id', $user->id)->latest('id')->paginate(30);

        return response()->json([
            'notifications' => collect($page->items())->map(fn (UserNotification $n): array => [
                'id' => $n->id, 'category' => $n->category->value, 'title' => $n->title, 'body' => $n->body, 'path' => $n->action_url, 'label' => $n->action_label,
                'urgent' => $n->urgent, 'read' => $n->read_at !== null, 'at' => $n->created_at->toIso8601String(),
            ])->values(),
            'unread' => UserNotification::where('user_id', $user->id)->whereNull('read_at')->count(),
            'nextPage' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    public function read(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['ids' => ['nullable', 'array', 'max:100'], 'ids.*' => ['integer']]);
        UserNotification::where('user_id', $user->id)->whereNull('read_at')->when(isset($data['ids']), fn ($q) => $q->whereIn('id', $data['ids']))->update(['read_at' => now()]);

        return response()->json(['unread' => UserNotification::where('user_id', $user->id)->whereNull('read_at')->count()]);
    }

    /** Data saver follows the website's low-data setting, so it is the same on every device. */
    public function preferences(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['low_data_mode' => ['required', 'boolean']]);
        $user->update(['low_data_mode' => (bool) $data['low_data_mode']]);

        return response()->json(['lowDataMode' => $user->low_data_mode]);
    }

    /** S17.2 The same notification settings as the website. */
    public function settings(Request $request): JsonResponse
    {
        return response()->json(NotificationSettings::present($this->user($request)));
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $user = $this->user($request);
        NotificationSettings::save($user, $request->validate(NotificationSettings::rules()));

        return response()->json(NotificationSettings::present($user));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
