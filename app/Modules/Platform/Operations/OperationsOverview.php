<?php

namespace App\Modules\Platform\Operations;

use App\Models\User;
use App\Modules\Ecosystem\Models\ProviderProfile;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Enums\VerificationStatus;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReview;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * S7-A1 Everything staff must act on, in one place: key figures, the pipeline, queues with
 * targets, and one list of items needing attention: overdue first, safeguarding first of all.
 */
final class OperationsOverview
{
    /** @return array<string, mixed> */
    public static function build(): array
    {
        $items = self::items();
        $queues = [];
        foreach (collect($items)->groupBy('queue') as $group) {
            $first = $group->first();
            $queues[] = ['queue' => $first['queue'], 'label' => $first['queueLabel'], 'url' => $first['queueUrl'], 'target' => $first['targetHours'],
                'count' => $group->count(), 'overdue' => $group->where('overdue', true)->count(), 'oldestHours' => (int) $group->max('ageHours')];
        }

        // ★ Safeguarding first, then overdue, then the closest to its target.
        usort($items, fn (array $a, array $b): int => [$b['safeguarding'], $b['overdue'], $a['dueInHours']] <=> [$a['safeguarding'], $a['overdue'], $b['dueInHours']]);

        $popiaClosed = SafeguardingCase::where('kind', 'popia')->whereNotNull('resolved_at')->get(['resolved_at', 'due_at']);
        $onTime = $popiaClosed->filter(fn (SafeguardingCase $c): bool => $c->due_at === null || $c->resolved_at === null || $c->resolved_at->lte($c->due_at))->count();

        return [
            'figures' => [
                'people' => User::count(),
                'newThisWeek' => User::where('created_at', '>=', now()->startOfWeek())->count(),
                'listedVentures' => Venture::where('status', VentureStatus::Live)->count(),
                'raised' => (int) FundingRound::verified()->sum('total_raised'),
                'revenueThisMonth' => (int) Invoice::where('status', 'paid')->where('paid_at', '>=', now()->startOfMonth())->sum('total_cents'),
                'popiaOnTime' => $popiaClosed->isEmpty() ? null : (int) round($onTime / $popiaClosed->count() * 100),
            ],
            // QA GE-017 One set of figures for both staff views: people per role (a person can hold several), plus those with none yet.
            'roles' => self::roleCounts(),
            'pipeline' => [
                'ventures' => Venture::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
                'reviews' => VentureReview::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            ],
            'queues' => $queues,
            'attention' => array_slice($items, 0, 25),
        ];
    }

    /** @return list<array{queue: string, queueLabel: string, queueUrl: string, title: string, url: string, targetHours: int, ageHours: int, dueInHours: int, overdue: bool, safeguarding: bool}> */
    private static function items(): array
    {
        $items = [];
        $add = function (string $queue, string $label, string $queueUrl, string $title, string $url, int $target, Carbon $since, ?Carbon $due = null, bool $safeguarding = false) use (&$items): void {
            $due ??= $since->copy()->addHours($target);
            $items[] = [
                'queue' => $queue, 'queueLabel' => $label, 'queueUrl' => $queueUrl, 'title' => $title, 'url' => $url, 'targetHours' => $target,
                'ageHours' => (int) $since->diffInHours(now()), 'dueInHours' => (int) now()->diffInHours($due, false), 'overdue' => $due->isPast(), 'safeguarding' => $safeguarding,
            ];
        };

        foreach (SafeguardingCase::whereIn('status', SafeguardingCase::ACTIVE)->get() as $c) {
            $add('cases.'.$c->kind, SafeguardingCase::KINDS[$c->kind] ?? $c->kind, '/admin/cases', (SafeguardingCase::KINDS[$c->kind] ?? 'Case').' #'.$c->id.($c->involves_minor ? ' (involves a minor)' : ''),
                '/admin/cases/'.$c->id, SafeguardingCase::TARGETS[$c->kind] ?? 72, $c->created_at, $c->due_at, $c->kind === 'safeguarding');
        }
        foreach (VentureReview::with('venture:id,name')->whereIn('status', VentureReview::ACTIVE)->get() as $r) {
            $add('reviews', 'Due diligence', '/admin/reviews', 'Review: '.$r->venture->name, '/admin/reviews/'.$r->id, 240, $r->submitted_at, $r->due_at);
        }
        foreach (IdentityVerification::with('user:id,name')->where('status', VerificationStatus::Submitted)->get() as $v) {
            $add('identity', 'Identity checks', '/admin/kyc', 'Identity check: '.$v->user->name, '/admin/kyc/'.$v->id, 48, $v->submitted_at);
        }
        foreach (MentorApplication::with('user:id,name')->where('status', MentorApplication::SUBMITTED)->get() as $a) {
            $add('mentors', 'Mentor vetting', '/admin/mentors', 'Mentor application: '.$a->user->name, '/admin/mentors/'.$a->id, 120, $a->submitted_at);
        }
        foreach (ProviderProfile::whereNull('verified_at')->whereNotNull('submitted_at')->get() as $p) {
            $add('providers', 'Provider checks', '/admin/providers', 'Provider: '.$p->business_name, '/admin/providers', 72, $p->submitted_at ?? now());
        }
        foreach (FundingRound::with('venture:id,name')->where('status', 'closed')->get() as $round) {
            $add('rounds', 'Round checks', '/admin/deals?tab=rounds', 'Round close: '.$round->venture->name, '/admin/deals?tab=rounds', 72, $round->closed_at);
        }
        foreach (Invoice::where('status', 'open')->whereNotNull('proof_document_id')->get() as $i) {
            $add('payments', 'Payment proofs', '/admin/billing?tab=invoices', 'EFT proof for invoice '.$i->reference, '/admin/billing?tab=invoices', 24, $i->created_at);
        }
        foreach (ContentReport::where('status', 'open')->get() as $r) {
            $add('moderation', 'Moderation', '/admin/moderation', 'Reported '.strtolower(Moderation::TYPES[$r->content_type]['label'] ?? 'content'), '/admin/moderation', ContentReport::TARGET_HOURS, $r->created_at ?? now());
        }

        return $items;
    }

    /**
     * People per role, by the role's name as people read it, with "No role yet" for accounts without one.
     *
     * @return Collection<string, int>
     */
    public static function roleCounts(): Collection
    {
        $counts = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->selectRaw('roles.name as role, count(distinct model_has_roles.model_id) as total')->groupBy('roles.name')->orderByDesc('total')->pluck('total', 'role')
            ->mapWithKeys(fn ($n, $role): array => [Role::tryFrom((string) $role)?->label() ?? ucfirst(str_replace('_', ' ', (string) $role)) => (int) $n]);
        $none = User::whereNotIn('id', DB::table('model_has_roles')->where('model_type', (new User)->getMorphClass())->select('model_id'))->count();

        return $none > 0 ? $counts->put('No role yet', $none) : $counts;
    }
}
