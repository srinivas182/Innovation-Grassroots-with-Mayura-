<?php

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Identity\Support\CodeGenerator;
use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Messaging\GuardedMessaging;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Sends a six-digit code by WhatsApp or SMS. Codes expire after 10 minutes and
 * can be resent after 60 seconds.
 */
class SendOneTimeCode
{
    public const RESEND_AFTER_SECONDS = 60;

    public const VALID_FOR_MINUTES = 10;

    public function __construct(
        private readonly WhatsAppGateway $whatsApp,
        private readonly SmsGateway $sms,
    ) {}

    public function handle(User $user, string $purpose, ?string $channel = null): OneTimeCode
    {
        if ($user->mobile === null) {
            throw ValidationException::withMessages(['mobile' => 'Add a mobile number first.']);
        }

        $last = OneTimeCode::where('user_id', $user->id)->where('purpose', $purpose)->latest('id')->first();

        if ($last !== null && $last->created_at->diffInSeconds(now()) < self::RESEND_AFTER_SECONDS) {
            throw ValidationException::withMessages(['code' => 'Please wait a minute before asking for another code.']);
        }

        $channel = in_array($channel, ['whatsapp', 'sms'], true) ? $channel : $user->preferred_channel;
        $code = CodeGenerator::sixDigits();

        OneTimeCode::where('user_id', $user->id)->where('purpose', $purpose)->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $record = OneTimeCode::create([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'channel' => $channel,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::VALID_FOR_MINUTES),
        ]);

        $message = "Your Grassroots Enterprise code is {$code}. It expires in 10 minutes. Never share it.";

        // The person asked for this code a moment ago, so it goes even if they opted out of messages (S6-A2).
        $mobile = $user->mobile;
        GuardedMessaging::essential(fn () => $channel === 'sms'
            ? $this->sms->send($mobile, $message)
            : $this->whatsApp->sendTemplate($mobile, 'one_time_code', ['code' => $code]));

        return $record;
    }
}
