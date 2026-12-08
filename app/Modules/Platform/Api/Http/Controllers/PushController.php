<?php

namespace App\Modules\Platform\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Api\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** S17.1 The app tells the platform this phone's push address, or that push is off for it. */
class PushController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['nullable', 'string', 'max:200', 'regex:/^Expo(nent)?PushToken\[[A-Za-z0-9_\-]+\]$/'],
            'enabled' => ['required', 'boolean'],
        ], ['token.regex' => 'That is not a push address from the app.']);
        /** @var DeviceToken $device */
        $device = $request->attributes->get('device');
        // A push address belongs to one phone: if another sign-in had it, that one stops getting pushes.
        if (! empty($data['token'])) {
            DeviceToken::where('push_token', $data['token'])->where('id', '!=', $device->id)->update(['push_token' => null]);
        }
        $device->forceFill([
            'push_token' => $data['token'] ?? $device->push_token, 'push_enabled' => (bool) $data['enabled'],
            'push_registered_at' => ! empty($data['token']) ? now() : $device->push_registered_at,
        ])->save();

        return response()->json(['enabled' => $device->push_enabled, 'registered' => $device->push_token !== null]);
    }
}
