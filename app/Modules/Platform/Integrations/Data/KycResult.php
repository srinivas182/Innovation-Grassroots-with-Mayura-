<?php

namespace App\Modules\Platform\Integrations\Data;

/** Outcome of an identity or company verification. */
final readonly class KycResult
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const NEEDS_MORE = 'needs_more';

    /**
     * @param  list<string>  $reasons
     */
    public function __construct(
        public string $reference,
        public string $status,
        public array $reasons = [],
    ) {}

    public function approved(): bool
    {
        return $this->status === self::APPROVED;
    }
}
