<?php

namespace App\Modules\Platform\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Api\AppVersion;
use App\Modules\Platform\Api\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** S16.1 Signing a phone in and out. */
class AuthController extends Controller
{
    /** Public settings the app needs before anyone signs in. */
    public function config(): JsonResponse
    {
        return response()->json([
            'minimumVersion' => config('mobile.minimum_version'), 'latestVersion' => config('mobile.latest_version'),
            'storeUrls' => config('mobile.store_urls'), 'webUrl' => rtrim((string) config('app.url'), '/'),
        ]);
    }

    public function token(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'], 'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:80'], 'platform' => ['required', 'in:ios,android'],
        ]);
        // The website's lock-out: five failed attempts per email and address, then a wait.
        $key = Str::transliterate(Str::lower($data['email']).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key), 'minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)])]);
        }
        $user = User::where('email', $data['email'])->first();
        if ($user === null || ! Hash::check($data['password'], (string) $user->password)) {
            RateLimiter::hit($key);
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
        RateLimiter::clear($key);
        $version = $request->header('X-App-Version');
        [$device, $plain] = DeviceToken::issue($user, $data['device_name'], $data['platform'], is_string($version) && AppVersion::supported($version) ? Str::limit($version, 20, '') : null, $request->ip());
        app(RecordAuditEvent::class)->handle('mobile.signed_in', $device, [], ['platform' => $device->platform, 'device' => $device->name]);

        return response()->json(['token' => $plain, 'user' => ['id' => $user->id, 'name' => $user->name]], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        /** @var DeviceToken $device */
        $device = $request->attributes->get('device');
        $device->forceFill(['revoked_at' => now()])->save();
        app(RecordAuditEvent::class)->handle('mobile.signed_out', $device);

        return response()->json(['ok' => true]);
    }
}
