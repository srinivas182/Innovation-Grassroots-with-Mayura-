<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\GuardianConsent;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;

/**
 * S24 POPIA permission to hold and use a person's personal information while they use the platform.
 *
 * Asked for on its own (not bundled with the terms of use), in plain words, recorded with its version,
 * date, how it was given and from which device (audit log). A new VERSION asks everyone again.
 * Under-18s: their parent or guardian gives it (POPIA section 35), through guardian consent.
 * Withdrawing opens a POPIA deletion request, because the platform cannot run an account without this data.
 */
final class DataConsent
{
    public const PURPOSE = 'data_processing';

    /** Change this when the statement changes in a way that matters: everyone is asked again on their next visit. */
    public const VERSION = '2026-12';

    /** What a person agrees to, in plain words. Shown at sign-up, on the sign-in screen and in settings. */
    public const STATEMENT = [
        ['title' => 'What we hold', 'text' => 'Your name, contact details and date of birth; identity and verification documents when a check is needed; your profile; your learning, ideas, teams and ventures; messages and meeting notes on the platform; and, only if you choose to answer them, demographic questions.'],
        ['title' => 'Why we hold it', 'text' => 'To run your account and the roles you chose, keep people safe (identity checks and safeguarding), meet our legal duties (for example FICA checks for investors), and connect you with the mentors, teams, investors and organisations you choose to work with.'],
        ['title' => 'Who sees it', 'text' => 'You decide how much of your profile others see. People you work with see what that work needs. Our staff see it for checks and support. Companies that run parts of the platform for us (hosting, messages, escrow) handle it under contract. We do not sell personal information.'],
        ['title' => 'How long we keep it', 'text' => 'While your account is open. When it closes we delete or anonymise it, except records the law requires us to keep for longer.'],
        ['title' => 'Your rights', 'text' => 'You can ask for a copy, ask us to correct it, object, or withdraw this permission (which closes your account). You can also complain to the Information Regulator.'],
        ['title' => 'Under 18', 'text' => 'A parent or legal guardian gives this permission for anyone under 18.'],
    ];

    public static function current(User $user): ?Consent
    {
        return Consent::where('user_id', $user->id)->where('purpose', self::PURPOSE)
            ->where('version', self::VERSION)->whereNotNull('granted_at')->whereNull('withdrawn_at')->first();
    }

    /** Must this person be asked before they use the platform? */
    public static function needed(User $user): bool
    {
        if (self::current($user) !== null) {
            return false;
        }

        // A child's permission comes from their guardian; while it is pending the guardian screen already stops them.
        return ! ($user->date_of_birth !== null && $user->date_of_birth->age < 18
            && GuardianConsent::where('minor_id', $user->id)->where('status', GuardianConsent::CONSENTED)->exists());
    }

    /** @param  'registration'|'sign_in'|'settings'|'guardian'|'demo'  $how */
    public static function grant(User $user, string $how): Consent
    {
        $consent = Consent::firstOrNew(['user_id' => $user->id, 'purpose' => self::PURPOSE]);
        $renewed = $consent->exists && $consent->version !== self::VERSION;
        // QA E2E-54 A child's permission dates from the day their guardian gave it, so both screens show one date.
        $given = $how === 'guardian' ? (GuardianConsent::where('minor_id', $user->id)->where('status', GuardianConsent::CONSENTED)->latest('id')->value('consented_at') ?? now()) : now();
        $consent->fill(['version' => self::VERSION, 'granted_at' => ($consent->isActive() && ! $renewed) ? $consent->granted_at : $given, 'withdrawn_at' => null])->save();
        app(RecordAuditEvent::class)->handle('consent.granted', $consent, [], ['purpose' => self::PURPOSE, 'version' => self::VERSION, 'how' => $how]);

        // Giving permission again ends a deletion request that only withdrawing opened.
        SafeguardingCase::where('reporter_id', $user->id)->where('kind', 'popia')->where('reason', 'deletion')->where('source', 'consent')
            ->whereIn('status', SafeguardingCase::ACTIVE)->get()
            ->each(fn (SafeguardingCase $c) => $c->update(['status' => 'resolved', 'resolved_at' => now(), 'resolution' => 'The person gave permission again, so nothing was deleted.']));

        return $consent;
    }

    /** Withdraw, and open (or keep) a POPIA deletion request for staff. */
    public static function withdraw(User $user, ?string $reason = null): SafeguardingCase
    {
        $consent = Consent::firstOrNew(['user_id' => $user->id, 'purpose' => self::PURPOSE]);
        $how = $consent->exists && $consent->isActive() ? 'settings' : 'sign_in';
        $consent->fill(['version' => $consent->version ?? self::VERSION, 'withdrawn_at' => now()])->save();
        app(RecordAuditEvent::class)->handle('consent.withdrawn', $consent, [], ['purpose' => self::PURPOSE, 'version' => $consent->version, 'how' => $how]);

        $case = self::openRequest($user);
        if ($case === null) {
            $case = SafeguardingCase::create([
                'kind' => 'popia', 'source' => 'consent', 'reporter_id' => $user->id, 'reason' => 'deletion',
                'subject' => 'Withdrew permission to hold their information: delete the account', 'details' => $reason,
                'involves_minor' => $user->date_of_birth !== null && $user->date_of_birth->age < 18,
            ]);
            app(RecordAuditEvent::class)->handle('case.opened', $case, [], ['kind' => 'popia', 'from' => 'consent']);
            foreach (User::role(['moderator', 'admin'])->get() as $staff) {
                app(Notifier::class)->send($staff, Category::Account, 'New POPIA request #'.$case->id, 'Permission withdrawn: delete the account', '/admin/cases/'.$case->id, 'Open case');
            }
        }

        return $case;
    }

    public static function openRequest(User $user): ?SafeguardingCase
    {
        return SafeguardingCase::where('reporter_id', $user->id)->where('kind', 'popia')->where('reason', 'deletion')
            ->whereIn('status', SafeguardingCase::ACTIVE)->latest('id')->first();
    }
}
