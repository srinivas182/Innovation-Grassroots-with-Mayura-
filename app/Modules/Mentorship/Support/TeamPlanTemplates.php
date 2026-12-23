<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Mentorship\Models\PlanMilestone;
use App\Modules\Mentorship\Models\Team;

/**
 * S41c Ready-made plans by stage, and the one plain-text format both the templates and "Draft my plan with AI" use:
 *
 *     # Milestone title | how you will know it is done | weeks
 *     - a task
 *     - another task
 */
final class TeamPlanTemplates
{
    public const PROMPT = 'You help a South African student team and their mentor plan the next three months. '
        .'Write 3 to 5 milestones in plain English, each with 2 to 5 small tasks a student can do in a week. '
        .'Use exactly this format and nothing else:'."\n"
        .'# Milestone title | How we will know it is done | number of weeks'."\n"
        .'- task'."\n"
        .'Keep titles under 80 characters. Only use what is in the notes; do not invent numbers about the team.';

    /** @var array<string, array{label: string, description: string, plan: string}> */
    public const TEMPLATES = [
        'idea' => ['label' => 'Test the idea', 'description' => 'Find out if people want it, before building anything.', 'plan' => <<<'TXT'
# Talk to 20 potential customers | Notes from 20 conversations | 3
- Write 8 interview questions
- Make a list of 30 people to ask
- Do the interviews
- Share the 3 biggest things you learnt
# Find 5 people who would pay | 5 people say yes to a price | 3
- Write a one-page offer with a price
- Show it to the people you interviewed
- Record who said yes, and why the others said no
# Decide: build, change or stop | A decision both of you agree on | 1
- Compare what you learnt with your first idea
- Agree the next step with your mentor
TXT],
        'prototype' => ['label' => 'Build a first version', 'description' => 'A simple version real customers use for a week.', 'plan' => <<<'TXT'
# First working prototype | Three customers use it for a week | 4
- List what the first version must do (and must not)
- Get the parts or tools
- Build it
- Test it yourselves
# Customers try it | Feedback from 3 customers | 3
- Find 3 customers to try it
- Watch them use it and take notes
- Fix the 3 biggest problems
# A price that works | 3 customers pay | 3
- Work out what it costs you to make
- Try a price with each customer
- Record who paid
TXT],
        'pilot' => ['label' => 'Run a pilot', 'description' => 'One paying customer or partner, done properly.', 'plan' => <<<'TXT'
# Agree a pilot | A signed pilot agreement | 3
- List 5 possible pilot partners
- Meet at least 3
- Agree what success looks like
# Run the pilot | The pilot runs for 6 weeks | 6
- Set up with the partner
- Report progress every week
- Fix problems as they come
# Show the results | A one-page result the partner agrees with | 2
- Collect the numbers
- Write what worked and what did not
- Ask the partner for a reference
TXT],
        'raise' => ['label' => 'Get ready to raise', 'description' => 'The numbers and documents investors ask for.', 'plan' => <<<'TXT'
# Clean numbers | Six months of income and costs in one sheet | 3
- Collect bank statements and invoices
- Put them in the monthly sheet
- Ask the mentor to check it
# A pitch that answers the questions | Pitch reviewed by the mentor | 3
- Write the problem, customers and traction
- Say how much you need and what for
- Practise it twice with the mentor
# Documents ready | Data room complete | 2
- Upload company registration and tax number
- Add customer agreements
- Add the team's CVs
TXT],
    ];

    /**
     * @return list<array{title: string, doneWhen: string|null, weeks: int, tasks: list<string>}>
     */
    public static function parse(string $text): array
    {
        $plan = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim($line);
            if (preg_match('/^#{1,3}\s*(.+)$/u', $line, $m) === 1) {
                $parts = array_map('trim', explode('|', $m[1]));
                $title = mb_substr(trim($parts[0], " *\t"), 0, 160);
                if ($title === '') {
                    continue;
                }
                $plan[] = ['title' => $title, 'doneWhen' => isset($parts[1]) && $parts[1] !== '' ? mb_substr($parts[1], 0, 300) : null,
                    'weeks' => max(1, min(26, (int) ($parts[2] ?? 3) ?: 3)), 'tasks' => []];
            } elseif (preg_match('/^(?:[-*•]|\d+[.)])\s+(.+)$/u', $line, $m) === 1 && $plan !== []) {
                $plan[count($plan) - 1]['tasks'][] = mb_substr(trim($m[1]), 0, 200);
            }
        }

        return array_slice(array_values(array_filter($plan, fn (array $p): bool => $p['tasks'] !== [] || $p['doneWhen'] !== null)), 0, 8);
    }

    /**
     * Adds the milestones after any already on the plan, one after the other in time.
     *
     * @param  list<array{title: string, doneWhen: string|null, weeks: int, tasks: list<string>}>  $plan
     */
    public static function apply(Team $team, User $by, array $plan, string $source): int
    {
        $position = (int) PlanMilestone::where('team_id', $team->id)->max('position');
        $start = PlanMilestone::where('team_id', $team->id)->max('due_on');
        $start = $start !== null ? now()->parse($start)->max(now()) : now();
        foreach ($plan as $p) {
            $due = $start->copy()->addWeeks($p['weeks']);
            $m = PlanMilestone::create(['team_id' => $team->id, 'title' => $p['title'], 'done_when' => $p['doneWhen'], 'starts_on' => $start->toDateString(),
                'due_on' => $due->toDateString(), 'position' => ++$position, 'status' => 'todo']);
            foreach ($p['tasks'] as $i => $task) {
                $m->tasks()->create(['title' => $task, 'position' => $i]);
            }
            $start = $due;
        }
        TeamPlanBoard::changed($team, $by);
        TeamPlanBoard::log($team, $by, 'added '.count($plan).' milestones from '.$source);

        return count($plan);
    }
}
