<?php

namespace App\Modules\Platform\Mail;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Address;

/**
 * Never emails an address that cannot exist (demo and test accounts such as name@demo.grassroots.test). Those emails
 * bounce, and bounces count against the sender's reputation with the email provider (Brevo), so they are dropped
 * before sending. Other recipients of the same email still get it; the in-app notification is unaffected.
 */
class SkipReservedAddresses
{
    /** RFC 2606 / RFC 6761 names that are never real mailboxes. */
    private const RESERVED_TLDS = ['test', 'example', 'invalid', 'localhost', 'local'];

    private const RESERVED_DOMAINS = ['example.com', 'example.net', 'example.org'];

    public static function reserved(string $address): bool
    {
        $domain = strtolower((string) substr(strrchr($address, '@') ?: '', 1));
        if ($domain === '') {
            return true;
        }
        $tld = substr((string) strrchr('.'.$domain, '.'), 1);

        return in_array($tld, self::RESERVED_TLDS, true) || in_array($domain, self::RESERVED_DOMAINS, true)
            || (bool) array_filter(self::RESERVED_DOMAINS, fn (string $d): bool => str_ends_with($domain, '.'.$d));
    }

    /** Returning false stops Laravel from sending the email. */
    public function handle(MessageSending $event): bool
    {
        $message = $event->message;
        $keep = fn (array $list): array => array_values(array_filter($list, fn (Address $a): bool => ! self::reserved($a->getAddress())));
        $to = $keep($message->getTo());
        $cc = $keep($message->getCc());
        $bcc = $keep($message->getBcc());
        $dropped = count($message->getTo()) + count($message->getCc()) + count($message->getBcc()) - count($to) - count($cc) - count($bcc);
        if ($dropped === 0) {
            return true;
        }
        Log::info('Email to a reserved test address skipped.', ['subject' => $message->getSubject(), 'skipped' => $dropped]);
        if ($to === [] && $cc === [] && $bcc === []) {
            return false;
        }
        $message->to(...$to)->cc(...$cc)->bcc(...$bcc);
        if ($to === []) {
            $message->getHeaders()->remove('To');
        }

        return true;
    }
}
