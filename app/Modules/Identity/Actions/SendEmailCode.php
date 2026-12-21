<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Identity\Support\CodeGenerator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * S26 Part A A six-digit code to confirm the email address, like the phone code. On test servers the fixed test code
 * (123456) is used; production always sends a random code.
 */
class SendEmailCode
{
    public function handle(User $user): OneTimeCode
    {
        $last = OneTimeCode::where('user_id', $user->id)->where('purpose', OneTimeCode::VERIFY_EMAIL)->latest('id')->first();
        if ($last !== null && $last->created_at->diffInSeconds(now()) < SendOneTimeCode::RESEND_AFTER_SECONDS) {
            throw ValidationException::withMessages(['email_code' => 'Please wait a minute before asking for another code.']);
        }

        $code = CodeGenerator::sixDigits();
        OneTimeCode::where('user_id', $user->id)->where('purpose', OneTimeCode::VERIFY_EMAIL)->whereNull('consumed_at')->update(['consumed_at' => now()]);
        $record = OneTimeCode::create([
            'user_id' => $user->id, 'purpose' => OneTimeCode::VERIFY_EMAIL, 'channel' => 'email',
            'code_hash' => Hash::make($code), 'expires_at' => now()->addMinutes(SendOneTimeCode::VALID_FOR_MINUTES),
        ]);

        Mail::raw("Hello {$user->name},\n\nYour Grassroots Enterprise email code is {$code}. It expires in ".SendOneTimeCode::VALID_FOR_MINUTES." minutes.\n\nIf you did not create an account, ignore this email.",
            fn ($m) => $m->to($user->email)->subject('Your Grassroots Enterprise code: '.$code));

        return $record;
    }
}
