<?php

namespace App\Modules\Ventures\Policies;

use App\Models\User;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Ecosystem\Models\ProviderProfile;
use App\Modules\Ecosystem\Models\SupplierDocument;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Investing\Partners\PartnerApplication;
use App\Modules\Mentorship\Models\JobApplication;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\Workspace;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Platform\Legal\Http\LegalDocumentController;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Platform\Models\Message;
use App\Modules\Ventures\IdeaBank\IdeaBank;
use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaOffer;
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

        // S55 Prototype proof on an idea: the seller, buyers who signed the NDA, and staff.
        if ($owner instanceof Idea) {
            return $owner->owner_id === $user->id || $user->can('staff') || IdeaBank::canSeeFull($user, $owner);
        }

        // S59 Idea deal paperwork is opened through the deal page, which decides per file; here staff and the uploader.
        if ($owner instanceof IdeaOffer) {
            return $user->can('staff') || $document->uploaded_by === $user->id;
        }

        if ($owner instanceof ProviderProfile) {
            return $owner->user_id === $user->id || $user->can('staff');
        }

        // S22.3 A partner's signed contract: staff only.
        if ($owner instanceof PartnerApplication) {
            return $user->can('staff');
        }

        if ($owner instanceof LegalDocument) {
            return LegalDocumentController::canView($user, $owner);
        }

        if ($owner instanceof JobApplication) {
            return $owner->user_id === $user->id || $owner->job->venture->isFounder($user) || $user->can('staff');
        }

        if ($owner instanceof Pilot) {
            return $owner->isParticipant($user) || $owner->organisation->isAdmin($user) || $user->can('staff');
        }

        // Supplier-readiness documents (no data-room folder) are for the founders and staff only.
        if ($owner instanceof Venture && $document->folder_id === null && $document->checklist_item === null
            && SupplierDocument::where('document_id', $document->id)->exists()) {
            return $owner->isFounder($user) || $user->can('staff');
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
