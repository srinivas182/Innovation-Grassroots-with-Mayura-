<?php

namespace App\Modules\Identity\Support;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Support\CampusAmbassadors;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Enums\VerificationStatus;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Support\MentorVetting;
use App\Modules\Platform\Achievements\Achievements;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

/**
 * S26 Part B "Verified member": one check for every role except students and innovators, because every one of them
 * works near students. HQ approves once every step has passed, and never without a criminal record check result.
 * Until then the person reaches only the check itself, Help and Settings.
 */
class TrustCheck
{
    /** Roles that need the check, in the order the main role is chosen when someone holds several. */
    public const ROLES = [
        Role::Mentor, Role::OrganisationAdmin, Role::CorporateAdmin, Role::ServiceProvider, Role::Investor, Role::IdeaBuyer, Role::CampusAmbassador,
    ];

    /** Roles that upload registration documents for their organisation or business. */
    public const ORGANISATION_ROLES = [Role::OrganisationAdmin, Role::CorporateAdmin, Role::ServiceProvider];

    /** Paths a person waiting for the check may still open. */
    public const OPEN_PATHS = [
        'trust-check', 'verify-identity', 'settings', 'support', 'help', 'notifications', 'mentor/apply', 'mentor/status',
        'logout', 'consent', 'p/', 'privacy', 'terms', 'status', 'documents',
    ];

    /** @return list<string> */
    public static function roleValues(): array
    {
        return array_map(fn (Role $r): string => $r->value, self::ROLES);
    }

    public static function mainRole(User $user): ?Role
    {
        foreach (self::ROLES as $role) {
            if ($user->hasRole($role->value)) {
                return $role;
            }
        }

        return null;
    }

    /** Starts (or returns) the person's check when they hold a role that needs one. */
    public static function start(User $user): ?MemberCheck
    {
        $role = self::mainRole($user);
        if ($role === null) {
            return null;
        }
        $check = MemberCheck::firstOrCreate(['user_id' => $user->id], ['role' => $role->value, 'status' => MemberCheck::IN_PROGRESS]);
        if ($check->status === MemberCheck::APPROVED && $check->role !== $role->value && $user->verified_at === null) {
            $check->update(['status' => MemberCheck::IN_PROGRESS]);
        }

        return $check;
    }

    /** True while the person must finish the check before using the platform. Staff and people with no check pass. */
    public static function blocks(User $user): bool
    {
        if ($user->can('staff')) {
            return false;
        }
        $check = MemberCheck::where('user_id', $user->id)->first();

        return $check !== null && $check->status !== MemberCheck::APPROVED
            && in_array($user->active_role, self::roleValues(), true);
    }

    /**
     * The steps for this person, what they do and whether each has passed.
     *
     * @return array<string, array{label: string, who: string, passed: bool, hint: string}>
     */
    public static function steps(User $user, MemberCheck $check): array
    {
        $role = Role::tryFrom($check->role) ?? Role::Mentor;
        $id = IdentityVerification::where('user_id', $user->id)->latest('id')->first();
        $steps = [
            'contact' => ['label' => 'Phone and email confirmed', 'who' => 'You', 'passed' => $user->mobile_verified_at !== null && $user->email_verified_at !== null,
                'hint' => 'Done when you signed up.'],
            'identity' => ['label' => 'ID document and selfie', 'who' => 'You', 'passed' => $user->verified_at !== null || ($id !== null && $id->status !== VerificationStatus::Rejected),
                'hint' => 'A photo or scan of your ID, passport or driving licence, and a selfie holding it.'],
            'conduct' => ['label' => 'Code of conduct accepted', 'who' => 'You', 'passed' => Consents::acceptedConduct($user, $role),
                'hint' => 'How we keep students and young people safe on the platform.'],
            'criminal_consent' => ['label' => 'Permission for a criminal record check', 'who' => 'You', 'passed' => $check->criminal_consent_at !== null,
                'hint' => 'HQ checks for a criminal record before approving anyone who works near students.'],
        ];
        if ($role === Role::Mentor) {
            $application = MentorApplication::where('user_id', $user->id)->latest('id')->first();
            $checked = $application?->references()->whereNotNull('checked_at')->count() ?? 0;
            $steps['application'] = ['label' => 'Mentor application with two references', 'who' => 'You', 'passed' => $application !== null,
                'hint' => 'Your experience and two people HQ can call.'];
            $steps['references'] = ['label' => 'References called ('.min($checked, MentorVetting::REFERENCES_NEEDED).' of '.MentorVetting::REFERENCES_NEEDED.')', 'who' => 'HQ',
                'passed' => $checked >= MentorVetting::REFERENCES_NEEDED, 'hint' => 'HQ calls your two references.'];
        }
        if (in_array($role, self::ORGANISATION_ROLES, true)) {
            $steps['registration'] = ['label' => 'Registration documents', 'who' => 'You', 'passed' => $check->documents()->where('checklist_item', 'registration')->exists(),
                'hint' => $role === Role::ServiceProvider ? 'Your company or sole-trader registration (CIPC), or professional registration.' : 'Company, NPC/NPO or municipal registration.'];
        }
        if ($role === Role::CampusAmbassador) {
            $campus = CampusAmbassadors::campusOf($user);
            $steps['campus'] = ['label' => $campus !== null ? 'Campus: '.$campus->label() : 'Choose your campus', 'who' => 'You', 'passed' => $campus !== null,
                'hint' => 'One ambassador a campus. It is held for you while HQ checks your details.'];
        }
        // S52 A record found passes only when HQ has read it and decided it does not stand in the way (with a written reason).
        $accepted = $check->criminal_result === 'record' && ! empty($check->criminal_raw['accepted_at'] ?? null);
        $steps['criminal'] = ['label' => 'Criminal record check result', 'who' => 'HQ', 'passed' => $check->criminal_result === 'clear' || $accepted,
            'hint' => match (true) {
                $accepted => 'HQ read the result and accepted it.',
                $check->criminal_result === 'record' => 'A record was found. HQ will contact you, and you can explain before anything is decided.',
                $check->criminal_status === 'awaiting_capture' => 'Have your fingerprints taken, free, at any PostNet or Jetline with your ID. No booking needed.',
                $check->criminal_status === 'ordered' => 'Your check is with SAPS. Results usually come within 2 to 48 hours.',
                default => 'HQ records the result before approving.',
            }];

        return $steps;
    }

    /** Everything the person does themselves is done, so it can go to HQ. */
    public static function readyToSend(User $user, MemberCheck $check): bool
    {
        return collect(self::steps($user, $check))->where('who', 'You')->every(fn (array $s): bool => $s['passed']);
    }

    /** Every step, including HQ's own, has passed: only then can HQ approve. */
    public static function readyToApprove(User $user, MemberCheck $check): bool
    {
        return collect(self::steps($user, $check))->every(fn (array $s): bool => $s['passed']);
    }

    public static function send(User $user, MemberCheck $check): void
    {
        $check->update(['status' => MemberCheck::SUBMITTED, 'submitted_at' => now()]);
        app(RecordAuditEvent::class)->handle('trust_check.submitted', $check);
        // S30 Staff are told after the page has answered, so emailing every staff member never makes the person wait.
        $label = Role::from($check->role)->label();
        defer(function () use ($user, $check, $label): void {
            foreach (User::role([Role::Admin->value, Role::Moderator->value])->get() as $staff) {
                app(Notifier::class)->send($staff, Category::Account, $user->name.' sent their verification', $label.' · review the documents and record the criminal check.', '/admin/verifications/'.$check->id, 'Review');
            }
        });
    }

    /** HQ's decision. Approving verifies the person, their ID, their mentor application and their organisations. */
    public static function decide(MemberCheck $check, string $decision, ?string $note, User $staff): void
    {
        $person = $check->user;
        DB::transaction(function () use ($check, $decision, $note, $staff, $person): void {
            $status = ['approve' => MemberCheck::APPROVED, 'reject' => MemberCheck::REJECTED, 'more_info' => MemberCheck::MORE_INFO][$decision];
            $check->update(['status' => $status, 'decided_by' => $staff->id, 'decided_at' => now(), 'decision_note' => $note]);
            $id = IdentityVerification::where('user_id', $person->id)->latest('id')->first();
            if ($decision === 'approve') {
                $person->forceFill(['verified_at' => $person->verified_at ?? now()])->save();
                $id?->update(['status' => VerificationStatus::Approved, 'reviewed_by' => $staff->id, 'reviewed_at' => now()]);
                $application = MentorApplication::where('user_id', $person->id)->where('status', MentorApplication::SUBMITTED)->latest('id')->first();
                if ($application !== null) {
                    $application->update(['status' => MentorApplication::APPROVED, 'background_check' => 'passed', 'decided_by' => $staff->id, 'decided_at' => now()]);
                    Achievements::issue($person, 'mentor_accreditation', 'Accredited mentor: identity, references, background check, training and code of conduct', 'Grassroots Enterprise', $application);
                    MentorVetting::prefillProfile($person);
                    MentorVetting::announceIfListed($person);
                }
                // S27 Campus ambassadors get their campus chapter; sponsors their organisation and sponsor portal.
                CampusAmbassadors::activate($person, $staff);
                CampusAmbassadors::approveSponsor($person, $staff);
                Organisation::whereNull('verified_at')->whereHas('members', fn ($q) => $q->where('users.id', $person->id)->where('organisation_user.role', 'admin'))
                    ->update(['verified_at' => now()]);
            } elseif ($decision === 'reject') {
                ($campus = CampusAmbassadors::campusOf($person)) !== null && CampusAmbassadors::release($campus);
                $id?->update(['status' => VerificationStatus::Rejected, 'review_note' => $note, 'reviewed_by' => $staff->id, 'reviewed_at' => now()]);
            }
        });
        app(RecordAuditEvent::class)->handle('trust_check.'.$decision, $check, [], ['note' => $note]);
        $title = ['approve' => 'You are a Verified member', 'reject' => 'Your verification was not approved', 'more_info' => 'HQ needs something more for your verification'][$decision];
        app(Notifier::class)->send($person, Category::Account, $title, $note ?? ($decision === 'approve' ? 'Everything on the platform is open to you now.' : null), $decision === 'approve' ? '/dashboard' : '/trust-check', 'Open', urgent: true);
    }

    /** The role as people know it: a sponsor is an organisation admin underneath. */
    public static function roleLabel(MemberCheck $check): string
    {
        return $check->user->profile?->joined_as === 'sponsor' ? 'Sponsor / funder' : (Role::tryFrom($check->role)?->label() ?? $check->role);
    }

    /** S52 $staff is null when the result came from the provider (HURU) rather than being typed in by HQ. */
    public static function recordCriminal(MemberCheck $check, string $result, ?string $reference, ?string $note, ?User $staff): void
    {
        $before = ['criminal_result' => $check->criminal_result];
        $check->update(['criminal_result' => $result, 'criminal_reference' => $reference, 'criminal_note' => $note, 'criminal_checked_by' => $staff?->id, 'criminal_checked_at' => now()]);
        // Mentors' own vetting record follows the same result.
        MentorApplication::where('user_id', $check->user_id)->where('status', MentorApplication::SUBMITTED)->update(['background_check' => $result === 'clear' ? 'passed' : 'failed']);
        app(RecordAuditEvent::class)->handle('trust_check.criminal_recorded', $check, $before, ['criminal_result' => $result]);
    }
}
