<?php

namespace App\Modules\Platform\Launch;

use App\Modules\Platform\Messaging\GuardedMessaging;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\UserDataBag;

/**
 * S11.3 Strips personal information before an error leaves for Sentry (POPIA): no cookies, form
 * data, headers that identify people, email or IP addresses, and no one-time codes in messages.
 * Only the person's internal id is kept so staff can find them in the back office.
 */
class SentryScrubber
{
    public static function scrub(Event $event, ?EventHint $hint = null): Event
    {
        $request = $event->getRequest();
        if ($request !== []) {
            unset($request['cookies'], $request['data'], $request['env']);
            if (isset($request['headers']) && is_array($request['headers'])) {
                $request['headers'] = array_diff_key(array_change_key_case($request['headers']), array_flip(['cookie', 'authorization', 'x-xsrf-token', 'x-csrf-token', 'x-forwarded-for', 'x-real-ip']));
            }
            if (isset($request['query_string']) && is_string($request['query_string'])) {
                $request['query_string'] = preg_replace('/(token|signature|code|email)=[^&]*/i', '$1=[removed]', $request['query_string']);
            }
            $event->setRequest($request);
        }
        $user = $event->getUser();
        if ($user !== null) {
            $event->setUser(UserDataBag::createFromUserIdentifier($user->getId()));
        }
        if ($event->getMessage() !== null) {
            $event->setMessage(GuardedMessaging::redact($event->getMessage()), $event->getMessageParams(), $event->getMessageFormatted() === null ? null : GuardedMessaging::redact($event->getMessageFormatted()));
        }
        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::clean($exception->getValue()));
        }

        return $event;
    }

    /** Masks email addresses, South African ID and phone numbers, and one-time codes. */
    public static function clean(string $text): string
    {
        $text = (string) preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $text);
        $text = (string) preg_replace('/\b\d{13}\b/', '[id number]', $text);
        $text = (string) preg_replace('/(\+27|\b0)[6-8]\d{8}\b/', '[phone]', $text);

        return GuardedMessaging::redact($text);
    }
}
