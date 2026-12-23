import { router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { pretty } from '@/components/teams/team-fields';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { ProgressBar } from '@/components/ui/progress-bar';

export interface TeamGoal {
    id: number;
    title: string;
    metric: string;
    target: number;
    current: number;
    dueOn: string | null;
    progress: number;
    status: 'done' | 'on_track' | 'at_risk' | 'overdue';
    projection?: { projected: number; willMeet: boolean } | null;
}

const STATUS: Record<TeamGoal['status'], ['success' | 'warning' | 'danger' | 'info', string]> = {
    done: ['info', 'Done'],
    on_track: ['success', 'On track'],
    at_risk: ['warning', 'At risk'],
    overdue: ['danger', 'Overdue'],
};
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';
const num = (n: number) => new Intl.NumberFormat('en-ZA').format(n);

type GoalForm = { title: string; metric: string; target: string; due_on: string };

function Progress({ teamSlug, goal }: { teamSlug: string; goal: TeamGoal }) {
    const [value, setValue] = useState(String(goal.current));
    return (
        <form
            className="flex items-center gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                router.patch(route('mentorship.teams.goals.update', [teamSlug, goal.id]), { current: value }, { preserveScroll: true });
            }}
        >
            <Input
                aria-label={`Progress for ${goal.title}`}
                className="w-28"
                type="number"
                min={0}
                value={value}
                onChange={(e) => setValue(e.target.value)}
            />
            <Button size="sm" variant="outline" type="submit">
                Update
            </Button>
        </form>
    );
}

/** Simple team goals. Cohort goals roll up from these by metric. */
export function TeamGoals({
    teamSlug,
    goals,
    metrics,
    canEdit,
    templates = [],
    maxGoals = 3,
}: {
    teamSlug: string;
    goals: TeamGoal[];
    metrics: string[];
    canEdit: boolean;
    templates?: [string, string, number][];
    maxGoals?: number;
}) {
    const form = useForm<GoalForm>({ title: '', metric: metrics[0] ?? 'customers', target: '', due_on: '' });
    const open = goals.filter((g) => g.progress < 100).length;

    return (
        <section className="space-y-3">
            <h2 className="font-semibold">Goals</h2>
            {goals.length === 0 && (
                <p className="text-muted-foreground text-sm">No goals yet. Set one or two targets you can measure, such as 10 paying customers.</p>
            )}
            <ul className="space-y-3">
                {goals.map((g) => {
                    const [variant, label] = STATUS[g.status];
                    return (
                        <li key={g.id} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="flex-1 font-medium">{g.title}</span>
                                <Badge variant={variant}>{label}</Badge>
                            </div>
                            <ProgressBar
                                value={g.progress}
                                label={g.title}
                                tone={g.status === 'done' ? 'success' : g.status === 'on_track' ? 'brand' : 'warning'}
                            />
                            <p className="text-muted-foreground text-xs">
                                {pretty(g.metric)}: {num(g.current)} of {num(g.target)}
                                {g.dueOn && ` · due ${g.dueOn}`}
                            </p>
                            {g.projection && !g.projection.willMeet && (
                                <p className="text-xs font-medium text-amber-800 dark:text-amber-300">
                                    Early warning: at this pace you will reach about {num(g.projection.projected)} by the due date.
                                </p>
                            )}
                            {canEdit && (
                                <div className="flex flex-wrap items-center gap-2">
                                    <Progress teamSlug={teamSlug} goal={g} />
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        aria-label={`Delete ${g.title}`}
                                        onClick={() =>
                                            router.delete(route('mentorship.teams.goals.destroy', [teamSlug, g.id]), { preserveScroll: true })
                                        }
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </div>
                            )}
                        </li>
                    );
                })}
            </ul>
            {canEdit && open < maxGoals && templates.length > 0 && (
                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <span className="text-muted-foreground">Ideas for your stage:</span>
                    {templates.map(([title, metric, target]) => (
                        <Button
                            key={title}
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => form.setData({ ...form.data, title, metric, target: String(target) })}
                        >
                            {title}
                        </Button>
                    ))}
                </div>
            )}
            {canEdit && open >= maxGoals && (
                <p className="text-muted-foreground text-sm">
                    You have {maxGoals} open goals. Finish or remove one before adding another, so the team stays focused.
                </p>
            )}
            {canEdit && open < maxGoals && (
                <form
                    className="bg-surface grid gap-2 rounded-xl border p-4 sm:grid-cols-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('mentorship.teams.goals.store', teamSlug), { preserveScroll: true, onSuccess: () => form.reset() });
                    }}
                >
                    <div className="sm:col-span-2">
                        <Input
                            aria-label="Goal"
                            placeholder="Goal, e.g. 10 paying customers"
                            value={form.data.title}
                            onChange={(e) => form.setData('title', e.target.value)}
                        />
                        <InputError message={form.errors.title} />
                    </div>
                    <select
                        aria-label="Measure"
                        className={selectClass}
                        value={form.data.metric}
                        onChange={(e) => form.setData('metric', e.target.value)}
                    >
                        {metrics.map((m) => (
                            <option key={m} value={m}>
                                {pretty(m)}
                            </option>
                        ))}
                    </select>
                    <div>
                        <Input
                            aria-label="Target"
                            type="number"
                            min={1}
                            placeholder="Target"
                            value={form.data.target}
                            onChange={(e) => form.setData('target', e.target.value)}
                        />
                        <InputError message={form.errors.target} />
                    </div>
                    <DateInput aria-label="Due date" value={form.data.due_on} onValue={(v) => form.setData('due_on', v)} showHint={false} />
                    <Button type="submit" disabled={form.processing}>
                        Add goal
                    </Button>
                </form>
            )}
        </section>
    );
}
