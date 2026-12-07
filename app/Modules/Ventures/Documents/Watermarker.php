<?php

namespace App\Modules\Ventures\Documents;

use App\Models\User;
use App\Modules\Ventures\Models\Document;

/** Marks a downloaded file with who downloaded it (data rooms, S5-C2). */
interface Watermarker
{
    /**
     * Returns the bytes to send. Implementations may return the content unchanged.
     */
    public function apply(Document $document, string $contents, User $viewer): string;
}
