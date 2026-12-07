<?php

namespace App\Modules\Ventures\Policies;

use App\Models\User;
use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\Venture;

/** A document is visible to whoever may see what it belongs to. */
class DocumentPolicy
{
    public function download(User $user, Document $document): bool
    {
        $owner = $document->documentable;

        return $owner instanceof Venture && $user->can('view', $owner);
    }

    public function delete(User $user, Document $document): bool
    {
        $owner = $document->documentable;

        return $owner instanceof Venture && $user->can('update', $owner);
    }
}
