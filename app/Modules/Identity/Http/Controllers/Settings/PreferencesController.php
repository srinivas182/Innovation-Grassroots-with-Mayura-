<?php

namespace App\Modules\Identity\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Low-data mode and preferred code channel. */
class PreferencesController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'low_data_mode' => ['sometimes', 'boolean'],
            'preferred_channel' => ['sometimes', Rule::in(['whatsapp', 'sms'])],
        ]);

        $before = $user->only(array_keys($data));
        $user->forceFill($data)->save();
        app(RecordAuditEvent::class)->handle('settings.preferences_changed', $user, $before, $data);

        return back();
    }
}
