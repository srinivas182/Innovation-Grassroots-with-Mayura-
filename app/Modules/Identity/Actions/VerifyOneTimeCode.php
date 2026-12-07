<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Identity\Models\OneTimeCode;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Checks a code; five wrong tries or expiry means a new code is needed. */
class VerifyOneTimeCode
{
    public function handle(User $user, string $purpose, string $code): void
    {
        $record = OneTimeCode::where('user_id', $user->id)->where('purpose', $purpose)
            ->whereNull('consumed_at')->latest('id')->first();

        if ($record === null || $record->expires_at->isPast()) {
            throw ValidationException::withMessages(['code' => 'This code has expired. Ask for a new one.']);
        }

        if ($record->attempts >= OneTimeCode::MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['code' => 'Too many tries. Ask for a new code.']);
        }

        if (! Hash::check($code, $record->code_hash)) {
            $record->increment('attempts');

            throw ValidationException::withMessages(['code' => 'That code is not right. Please check and try again.']);
        }

        $record->update(['consumed_at' => now()]);
    }
}
