<?php

namespace App\Modules\Ecosystem\Support;

use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Campus;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Sponsors\SponsorProfile;
use App\Modules\Identity\Enums\Role;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * S27 One campus ambassador a campus. A campus is claimed at sign-up (so nobody else can pick it), becomes the
 * ambassador's with its campus chapter once HQ verifies them, and is released if HQ says no. Sponsors who sign up get
 * their organisation and sponsor portal once HQ verifies them.
 */
final class CampusAmbassadors
{
    /** What sponsors can be. */
    public const SPONSOR_TYPES = [
        'government_department' => 'Government department or agency', 'seta' => 'SETA', 'corporate' => 'Company',
        'foundation' => 'Foundation or trust', 'ngo' => 'NGO or NPC', 'municipality' => 'Municipality',
    ];

    /** @return list<array{id: int, label: string, province: string, kind: string, taken: bool}> every active campus, for the sign-up picker */
    public static function options(): array
    {
        return Campus::where('active', true)->orderBy('institution')->orderBy('name')->get()
            ->map(fn (Campus $c): array => ['id' => $c->id, 'label' => $c->label(), 'province' => $c->province, 'kind' => $c->kind, 'taken' => $c->ambassador_id !== null])
            ->values()->all();
    }

    /** Claims a free campus for a new ambassador; nobody else can pick it while HQ checks them. */
    public static function claim(User $user, int $campusId): Campus
    {
        return DB::transaction(function () use ($user, $campusId): Campus {
            $campus = Campus::whereKey($campusId)->where('active', true)->lockForUpdate()->first();
            if ($campus === null || ($campus->ambassador_id !== null && $campus->ambassador_id !== $user->id)) {
                throw ValidationException::withMessages(['campus_id' => 'That campus already has an ambassador. Choose another campus.']);
            }
            Campus::where('ambassador_id', $user->id)->whereKeyNot($campus->id)->update(['ambassador_id' => null, 'ambassador_status' => null, 'claimed_at' => null]);
            $campus->update(['ambassador_id' => $user->id, 'ambassador_status' => Campus::PENDING, 'claimed_at' => now()]);
            app(RecordAuditEvent::class)->handle('campus.claimed', $campus, [], ['user' => $user->id]);

            return $campus;
        });
    }

    public static function campusOf(User $user): ?Campus
    {
        return Campus::where('ambassador_id', $user->id)->first();
    }

    /** HQ verified the ambassador: the campus is theirs, with its chapter, their referral link and the chapter menu. */
    public static function activate(User $user, User $staff): void
    {
        $campus = self::campusOf($user);
        if ($campus === null) {
            return;
        }
        $chapter = $campus->organisation ?? Organisation::create([
            'name' => Str::limit($campus->institution.' '.$campus->name.' chapter', 150, ''),
            'slug' => Str::slug(Str::limit($campus->institution.' '.$campus->name, 80, '')).'-'.Str::lower(Str::random(4)),
            'type' => OrganisationType::CampusChapter, 'province' => $campus->province, 'created_by' => $staff->id, 'verified_at' => now(),
        ]);
        $campus->update(['organisation_id' => $chapter->id, 'ambassador_status' => Campus::ACTIVE]);
        $chapter->members()->syncWithoutDetaching([$user->id => ['role' => 'ambassador']]);
        $user->assignRole(Role::CampusAmbassador->value);
        $code = ReferralCode::firstOrCreate(['user_id' => $user->id, 'organisation_id' => $chapter->id], ['code' => Str::lower(Str::random(8))]);
        app(RecordAuditEvent::class)->handle('campus.ambassador_activated', $campus, [], ['user' => $user->id]);
        app(Notifier::class)->send($user, Category::Account, 'You are the ambassador for '.$campus->label(),
            'Share your link: '.url('/r/'.$code->code), '/organisations/'.$chapter->slug.'/chapter', 'Open your chapter');
    }

    /** HQ said no, or the ambassador stepped down: the campus is free again. */
    public static function release(Campus $campus): void
    {
        if ($campus->ambassador_id !== null && $campus->organisation_id !== null) {
            DB::table('organisation_user')->where('organisation_id', $campus->organisation_id)->where('user_id', $campus->ambassador_id)->where('role', 'ambassador')->delete();
        }
        app(RecordAuditEvent::class)->handle('campus.released', $campus, ['ambassador' => $campus->ambassador_id], []);
        $campus->update(['ambassador_id' => null, 'ambassador_status' => null, 'claimed_at' => null]);
    }

    /** HQ verified a sponsor who signed up: their organisation and sponsor portal are set up. */
    public static function approveSponsor(User $user, User $staff): void
    {
        $profile = $user->profile;
        if ($profile === null || $profile->joined_as !== 'sponsor') {
            return;
        }
        $mine = Organisation::whereHas('members', fn ($q) => $q->where('users.id', $user->id)->where('organisation_user.role', 'admin'))->first();
        $organisation = $mine ?? Organisation::create([
            'name' => $profile->organisation_name ?: $user->name, 'slug' => Str::slug(Str::limit((string) ($profile->organisation_name ?: $user->name), 80, '')).'-'.Str::lower(Str::random(4)),
            'type' => OrganisationType::tryFrom((string) $profile->organisation_type) ?? OrganisationType::Foundation,
            'province' => $profile->province, 'created_by' => $user->id, 'verified_at' => now(),
        ]);
        $organisation->members()->syncWithoutDetaching([$user->id => ['role' => 'admin']]);
        SponsorProfile::firstOrCreate(['organisation_id' => $organisation->id], ['auto_approve' => false, 'finance_email' => $user->email]);
        app(RecordAuditEvent::class)->handle('sponsor.approved', $organisation, [], ['user' => $user->id, 'by' => $staff->id]);
    }
}
