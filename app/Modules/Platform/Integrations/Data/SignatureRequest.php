<?php

namespace App\Modules\Platform\Integrations\Data;

/** A document to be signed electronically (NDA, term sheet, agreements). */
final readonly class SignatureRequest
{
    /**
     * @param  list<array{name: string, email: string}>  $signers
     */
    public function __construct(
        public string $documentTitle,
        public string $documentPath,
        public array $signers,
    ) {}
}
