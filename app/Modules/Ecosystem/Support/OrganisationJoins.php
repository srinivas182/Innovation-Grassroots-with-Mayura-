<?php

namespace App\Modules\Ecosystem\Support;

use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\OrganisationJoinRequest;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\OrganisationMentor;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;

/**
 * S25 Part B Mentors and students can ask, at sign-up, to belong to a verified organisation. The organisation's admins
 * approve (mentors join its mentor community; students become members) or decline.
 */
class OrganisationJoins
{
    /** Organisations a mentor can belong to: support organisations and service providers. */
    public const MENTOR_TYPES = [
        OrganisationType::Incubator, OrganisationType::University, OrganisationType::TvetCollege, OrganisationType::Seta, OrganisationType::EsdProgramme,
        OrganisationType::CommunityHub, OrganisationType::ServiceProvider, OrganisationType::Ngo, OrganisationType::CampusChapter, OrganisationType::Accelerator,
        OrganisationType::MakerSpace, OrganisationType::LivingLab, OrganisationType::SciencePark, OrganisationType::TechTransfer, OrganisationType::Foundation,
    ];

    /** Organisations a student or innovator studies or builds with. */
    public const STUDENT_TYPES = [
        OrganisationType::University, OrganisationType::TvetCollege, OrganisationType::School, OrganisationType::Incubator, OrganisationType::CommunityHub,
        OrganisationType::CampusChapter, OrganisationType::Accelerator, OrganisationType::MakerSpace, OrganisationType::Ngo, OrganisationType::SciencePark,
    ];

    /** @return list<array{id: int, name: string, type: string}> Verified organisations to choose from, by kind. */
    public static function options(string $kind): array
    {
        $types = array_map(fn (OrganisationType $t): string => $t->value, $kind === OrganisationJoinRequest::MENTOR ? self::MENTOR_TYPES : self::STUDENT_TYPES);

        return Organisation::whereNotNull('verified_at')->whereIn('type', $types)->orderBy('name')->get(['id', 'name', 'type'])
            ->map(fn (Organisation $o): array => ['id' => $o->id, 'name' => $o->name, 'type' => $o->type->label()])->values()->all();
    }

    public static function allowed(int $organisationId, string $kind): bool
    {
        return in_array($organisationId, array_column(self::options($kind), 'id'), true);
    }

    public static function request(User $user, Organisation $organisation, string $kind): OrganisationJoinRequest
    {
        $request = OrganisationJoinRequest::updateOrCreate(
            ['organisation_id' => $organisation->id, 'user_id' => $user->id, 'kind' => $kind],
            ['status' => OrganisationJoinRequest::REQUESTED, 'decided_by' => null, 'decided_at' => null],
        );
        $what = $kind === OrganisationJoinRequest::MENTOR ? 'mentor with' : 'join';
        foreach ($organisation->members()->wherePivot('role', 'admin')->get() as $admin) {
            app(Notifier::class)->send($admin, Category::Applications, $user->name.' asked to '.$what.' '.$organisation->name,
                'Approve or decline under Join requests.', '/organisations/'.$organisation->slug.'/mentors', 'Review');
        }
        app(RecordAuditEvent::class)->handle('organisation.join_requested', $organisation, [], ['user' => $user->id, 'kind' => $kind]);

        return $request;
    }

    public static function decide(OrganisationJoinRequest $request, bool $approve, User $by): void
    {
        $request->update(['status' => $approve ? OrganisationJoinRequest::APPROVED : OrganisationJoinRequest::DECLINED, 'decided_by' => $by->id, 'decided_at' => now()]);
        $organisation = $request->organisation;
        $person = $request->user;

        if ($approve && $request->kind === OrganisationJoinRequest::MENTOR) {
            $membership = OrganisationMentor::firstOrNew(['organisation_id' => $organisation->id, 'mentor_id' => $person->id]);
            $membership->fill(['status' => OrganisationMentor::ACTIVE, 'invited_by' => $by->id, 'joined_at' => $membership->joined_at ?? now()])->save();
            MentorProfile::where('user_id', $person->id)->whereNull('home_organisation_id')->update(['home_organisation_id' => $organisation->id]);
        } elseif ($approve) {
            $organisation->members()->syncWithoutDetaching([$person->id => ['role' => 'member']]);
        }

        app(Notifier::class)->send($person, Category::Applications,
            $approve ? $organisation->name.' approved you' : $organisation->name.' declined your request',
            $approve ? ($request->kind === OrganisationJoinRequest::MENTOR ? 'You are now part of their mentor community.' : 'You are now a member.')
                : 'You can still use the platform on your own, or ask another organisation.', '/dashboard');
        app(RecordAuditEvent::class)->handle($approve ? 'organisation.join_approved' : 'organisation.join_declined', $organisation, [], ['user' => $person->id, 'kind' => $request->kind]);
    }
}
