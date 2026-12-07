<?php

namespace App\Modules\Ventures\Documents;

use App\Models\User;
use App\Modules\Ventures\Models\Document;

/** Sprint 1: no watermark yet. */
class NullWatermarker implements Watermarker
{
    public function apply(Document $document, string $contents, User $viewer): string
    {
        return $contents;
    }
}
