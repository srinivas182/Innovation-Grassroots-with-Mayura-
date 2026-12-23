<?php

namespace App\Modules\Platform\Integrations\Contracts;

use App\Models\User;

/**
 * S46 A criminal record (background) check provider, such as MIE or another accredited screening company
 * (minutes 23 Dec, point 3). Until one is contracted, the "manual" driver is used: HQ runs the check outside the
 * platform and records the result, reference, remarks and evidence.
 */
interface BackgroundCheckProvider
{
    /** Shown to staff, e.g. "Manual (HQ records the result)". */
    public function label(): string;

    /** Whether the platform can send a check request to the provider itself. */
    public function canRequest(): bool;

    /**
     * Sends a request for this person (who has given permission) and returns the provider's reference.
     * Results come back later, by webhook or by polling, and are recorded with TrustCheck::recordCriminal().
     */
    public function request(User $person): string;
}
