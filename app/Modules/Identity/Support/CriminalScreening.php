<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Integrations\Contracts\BackgroundCheckProvider;
use App\Modules\Platform\Integrations\Data\ScreeningResult;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use App\Modules\Ventures\Documents\DocumentStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * S52 Automatic criminal record checks through a provider (HURU), when switched on in Admin → Integrations.
 * Off, nothing here runs and HQ records results by hand as before; on, HQ can still record a result by hand.
 *
 * Decisions stay with people: a clear result passes the step; a record found never rejects anyone by itself. It holds
 * the application (or, for an approved member, stops new teams) and asks HQ to decide, and the person can explain.
 */
final class CriminalScreening
{
    public static function provider(): BackgroundCheckProvider
    {
        return app(BackgroundCheckProvider::class);
    }

    public static function enabled(): bool
    {
        return self::provider()->canRequest();
    }

    /** South African ID numbers: 13 digits, a real date of birth and the Luhn check digit. */
    public static function validSaId(string $id): bool
    {
        if (! preg_match('/^\d{13}$/', $id) || ! checkdate((int) substr($id, 2, 2), (int) substr($id, 4, 2), 2000 + (int) substr($id, 0, 2))) {
            return false;
        }
        $sum = 0;
        foreach (str_split(strrev($id)) as $i => $digit) {
            $d = (int) $digit * ($i % 2 === 1 ? 2 : 1);
            $sum += $d > 9 ? $d - 9 : $d;
        }

        return $sum % 10 === 0;
    }

    /** After permission is given: look the person up, and order straight away when that is switched on. */
    public static function start(MemberCheck $check): void
    {
        if (! self::enabled() || $check->criminal_id_number === null || $check->criminal_result !== null) {
            return;
        }
        self::lookup($check);
        if ($check->criminal_status === 'ready' && self::provider()->automatic()) {
            self::order($check, null);
        }
    }

    public static function lookup(MemberCheck $check): void
    {
        try {
            $check->update(['criminal_status' => self::provider()->prepare($check), 'criminal_provider' => 'huru']);
        } catch (Throwable $e) {
            self::failed($check, $e);
        }
    }

    public static function order(MemberCheck $check, ?User $staff): void
    {
        try {
            $answer = self::provider()->request($check);
            $check->update(['criminal_status' => 'ordered', 'criminal_reference' => $answer['reference'], 'criminal_payment_url' => $answer['payment_url'],
                'criminal_ordered_at' => now(), 'criminal_provider' => 'huru']);
            app(RecordAuditEvent::class)->handle('trust_check.criminal_ordered', $check, [], ['reference' => $answer['reference'], 'by' => $staff?->id]);
            if ($answer['payment_url'] !== null) {
                self::tellStaff($check, 'Pay for the criminal record check of '.$check->user->name, 'HURU needs payment before it sends the report.');
            }
        } catch (Throwable $e) {
            self::failed($check, $e);
        }
    }

    /** Asks the provider for the result of an ordered check (the "Fetch result" button, and a safety net when a postback was missed). */
    public static function fetch(MemberCheck $check): bool
    {
        try {
            $result = self::provider()->fetch($check);
        } catch (Throwable $e) {
            self::failed($check, $e);

            return false;
        }
        if ($result === null) {
            return false;
        }
        self::receive($check, $result);

        return true;
    }

    /** The person's fingerprints have been captured at a store. */
    public static function captured(MemberCheck $check): void
    {
        if (! in_array($check->criminal_status, ['awaiting_capture', 'failed', null], true)) {
            return;
        }
        $check->update(['criminal_status' => 'ready']);
        if (self::provider()->automatic()) {
            self::order($check, null);
        } else {
            self::tellStaff($check, $check->user->name.'’s fingerprints are on file', 'Run the criminal record check from their verification.');
        }
    }

    public static function receive(MemberCheck $check, ScreeningResult $result): void
    {
        $check->update(['criminal_raw' => array_merge($check->criminal_raw ?? [], ['last_report' => $result->raw, 'received_at' => now()->toIso8601String()])]);
        if ($result->reportPdf !== null) {
            $path = tempnam(sys_get_temp_dir(), 'crc');
            file_put_contents($path, $result->reportPdf);
            $doc = app(DocumentStorage::class)->store(new UploadedFile($path, 'criminal-record-check-'.$check->id.'.pdf', 'application/pdf', null, true), $check, $check->user);
            $check->update(['criminal_document_id' => $doc->id]);
            @unlink($path);
        }
        if ($result->result === null) {
            // Never decided on a guess: HQ reads the report and records the result by hand.
            $check->update(['criminal_status' => 'needs_review']);
            self::tellStaff($check, 'Read the criminal record report for '.$check->user->name, 'The report could not be read automatically. Record the result by hand.');

            return;
        }

        $wasApproved = $check->status === MemberCheck::APPROVED;
        TrustCheck::recordCriminal($check, $result->result, $result->reference, $result->note ?? ($result->result === 'record' ? 'Record found by HURU. See the report.' : null), null);
        $months = self::provider()->refreshMonths();
        $check->update(['criminal_status' => 'done', 'criminal_payment_url' => null, 'criminal_provider' => 'huru',
            'criminal_next_due_on' => $result->result === 'clear' ? now()->addMonthsNoOverflow($months)->toDateString() : $check->criminal_next_due_on,
            'criminal_hold_at' => $result->result === 'record' ? ($check->criminal_hold_at ?? now()) : null]);

        if ($result->result === 'record') {
            self::tellStaff($check, 'Record found: '.$check->user->name, ($wasApproved ? 'Yearly check. They cannot take new teams until you decide. ' : 'The application is on hold. ')
                .'Read the report and decide; the person can explain first.', urgent: true);
            app(Notifier::class)->send($check->user, Category::Account, 'Your criminal record check needs a closer look',
                'HQ will contact you and you can explain before anything is decided.', '/trust-check', 'Open', urgent: true);
        }
    }

    /**
     * Yearly checks for approved members: a reminder 30 days before, then the check on the day. Returns how many were ordered.
     */
    public static function refreshDue(): int
    {
        if (! self::enabled()) {
            return 0;
        }
        $ordered = 0;
        MemberCheck::with('user')->where('status', MemberCheck::APPROVED)->whereNotNull('criminal_next_due_on')->whereNotNull('criminal_consent_at')
            ->whereNotNull('criminal_id_number')->where('criminal_next_due_on', '<=', now()->addDays(30)->toDateString())
            ->each(function (MemberCheck $check) use (&$ordered): void {
                if ($check->criminal_next_due_on->toDateString() === now()->addDays(30)->toDateString()) {
                    app(Notifier::class)->send($check->user, Category::Account, 'Your yearly criminal record check is in 30 days',
                        'It uses the fingerprints already on file, so there is nothing to do. You can withdraw permission on your verification page.', '/trust-check', 'Open');

                    return;
                }
                if ($check->criminal_next_due_on->isFuture() || $check->criminal_status === 'ordered') {
                    return;
                }
                // The last result stands until the new one arrives.
                $check->update(['criminal_status' => null]);
                self::lookup($check);
                if ($check->criminal_status === 'ready') {
                    self::order($check, null);
                    $ordered++;
                }
            });

        return $ordered;
    }

    /** "880101****087" for staff. */
    public static function masked(?string $id): ?string
    {
        return $id === null ? null : substr($id, 0, 6).'****'.substr($id, -3);
    }

    private static function failed(MemberCheck $check, Throwable $e): void
    {
        Log::warning('Criminal record check provider failed', ['check' => $check->id, 'error' => $e->getMessage()]);
        $check->update(['criminal_status' => 'failed']);
        self::tellStaff($check, 'The criminal record check provider could not be reached', 'Try again from '.$check->user->name.'’s verification, or record the result by hand.');
    }

    private static function tellStaff(MemberCheck $check, string $title, string $body, bool $urgent = false): void
    {
        foreach (User::role([Role::Admin->value, Role::Moderator->value])->get() as $staff) {
            app(Notifier::class)->send($staff, Category::Account, $title, $body, '/admin/verifications/'.$check->id, 'Open', urgent: $urgent);
        }
    }
}
