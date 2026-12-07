<?php

namespace App\Modules\Ventures\Policies;

use App\Models\User;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\Workspace;
use App\Modules\Platform\Billing\Models\Invoice;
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

        if ($owner instanceof Team) {
            return Workspace::canView($user, $owner);
        }

        if ($owner instanceof Invoice) {
            return $owner->user_id === $user->id || $user->can('admin');
        }

        return $owner instanceof Venture && $user->can('view', $owner);
    }

    public function delete(User $user, Document $document): bool
    {
        $owner = $document->documentable;

        if ($owner instanceof Team) {
            return $document->uploaded_by === $user->id || Workspace::isMentor($user, $owner);
        }

        return $owner instanceof Venture && $user->can('update', $owner);
    }
}
