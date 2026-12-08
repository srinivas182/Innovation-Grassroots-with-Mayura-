<?php

namespace App\Modules\Platform\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * S16.1 Opens a website page from the app, signed in: the app asks for a link, which works once within
 * 60 seconds and only for a path on this site. Used for signing, FICA uploads and payments.
 */
class HandoffController extends Controller
{
    public function create(Request $request): JsonResponse
    {
        $data = $request->validate(['path' => ['required', 'string', 'max:300', 'regex:#^/(?!/)[A-Za-z0-9/_\-.?=&%]*$#', 'not_regex:#^/handoff#']]);
        $token = Str::random(64);
        Cache::put('handoff:'.hash('sha256', $token), ['user' => (int) $request->user()?->getAuthIdentifier(), 'path' => $data['path']], (int) config('mobile.handoff_seconds'));

        return response()->json(['url' => rtrim((string) config('app.url'), '/').'/handoff/'.$token, 'expiresIn' => (int) config('mobile.handoff_seconds')]);
    }

    public function consume(Request $request, string $token): RedirectResponse
    {
        $handoff = Cache::pull('handoff:'.hash('sha256', $token));
        $user = is_array($handoff) ? User::find($handoff['user']) : null;
        if ($user === null) {
            return redirect('/login')->with('status', 'That link has expired. Please sign in.');
        }
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        app(RecordAuditEvent::class)->handle('mobile.handoff', $user, [], ['path' => $handoff['path']]);

        return redirect($handoff['path']);
    }
}
