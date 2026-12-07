<?php

namespace App\Modules\Ventures\Policies;

use App\Models\User;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Platform\Models\Message;
use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\Venture;

/** A document is visible to whoever may see what it belongs to. */
class DocumentPolicy
{
    public function download(User $user, Document $document): bool
    {
        $owner = $document->documentable;

        if ($owner instanceof IdentityVerification) {
            return $owner->user_id === $user->id || $user->can('staff');
        }

        if ($owner instanceof Message) {
            return $owner->conversation->hasParticipant($user) || $user->can('staff');
        }

        return $owner instanceof Venture && $user->can('view', $owner);
    }

    public function delete(User $user, Document $document): bool
    {
        $owner = $document->documentable;

        return $owner instanceof Venture && $user->can('update', $owner);
    }
}
