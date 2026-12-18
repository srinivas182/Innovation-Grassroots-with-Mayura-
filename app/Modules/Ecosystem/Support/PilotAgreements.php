<?php

namespace App\Modules\Ecosystem\Support;

use App\Models\User;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Ecosystem\Models\PilotMilestone;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Legal\LegalSigning;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Support\ReviewNotifications;

/**
 * S22.2 The pilot agreement between the organisation and the venture, made from the brief and the milestones and signed
 * in the app with a one-time code by an organisation administrator and a founder. Milestones are signed off only once
 * both have signed.
 */
class PilotAgreements
{
    public static function document(Pilot $pilot): ?LegalDocument
    {
        return $pilot->agreement_document_id === null ? null : LegalDocument::find($pilot->agreement_document_id);
    }

    public static function signed(Pilot $pilot): bool
    {
        return ! $pilot->agreement_required || self::document($pilot)?->status === 'signed';
    }

    /** True while an agreement is drafted or signed, so its milestones are fixed. */
    public static function locked(Pilot $pilot): bool
    {
        return self::document($pilot) !== null;
    }

    /** The founder who signs for the venture: whoever applied, if they are a founder, else the first founder. */
    public static function innovator(Pilot $pilot): ?User
    {
        $people = $pilot->venture !== null ? ReviewNotifications::founders($pilot->venture) : collect();
        $applicant = $people->firstWhere('id', $pilot->applied_by);

        return $applicant ?? $people->first();
    }

    /** @return string|null a reason it cannot be prepared, or null once it is */
    public static function prepare(Pilot $pilot, User $admin): ?string
    {
        $pilot->loadMissing(['venture', 'brief', 'organisation', 'milestones']);
        if (! in_array($pilot->status, ['invited', 'running'], true)) {
            return 'Only a pilot that is running can get an agreement.';
        }
        if (self::locked($pilot)) {
            return 'This pilot already has an agreement.';
        }
        if ($pilot->milestones->isEmpty()) {
            return 'Add the milestones first; they become part of the agreement.';
        }
        $innovator = self::innovator($pilot);
        if ($pilot->venture === null || $innovator === null) {
            return 'The team must link a registered venture before an agreement can be made.';
        }
        $total = (int) $pilot->milestones->sum('payment');
        $budget = $pilot->brief->budget ?? $total;
        $appendix = $pilot->milestones->values()->map(fn (PilotMilestone $m, int $i): string => sprintf('%d. %s%s%s', $i + 1, $m->title,
            $m->due_on ? ', due '.$m->due_on->format('j F Y') : '', $m->payment ? ', payment R'.number_format($m->payment, 0, '.', ' ') : ', no payment'))->implode("\n");

        $document = app(LegalSigning::class)->make('pilot_agreement', [
            '{{organisation.name}}' => $pilot->organisation->name, '{{venture.name}}' => $pilot->venture->name,
            '{{venture.legal_name}}' => $pilot->venture->legal_name ?? $pilot->venture->name, '{{innovator.name}}' => $innovator->name,
            '{{pilot.title}}' => $pilot->title, '{{pilot.problem}}' => $pilot->brief->problem ?? (string) $pilot->proposal,
            '{{pilot.success}}' => $pilot->brief->success ?? 'as agreed in the milestones below', '{{pilot.weeks}}' => (string) ($pilot->brief->duration_weeks ?? 12),
            '{{pilot.budget}}' => number_format((int) max($budget, $total), 0, '.', ' '),
        ], [['user_id' => $admin->id, 'role' => 'organisation'], ['user_id' => $innovator->id, 'role' => 'venture']], $pilot, $pilot->venture_id, $appendix);

        $pilot->update(['agreement_document_id' => $document->id]);
        app(RecordAuditEvent::class)->handle('pilot.agreement_prepared', $pilot, [], ['document' => $document->id]);
        app(Notifier::class)->send($innovator, Category::Applications, 'Pilot agreement ready to sign: '.$pilot->title,
            $pilot->organisation->name.' prepared the pilot agreement. Read it and sign with a code.', '/documents/legal/'.$document->id, 'Read and sign', urgent: true);

        return null;
    }

    /** The organisation withdraws a draft that is not fully signed, to change the milestones. */
    public static function withdraw(Pilot $pilot): bool
    {
        $document = self::document($pilot);
        if ($document === null || $document->status === 'signed') {
            return false;
        }
        $document->update(['status' => 'withdrawn']);
        $pilot->update(['agreement_document_id' => null]);
        app(RecordAuditEvent::class)->handle('pilot.agreement_withdrawn', $pilot, [], ['document' => $document->id]);

        return true;
    }
}
