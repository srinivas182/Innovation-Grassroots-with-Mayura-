<?php

namespace App\Modules\Platform\Integrations\Data;

/**
 * S52 A criminal record check result from a provider. $result is null when the report could not be read with
 * certainty: HQ then reads it and records the result by hand, so nothing is ever decided on a guess.
 */
final class ScreeningResult
{
    /**
     * @param  'clear'|'record'|null  $result
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly ?string $result,
        public readonly string $reference,
        public readonly ?string $note = null,
        public readonly ?string $reportPdf = null,
        public readonly array $raw = [],
    ) {}
}
