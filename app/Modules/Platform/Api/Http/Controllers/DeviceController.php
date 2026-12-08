<?php

namespace App\Modules\Platform\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Api\Models\DeviceToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** S16.1 Settings → Signed-in phones: see each phone and sign it out. */
class DeviceController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/devices', [
            'devices' => DeviceToken::where('user_id', $user->id)->whereNull('revoked_at')->where('last_used_at', '>=', now()->subDays(DeviceToken::IDLE_DAYS))
                ->latest('last_used_at')->get()->map(fn (DeviceToken $d): array => [
                    'id' => $d->id, 'name' => $d->name, 'platform' => $d->platform === 'ios' ? 'iPhone or iPad' : 'Android', 'version' => $d->app_version,
                    'lastUsed' => $d->last_used_at?->diffForHumans(), 'since' => $d->created_at->toFormattedDateString(),
                ])->values(),
        ]);
    }

    public function destroy(Request $request, DeviceToken $device): RedirectResponse
    {
        abort_unless($device->user_id === $request->user()?->getAuthIdentifier(), 404);
        $device->forceFill(['revoked_at' => now()])->save();
        app(RecordAuditEvent::class)->handle('mobile.device_signed_out', $device);

        return back()->with('status', 'device-signed-out');
    }
}
