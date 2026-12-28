<?php

namespace App\Modules\Platform\Integrations\Contracts;

use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Platform\Integrations\Data\ScreeningResult;

/**
 * S46 A criminal record (background) check provider, such as HURU or MIE (minutes 23 Dec, point 3).
 * The "manual" driver is the default: HQ runs the check outside the platform and records the result, reference,
 * remarks and evidence. S52 adds HURU, switched on from Admin → Integrations; manual recording keeps working beside it.
 *
 * A fingerprint check in South Africa runs in three steps: the person's fingerprints are captured once (prepare),
 * the check is ordered against the SAPS database (request), and the result comes back later (fetch, or a webhook).
 */
interface BackgroundCheckProvider
{
    /** Shown to staff, e.g. "Manual (HQ records the result)". */
    public function label(): string;

    /** Whether the platform can send checks to the provider itself. False for the manual driver. */
    public function canRequest(): bool;

    /** Whether a check is ordered by itself as soon as the fingerprints are on file (otherwise HQ taps a button). */
    public function automatic(): bool;

    /** How many months a clear result lasts before the next check for an approved member. */
    public function refreshMonths(): int;

    /**
     * Looks the person up by their ID number. Returns "ready" when their fingerprints are on file, otherwise asks the
     * provider to tell us when they are captured and returns "awaiting_capture".
     */
    public function prepare(MemberCheck $check): string;

    /**
     * Orders the check. Returns the provider's reference and, when the account pays per check, a payment link.
     *
     * @return array{reference: string, payment_url: string|null}
     */
    public function request(MemberCheck $check): array;

    /** Asks for the result of an ordered check; null while it is not ready yet. */
    public function fetch(MemberCheck $check): ?ScreeningResult;

    /**
     * Reads a webhook from the provider: a capture notice ("captured"), a result ("result") or something else (null),
     * with the ID number or reference that names the person.
     *
     * @param  array<string, mixed>  $payload
     * @return array{type: 'captured'|'result'|null, identifier: string|null, reference: string|null, result: ScreeningResult|null}
     */
    public function webhook(array $payload): array;
}
