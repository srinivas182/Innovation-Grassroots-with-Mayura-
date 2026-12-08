<?php

namespace App\Modules\Platform\Ai;

use App\Models\User;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\CohortParticipant;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Investing\Http\Controllers\InvestorPortfolioController;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Investing\PostInvestment\Updates;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\SessionAction;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Mentorship\Models\WeeklyUpdate;
use App\Modules\Platform\Operations\OperationsOverview;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Support\Str;

/**
 * S9.2 A short AI briefing on the mentor, investor, organisation and staff dashboards. It is
 * built only from what the person can already see, saved as a draft, and labelled; the person
 * edits and keeps it, or discards it.
 */
class DashboardCopilot
{
    public const CONTEXTS = ['mentor', 'investor', 'organisation', 'staff'];

    public const PROMPTS = [
        'mentor' => 'You help a volunteer mentor on a South African founder platform plan their week. From the teams\' latest weekly updates, goals and open actions, '
            .'list which teams need attention first and why, and one question to ask each. Plain English, short bullet points, no more than 200 words. Do not invent facts.',
        'investor' => 'You help an angel investor on a South African platform catch up on their portfolio. From the monthly updates, plan-versus-actual figures and the founders\' asks, '
            .'summarise what changed, flag anything more than 25% behind plan, and list the asks they could help with. Short bullet points, no more than 200 words. '
            .'This is not investment advice; do not recommend buying or selling. Do not invent facts.',
        'organisation' => 'You help a programme manager at a South African partner organisation. From the cohort figures, summarise progress, point out cohorts that need attention '
            .'and suggest two practical next steps. Short bullet points, no more than 150 words. Do not invent facts.',
        'staff' => 'You help the operations team of a South African founder and investor platform plan today. From the queues and the list of items needing attention, '
            .'suggest the order of work: safeguarding first, then anything overdue. Short bullet points, no more than 150 words. Do not invent facts.',
    ];

    public static function purpose(string $context): string
    {
        return 'dashboard.'.$context;
    }

    public static function allowed(User $user, string $context): bool
    {
        return match ($context) {
            'mentor' => $user->hasRole('mentor'),
            'investor' => $user->hasRole('investor'),
            'organisation' => $user->organisations()->wherePivot('role', 'admin')->exists(),
            'staff' => $user->can('staff'),
            default => false,
        };
    }

    /** What the briefing is built from: only figures already on the person's dashboard. */
    public static function input(User $user, string $context): string
    {
        return match ($context) {
            'mentor' => self::mentor($user),
            'investor' => self::investor($user),
            'organisation' => self::organisation($user),
            default => self::staff(),
        };
    }

    public static function draft(User $user, string $context): AiInteraction
    {
        // One live draft per dashboard: a new one replaces the old.
        AiInteraction::where('user_id', $user->id)->where('purpose', self::purpose($context))->where('status', AiInteraction::DRAFT)
            ->get()->each(fn (AiInteraction $i) => app(AiAssistant::class)->discard($i, $user));

        return app(AiAssistant::class)->draft(self::purpose($context), AiPrompts::get(self::purpose($context)), Str::limit(self::input($user, $context), 15000), $user, $user);
    }

    /** @return array{draft: array{id: int, text: string, at: string}|null, kept: array{text: string, at: string}|null} */
    public static function state(User $user, string $context): array
    {
        $latest = AiInteraction::where('user_id', $user->id)->where('purpose', self::purpose($context))->whereIn('status', [AiInteraction::DRAFT, AiInteraction::APPROVED])->latest('id')->first();

        return [
            'draft' => $latest?->status === AiInteraction::DRAFT ? ['id' => $latest->id, 'text' => $latest->output, 'at' => $latest->created_at?->diffForHumans() ?? ''] : null,
            'kept' => $latest?->status === AiInteraction::APPROVED ? ['text' => (string) $latest->final_output, 'at' => $latest->reviewed_at?->diffForHumans() ?? ''] : null,
        ];
    }

    private static function mentor(User $user): string
    {
        $lines = [];
        foreach (Mentorship::with('team:id,name')->where('mentor_id', $user->id)->where('status', 'active')->get() as $m) {
            $update = WeeklyUpdate::where('team_id', $m->team_id)->latest('id')->first();
            $goals = TeamGoal::where('team_id', $m->team_id)->get();
            $lines[] = 'TEAM '.$m->team->name;
            $lines[] = '- Latest update: '.($update === null ? 'none yet' : 'wins: '.$update->wins.'; blockers: '.($update->blockers ?? 'none').'; asks: '.($update->asks ?? 'none'));
            $lines[] = '- Goals: '.($goals->isEmpty() ? 'none' : $goals->map(fn (TeamGoal $g): string => $g->title.' ('.$g->progress().'%, '.str_replace('_', ' ', $g->status()).')')->implode('; '));
            $lines[] = '- Open actions: '.SessionAction::where('team_id', $m->team_id)->whereNull('done_at')->count();
        }

        return $lines === [] ? 'The mentor has no active teams.' : implode("\n", $lines);
    }

    private static function investor(User $user): string
    {
        $lines = [];
        foreach (InvestorPortfolioController::holdings($user) as $h) {
            $venture = Venture::where('slug', $h['slug'])->first();
            if ($venture === null) {
                continue;
            }
            $update = VentureUpdate::where('venture_id', $venture->id)->orderByDesc('period')->first();
            $behind = array_filter(Updates::planVsActual($venture), fn (array $r): bool => $r['behind']);
            $lines[] = 'VENTURE '.$h['venture'].($h['exit'] !== null ? ' (exited: '.$h['exit'].')' : '');
            $lines[] = '- Latest update: '.($update === null ? 'none yet' : $update->period->format('F Y').': revenue R'.$update->revenue.', customers '.$update->customers
                .', jobs '.$update->jobs.'. Highlights: '.$update->highlights.' Asks: '.($update->asks ?? 'none'));
            $lines[] = '- Behind plan: '.($behind === [] ? 'nothing' : implode('; ', array_map(fn (array $r): string => $r['label'].' '.$r['metric'].' '.$r['gapPercent'].'% behind', $behind)));
        }

        return $lines === [] ? 'The investor has no checked investments yet.' : implode("\n", $lines);
    }

    private static function organisation(User $user): string
    {
        $lines = [];
        foreach ($user->organisations()->wherePivot('role', 'admin')->get() as $organisation) {
            /** @var Organisation $organisation */
            $lines[] = 'ORGANISATION '.$organisation->name.' ('.$organisation->type->value.')';
            foreach (Cohort::whereIn('programme_id', $organisation->programmes()->select('id'))->get() as $cohort) {
                $participants = CohortParticipant::where('cohort_id', $cohort->id);
                $lines[] = '- Cohort '.$cohort->name.': '.(clone $participants)->count().' participants, '.(clone $participants)->whereNotNull('user_id')->count().' joined the platform';
            }
        }

        return $lines === [] ? 'No organisations.' : implode("\n", $lines);
    }

    private static function staff(): string
    {
        $overview = OperationsOverview::build();
        $lines = ['QUEUES'];
        foreach ((array) $overview['queues'] as $q) {
            $lines[] = '- '.$q['label'].': '.$q['count'].' waiting, '.$q['overdue'].' overdue, target '.$q['target'].' hours';
        }
        $lines[] = 'NEEDS ATTENTION (first 15)';
        foreach (array_slice((array) $overview['attention'], 0, 15) as $item) {
            $lines[] = '- '.($item['safeguarding'] ? '[safeguarding] ' : '').($item['overdue'] ? '[overdue] ' : '').$item['title'].' ('.$item['queueLabel'].')';
        }

        return implode("\n", $lines);
    }
}
