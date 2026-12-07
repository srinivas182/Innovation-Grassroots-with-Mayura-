<?php

namespace App\Modules\Platform\Legal\Events;

use App\Models\User;
use App\Modules\Platform\Legal\Models\LegalDocument;
use Illuminate\Foundation\Events\Dispatchable;

/** Someone signed a deal document; $completed is true when every party has now signed. */
class LegalDocumentSigned
{
    use Dispatchable;

    public function __construct(public readonly LegalDocument $document, public readonly User $signer, public readonly bool $completed) {}
}
