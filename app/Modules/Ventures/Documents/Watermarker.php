<?php

namespace App\Modules\Ventures\Documents;

use App\Models\User;
use App\Modules\Ventures\Models\Document;
use Carbon\CarbonInterface;

/** Marks a data-room download with who downloaded it and when (S5-C2). */
interface Watermarker
{
    public function apply(Document $document, string $contents, User $viewer, CarbonInterface $at): Watermarked;
}
