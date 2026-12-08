<?php

namespace App\Modules\Platform\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Api\Models\DeviceToken;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * S17.3 Deleting the account from the app (Apple requires it). It opens the same POPIA deletion request
 * as Support on the website: staff carry it out within 30 days, keeping only what the law requires.
 */
class AccountController extends Controller
{
    public function deletion(Request $request): JsonResponse
    {
        $open = SafeguardingCase::where('reporter_id', $this->user($request)->id)->where('kind', 'popia')->where('reason', 'deletion')->whereIn('status', SafeguardingCase::ACTIVE)->first();

        return response()->json(['requested' => $open !== null, 'requestedOn' => $open?->created_at?->toDateString()]);
    }

    public function requestDeletion(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['password' => ['required', 'string'], 'details' => ['nullable', 'string', 'max:2000']]);
        if (! Hash::check($data['password'], (string) $user->password)) {
            throw ValidationException::withMessages(['password' => 'That password is not right.']);
        }
        $case = SafeguardingCase::where('reporter_id', $user->id)->where('kind', 'popia')->where('reason', 'deletion')->whereIn('status', SafeguardingCase::ACTIVE)->first()
            ?? SafeguardingCase::create([
                'kind' => 'popia', 'source' => 'app', 'reporter_id' => $user->id, 'reason' => 'deletion', 'subject' => SafeguardingCase::POPIA_REASONS['deletion'],
                'details' => $data['details'] ?? null, 'involves_minor' => false,
            ]);
        if ($case->wasRecentlyCreated) {
            app(RecordAuditEvent::class)->handle('case.opened', $case, [], ['kind' => 'popia', 'from' => 'app']);
            foreach (User::role(['moderator', 'admin'])->get() as $staff) {
                app(Notifier::class)->send($staff, Category::Account, 'New POPIA request #'.$case->id, $case->reasonLabel(), '/admin/cases/'.$case->id, 'Open case');
            }
        }
        // The phones stop receiving pushes straight away; signing in still works until the deletion is done.
        DeviceToken::where('user_id', $user->id)->update(['push_token' => null]);

        return response()->json(['requested' => true, 'requestedOn' => $case->created_at?->toDateString(), 'reference' => $case->id], $case->wasRecentlyCreated ? 201 : 200);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
