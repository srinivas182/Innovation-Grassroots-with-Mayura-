<?php

namespace App\Modules\Platform\Messaging;

/** Spots phone numbers, email addresses and social handles, used to protect under-18s. */
final class ContactSharingDetector
{
    public static function detect(string $text): bool
    {
        $patterns = [
            '/(?:\+?27|0)[\s-]?[6-8]\d(?:[\s-]?\d){7}/',                // SA mobile numbers
            '/\b\d{3}[\s-]?\d{3}[\s-]?\d{4}\b/',                     // other 10-digit numbers
            '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i',                       // email
            '/(?:^|\s)@[A-Za-z0-9_.]{3,}/',                                  // @handles
            '/\b(?:whatsapp|snap(?:chat)?|insta(?:gram)?|tiktok|telegram|facebook)\b/i',
            '/wa\.me\//i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }
}
