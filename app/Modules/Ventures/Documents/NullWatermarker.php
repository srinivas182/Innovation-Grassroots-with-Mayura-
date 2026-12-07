<?php

namespace App\Modules\Ventures\Documents;

use App\Models\User;
use App\Modules\Ventures\Models\Document;
use Carbon\CarbonInterface;

/** No mark: the file as stored. For tests or deployments that switch watermarking off. */
class NullWatermarker implements Watermarker
{
    public function apply(Document $document, string $contents, User $viewer, CarbonInterface $at): Watermarked
    {
        return new Watermarked($contents, $document->original_name, false);
    }
}
