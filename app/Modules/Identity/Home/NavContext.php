<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\QuoteRequest;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Sponsors\Sponsors;
use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\InvestorQuestion;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Operations\ContentReport;
use App\Modules\Ventures\Models\IdeaOffer;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * S21.1 What the menu needs for the role being viewed: the role itself, the venture, organisation or chapter
 * its links point to, and small counters for things waiting. A few cheap counts, shared with every page.
 */
final class NavContext
{
    /** @return array<string, mixed> */
    public static function for(User $user): array
    {
        $role = Home::roleFor($user);
        $context = ['role' => $role, 'roleLabel' => Home::LABELS[$role] ?? 'Member', 'roles' => array_values(array_filter(
            array_map(fn (string $r): ?array => isset(Home::LABELS[$r]) ? ['value' => $r, 'label' => Home::LABELS[$r]] : null, $user->roleNames()),
        )), 'counts' => [], 'venture' => null, 'organisation' => null, 'chapter' => null, 'partnerPortal' => false, 'sponsorPortal' => false, 'hasQuotes' => false];

        try {
            // S22.3 Staff of licensed partners get the partner portal in their menu.
            $context['partnerPortal'] = DB::table('investment_partner_user')->where('user_id', $user->id)->exists();
            // S23.2 Staff of sponsor organisations get the sponsor portal.
            $context['sponsorPortal'] = Sponsors::isMember($user);
            $context = self::fill($user, $role, $context);
            // S57 Anyone who asked a service provider for a quote finds it under My quotes, whatever role they are viewing as.
            $context['hasQuotes'] = QuoteRequest::where('user_id', $user->id)->exists();
            $context['counts']['/quotes'] ??= $context['hasQuotes'] ? QuoteRequest::where('user_id', $user->id)->where('status', 'quoted')->count() : 0;
        } catch (Throwable $e) {
            // The menu must never break a page: counters are a convenience.
            report($e);
        }

        return $context;
    }

    /**
     * @param  array<string, mixed>  $c
     * @return array<string, mixed>
     */
    private static function fill(User $user, string $role, array $c): array
    {
        switch ($role) {
            case 'founder':
            case 'student':
                $venture = FounderHome::primary(FounderHome::ventures($user));
                if ($venture !== null) {
                    $c['venture'] = ['slug' => $venture->slug, 'name' => $venture->name];
                    $c['counts']['/ventures/'.$venture->slug.'/investors'] = InvestorQuestion::where('venture_id', $venture->id)->whereNull('answered_at')->count();
                }
                $c['counts']['/quotes'] = QuoteRequest::where('user_id', $user->id)->where('status', 'quoted')->count();
                // QA 23 Dec: a mentor's question waiting for the student's answer shows on Mentors for you and Teams.
                $questions = MentorshipRequest::where('status', 'question')->whereIn('team_id', $user->teams()->select('teams.id'))->count();
                $c['counts']['/mentors/for-you'] = $questions;
                $c['counts']['/teams'] = $questions;
                break;
            case 'mentor':
                $c['counts']['/mentor/inbox'] = MentorshipRequest::where('mentor_id', $user->id)->where('status', 'open')->count();
                break;
            case 'investor':
                $c['counts']['/investor'] = Commitment::where('user_id', $user->id)->where('status', 'awaiting_signature')->count();
                break;
            case 'idea_buyer':
                $c['counts']['/idea-bank/deals'] = IdeaOffer::where('buyer_id', $user->id)->where('status', 'open')->where('waiting_on', $user->id)->count();
                break;
            case 'service_provider':
                $c['counts']['/provider'] = QuoteRequest::whereHas('provider', fn ($q) => $q->where('user_id', $user->id))->where('status', 'requested')->count();
                break;
            case 'organisation_admin':
            case 'corporate_admin':
                $org = OrganisationHome::pick(Organisation::whereHas('members', fn ($q) => $q->where('users.id', $user->id)->where('organisation_user.role', 'admin'))->get(),
                    $role === 'corporate_admin');
                $c['organisation'] = $org === null ? null : ['slug' => $org->slug, 'name' => $org->name, 'type' => $org->type->value];
                break;
            case 'campus_ambassador':
                $code = ReferralCode::with('organisation:id,slug,name')->where('user_id', $user->id)->whereNotNull('organisation_id')->first();
                $c['chapter'] = $code?->organisation === null ? null : ['slug' => $code->organisation->slug, 'name' => $code->organisation->name];
                break;
            case 'admin':
            case 'moderator':
                $c['counts'] = [
                    '/admin/cases' => SafeguardingCase::whereNull('resolved_at')->count(),
                    '/admin/moderation' => ContentReport::where('status', 'open')->count(),
                    '/admin/verifications' => MemberCheck::where('status', MemberCheck::SUBMITTED)->count(),
                ];
                break;
        }
        // S36 The Inbox tab counts everything waiting for this person in the role being viewed.
        $c['counts']['/inbox'] = ActionInbox::count($user, $role);
        $c['counts'] = array_filter($c['counts'], fn (int $n): bool => $n > 0);

        return $c;
    }
}
