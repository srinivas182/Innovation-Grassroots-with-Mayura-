import { Link, router, useForm } from '@inertiajs/react';
import { CalendarDays, ClipboardList, Columns3, List, MessageSquare, Paperclip, PenLine, Plus } from 'lucide-react';
import { type DragEvent, type FormEventHandler, useMemo, useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Ring } from '@/components/ux/charts';
import { ActivityFeed, type ActivityRow, Avatar, type MilestoneCard, type Person, STATUS_TONE } from '@/components/workspace/plan-bits';
import { type WorkspaceFrame, WorkspaceShell } from '@/components/workspace/workspace-shell';
import { cn } from '@/lib/utils';

interface Props extends WorkspaceFrame {
    view: 'board' | 'timeline' | 'list';
    statuses: Record<MilestoneCard['status'], string>;
    plan: {
        agreed: boolean;
        version: number;
        teamSigned: string | null;
        mentorSigned: string | null;
        canSign: boolean;
        side: 'team' | 'mentor' | 'staff';
    };
    milestones: MilestoneCard[];
    activity: ActivityRow[];
    people: Person[];
}

const ORDER: MilestoneCard['status'][] = ['todo', 'doing', 'review', 'done'];
const BAR: Record<MilestoneCard['status'], string> = { todo: 'bg-slate-400', doing: 'bg-[#2f6bd6]', review: 'bg-[#E8A33D]', done: 'bg-[#0b7f67]' };
const VIEWS = [
    ['board', 'Board', Columns3],
    ['timeline', 'Timeline', CalendarDays],
    ['list', 'List', List],
] as const;

/** S41b The team plan: milestones that hold tasks, on a board, a timeline or a list. Both sides sign the plan to agree it. */
export default function Plan({ view, statuses, plan, milestones, activity, people, ...frame }: Props) {
    const base = `/teams/${frame.team.slug}/workspace`;
    const canEdit = frame.role !== 'staff';
    const [adding, setAdding] = useState(milestones.length === 0 && canEdit);
    const [column, setColumn] = useState<MilestoneCard['status']>(() => (milestones.some((m) => m.status === 'doing') ? 'doing' : 'todo'));
    const byStatus = useMemo(() => Object.fromEntries(ORDER.map((s) => [s, milestones.filter((m) => m.status === s)])), [milestones]) as Record<
        MilestoneCard['status'],
        MilestoneCard[]
    >;
    const move = (id: number, status: MilestoneCard['status']) =>
        router.patch(route('mentorship.workspace.plan.update', [frame.team.slug, id]), { status }, { preserveScroll: true });

    return (
        <WorkspaceShell frame={frame} title="Plan" wide>
            <PlanBar plan={plan} slug={frame.team.slug} hasMilestones={milestones.length > 0} />

            <div className="flex flex-wrap items-center gap-2">
                <div className="bg-muted inline-flex rounded-xl p-1" role="group" aria-label="View">
                    {VIEWS.map(([key, label, Icon]) => (
                        <Link
                            key={key}
                            href={`${base}/plan?view=${key}`}
                            preserveScroll
                            aria-current={view === key ? 'page' : undefined}
                            className={cn(
                                'inline-flex min-h-10 items-center gap-1.5 rounded-lg px-3 text-sm',
                                view === key ? 'bg-background font-semibold shadow-sm' : 'text-muted-foreground',
                            )}
                        >
                            <Icon aria-hidden="true" className="size-4" />
                            {label}
                        </Link>
                    ))}
                </div>
                <div className="ml-auto flex gap-2">
                    <Button asChild variant="outline" size="sm">
                        <Link href={`${base}/updates`}>Weekly check-in</Link>
                    </Button>
                    {canEdit && !adding && (
                        <Button size="sm" onClick={() => setAdding(true)}>
                            <Plus className="size-4" /> Milestone
                        </Button>
                    )}
                </div>
            </div>

            {adding && <AddMilestone slug={frame.team.slug} people={people} onDone={() => setAdding(false)} first={milestones.length === 0} />}

            {milestones.length === 0 && !adding ? (
                <EmptyState
                    icon={ClipboardList}
                    title="No milestones yet"
                    description="A milestone is something you will reach by a date, like “10 paying customers by March”."
                />
            ) : milestones.length === 0 ? null : view === 'board' ? (
                <>
                    {/* Phones: one column at a time, picked with chips. */}
                    <div className="flex gap-2 overflow-x-auto md:hidden" role="tablist" aria-label="Column">
                        {ORDER.map((s) => (
                            <button
                                key={s}
                                type="button"
                                role="tab"
                                aria-selected={column === s}
                                onClick={() => setColumn(s)}
                                className={cn(
                                    'min-h-10 shrink-0 rounded-full border px-3 text-sm',
                                    column === s ? 'border-transparent bg-[#0b7f67] font-semibold text-white' : 'bg-card',
                                )}
                            >
                                {statuses[s]} · {byStatus[s].length}
                            </button>
                        ))}
                    </div>
                    <div className="space-y-3 md:hidden">
                        {byStatus[column].length === 0 && <p className="text-muted-foreground text-sm">Nothing in {statuses[column]}.</p>}
                        {byStatus[column].map((m) => (
                            <Card key={m.id} m={m} base={base} statuses={statuses} canMove={canEdit} onMove={move} />
                        ))}
                    </div>
                    <Board byStatus={byStatus} statuses={statuses} base={base} canMove={canEdit} onMove={move} />
                </>
            ) : view === 'timeline' ? (
                <Timeline milestones={milestones} base={base} />
            ) : (
                <ListView milestones={milestones} base={base} statuses={statuses} />
            )}

            <section className="space-y-2" aria-labelledby="activity">
                <h2 id="activity" className="font-semibold">
                    Activity
                </h2>
                <ActivityFeed rows={activity} empty="Every change to the plan shows here, so nobody has to ask." />
            </section>
        </WorkspaceShell>
    );
}

function PlanBar({ plan, slug, hasMilestones }: { plan: Props['plan']; slug: string; hasMilestones: boolean }) {
    if (!hasMilestones) return null;
    if (plan.agreed) {
        return (
            <p className="rounded-2xl bg-emerald-50 px-4 py-3 text-sm text-[#0b5f46] dark:bg-emerald-950/40 dark:text-emerald-200">
                Plan agreed: signed by the team on {plan.teamSigned} and the mentor on {plan.mentorSigned}. Changing a milestone asks for both
                signatures again.
            </p>
        );
    }
    const waitingFor = plan.teamSigned ? 'the mentor' : plan.mentorSigned ? 'the team' : 'both of you';

    return (
        <div className="flex flex-wrap items-center gap-3 rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:bg-amber-950/40 dark:text-amber-100">
            <PenLine aria-hidden="true" className="size-4 shrink-0" />
            <p className="min-w-0 flex-1">
                {plan.version > 1 ? 'The plan changed. ' : ''}Waiting for {waitingFor} to sign the plan.
            </p>
            {plan.canSign && (
                <Button size="sm" onClick={() => router.post(route('mentorship.workspace.plan.sign', slug), {}, { preserveScroll: true })}>
                    Sign the plan
                </Button>
            )}
        </div>
    );
}

function AddMilestone({ slug, people, onDone, first }: { slug: string; people: Person[]; onDone: () => void; first: boolean }) {
    const form = useForm({ title: '', done_when: '', starts_on: '', due_on: '', owner_id: '' as number | '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, owner_id: d.owner_id || null, starts_on: d.starts_on || null, due_on: d.due_on || null }));
        form.post(route('mentorship.workspace.plan.store', slug), { preserveScroll: true, onSuccess: () => (form.reset(), onDone()) });
    };

    return (
        <form onSubmit={submit} className="bg-card space-y-3 rounded-2xl border p-4" aria-label="New milestone">
            <h2 className="font-semibold">{first ? 'Add your first milestone' : 'New milestone'}</h2>
            <div className="grid gap-3 md:grid-cols-2">
                <div className="space-y-1 md:col-span-2">
                    <Label htmlFor="ms-title">What will you reach?</Label>
                    <Input
                        id="ms-title"
                        value={form.data.title}
                        onChange={(e) => form.setData('title', e.target.value)}
                        placeholder="First 10 paying customers"
                        required
                    />
                    <InputError message={form.errors.title} />
                </div>
                <div className="space-y-1 md:col-span-2">
                    <Label htmlFor="ms-done">How will you know it is done?</Label>
                    <Input
                        id="ms-done"
                        value={form.data.done_when}
                        onChange={(e) => form.setData('done_when', e.target.value)}
                        placeholder="10 invoices paid"
                    />
                    <InputError message={form.errors.done_when} />
                </div>
                <div className="space-y-1">
                    <Label htmlFor="ms-start">Start</Label>
                    <DateInput id="ms-start" value={form.data.starts_on} onValue={(v) => form.setData('starts_on', v)} />
                </div>
                <div className="space-y-1">
                    <Label htmlFor="ms-due">Due</Label>
                    <DateInput id="ms-due" value={form.data.due_on} onValue={(v) => form.setData('due_on', v)} />
                    <InputError message={form.errors.due_on} />
                </div>
                <div className="space-y-1 md:col-span-2">
                    <Label htmlFor="ms-owner">Owner</Label>
                    <select
                        id="ms-owner"
                        className="border-input bg-background h-11 w-full rounded-md border px-3 text-sm"
                        value={form.data.owner_id}
                        onChange={(e) => form.setData('owner_id', e.target.value ? Number(e.target.value) : '')}
                    >
                        <option value="">Nobody yet</option>
                        {people.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.name}
                                {p.mentor ? ' (mentor)' : ''}
                            </option>
                        ))}
                    </select>
                </div>
            </div>
            <div className="flex gap-2">
                <Button type="submit" disabled={form.processing}>
                    Add milestone
                </Button>
                <Button type="button" variant="ghost" onClick={onDone}>
                    Cancel
                </Button>
            </div>
        </form>
    );
}

function Card({
    m,
    base,
    statuses,
    canMove,
    onMove,
    draggable = false,
}: {
    m: MilestoneCard;
    base: string;
    statuses: Props['statuses'];
    canMove: boolean;
    onMove: (id: number, s: MilestoneCard['status']) => void;
    draggable?: boolean;
}) {
    const onDrag = (e: DragEvent) => e.dataTransfer.setData('text/milestone', String(m.id));

    return (
        <article
            draggable={draggable && canMove && m.status !== 'done'}
            onDragStart={onDrag}
            className={cn('bg-card rounded-xl border p-3 shadow-xs', m.changesAsked && 'border-amber-500')}
        >
            <Link href={`${base}/plan/${m.id}`} className="flex items-start gap-3">
                <Ring percent={m.progress} size={40} label={`${m.title} done`} />
                <div className="min-w-0 flex-1">
                    <h3 className="text-sm leading-snug font-semibold">{m.title}</h3>
                    <p className="text-muted-foreground mt-0.5 text-xs">
                        {m.tasksDone}/{m.tasksTotal} tasks
                        {m.dueLabel && (
                            <span className={cn(m.late && 'font-semibold text-red-700 dark:text-red-300')}>
                                {' '}
                                · {m.late ? 'late, ' : 'due '}
                                {m.dueLabel}
                            </span>
                        )}
                    </p>
                </div>
            </Link>
            <div className="mt-2 flex flex-wrap items-center gap-2 text-xs">
                {m.changesAsked && (
                    <span className="rounded-full bg-amber-100 px-2 py-0.5 font-medium text-amber-950 dark:bg-amber-900/60 dark:text-amber-50">
                        Changes asked
                    </span>
                )}
                {m.status === 'review' && (
                    <span className="text-muted-foreground">
                        {m.teamSigned ? 'Team signed' : 'Team to sign'} · {m.mentorSigned ? 'mentor signed' : 'mentor to sign'}
                    </span>
                )}
                {m.comments > 0 && (
                    <span className="text-muted-foreground inline-flex items-center gap-1">
                        <MessageSquare aria-hidden="true" className="size-3.5" />
                        {m.comments}
                    </span>
                )}
                {m.files > 0 && (
                    <span className="text-muted-foreground inline-flex items-center gap-1">
                        <Paperclip aria-hidden="true" className="size-3.5" />
                        {m.files}
                    </span>
                )}
                <span className="ml-auto">{m.owner && <Avatar name={m.owner} />}</span>
            </div>
            {canMove && m.status !== 'done' && (
                <label className="mt-2 flex items-center gap-2 text-xs md:hidden">
                    <span className="text-muted-foreground">Move to</span>
                    <select
                        className="border-input bg-background h-9 flex-1 rounded-md border px-2 text-sm"
                        value={m.status}
                        onChange={(e) => onMove(m.id, e.target.value as MilestoneCard['status'])}
                    >
                        {(['todo', 'doing', 'review'] as const).map((s) => (
                            <option key={s} value={s}>
                                {statuses[s]}
                            </option>
                        ))}
                    </select>
                </label>
            )}
        </article>
    );
}

function Board({
    byStatus,
    statuses,
    base,
    canMove,
    onMove,
}: {
    byStatus: Record<MilestoneCard['status'], MilestoneCard[]>;
    statuses: Props['statuses'];
    base: string;
    canMove: boolean;
    onMove: (id: number, s: MilestoneCard['status']) => void;
}) {
    const [over, setOver] = useState<string | null>(null);

    return (
        <div className="hidden gap-3 md:grid md:grid-cols-4">
            {ORDER.map((s) => (
                <section
                    key={s}
                    aria-label={statuses[s]}
                    onDragOver={(e) => {
                        if (canMove && s !== 'done') {
                            e.preventDefault();
                            setOver(s);
                        }
                    }}
                    onDragLeave={() => setOver(null)}
                    onDrop={(e) => {
                        setOver(null);
                        const id = Number(e.dataTransfer.getData('text/milestone'));
                        if (id && s !== 'done') onMove(id, s);
                    }}
                    className={cn('bg-muted/50 min-h-40 space-y-2 rounded-2xl p-2', over === s && 'ring-2 ring-[#0b7f67]')}
                >
                    <h2 className="flex items-center gap-2 px-1 pt-1 text-sm font-semibold">
                        <span className={cn('rounded-full px-2 py-0.5 text-xs', STATUS_TONE[s])}>{statuses[s]}</span>
                        <span className="text-muted-foreground">{byStatus[s].length}</span>
                    </h2>
                    {byStatus[s].map((m) => (
                        <Card key={m.id} m={m} base={base} statuses={statuses} canMove={canMove} onMove={onMove} draggable />
                    ))}
                    {s === 'done' && byStatus[s].length === 0 && <p className="text-muted-foreground px-1 text-xs">Done once both of you sign.</p>}
                </section>
            ))}
        </div>
    );
}

function Timeline({ milestones, base }: { milestones: MilestoneCard[]; base: string }) {
    const dated = milestones.map((m) => ({ ...m, s: new Date(m.starts), e: new Date(m.due ?? m.starts) }));
    const min = Math.min(...dated.map((d) => d.s.getTime()), Date.now());
    const max = Math.max(...dated.map((d) => d.e.getTime()), Date.now() + 864e5 * 14);
    const span = Math.max(1, max - min);
    const pct = (t: number) => ((t - min) / span) * 100;
    const today = pct(Date.now());
    const months: { label: string; left: number }[] = [];
    for (let d = new Date(new Date(min).getFullYear(), new Date(min).getMonth() + 1, 1); d.getTime() < max; d.setMonth(d.getMonth() + 1)) {
        months.push({ label: d.toLocaleString('en-ZA', { month: 'short' }), left: pct(d.getTime()) });
    }

    return (
        <section className="bg-card space-y-2 rounded-2xl border p-4" aria-label="Timeline">
            <div className="text-muted-foreground relative ml-[38%] h-5 text-xs md:ml-[28%]" aria-hidden="true">
                {months.map((m) => (
                    <span key={m.label + m.left} className="absolute" style={{ left: `${m.left}%` }}>
                        {m.label}
                    </span>
                ))}
            </div>
            <ul className="space-y-2">
                {dated.map((m) => (
                    <li key={m.id} className="grid grid-cols-[38%_1fr] items-center gap-2 md:grid-cols-[28%_1fr]">
                        <Link href={`${base}/plan/${m.id}`} className="truncate text-sm font-medium hover:underline">
                            {m.title}
                        </Link>
                        <div className="bg-muted/60 relative h-7 rounded-md">
                            <span className="absolute inset-y-0 w-px bg-red-600" style={{ left: `${today}%` }} aria-hidden="true" />
                            <span
                                className={cn('absolute inset-y-1 rounded', BAR[m.status], m.late && 'ring-2 ring-red-600 ring-offset-1')}
                                style={{ left: `${pct(m.s.getTime())}%`, width: `${Math.max(3, pct(m.e.getTime()) - pct(m.s.getTime()))}%` }}
                                title={`${m.progress}% · ${m.dueLabel ?? 'no due date'}`}
                            >
                                <span className="sr-only">
                                    {m.progress}% done{m.dueLabel ? `, due ${m.dueLabel}` : ''}
                                </span>
                            </span>
                        </div>
                    </li>
                ))}
            </ul>
            <p className="text-muted-foreground flex flex-wrap gap-x-3 gap-y-1 text-xs">
                <span>The red line is today.</span>
                {ORDER.map((s) => (
                    <span key={s} className="inline-flex items-center gap-1">
                        <span className={cn('inline-block size-2.5 rounded-sm', BAR[s])} aria-hidden="true" />
                        {s === 'todo' ? 'To do' : s === 'doing' ? 'Doing' : s === 'review' ? 'Needs review' : 'Done'}
                    </span>
                ))}
            </p>
        </section>
    );
}

function ListView({ milestones, base, statuses }: { milestones: MilestoneCard[]; base: string; statuses: Props['statuses'] }) {
    return (
        <ul className="bg-card divide-y rounded-2xl border">
            {milestones.map((m) => (
                <li key={m.id}>
                    <Link
                        href={`${base}/plan/${m.id}`}
                        className="hover:bg-muted/50 flex min-h-14 flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5 text-sm"
                    >
                        <span className={cn('rounded-full px-2 py-0.5 text-xs font-medium', STATUS_TONE[m.status])}>{statuses[m.status]}</span>
                        <span className="min-w-0 flex-1 font-medium">{m.title}</span>
                        <span className="text-muted-foreground text-xs">
                            {m.tasksDone}/{m.tasksTotal} tasks
                        </span>
                        <span className={cn('text-xs', m.late ? 'font-semibold text-red-700 dark:text-red-300' : 'text-muted-foreground')}>
                            {m.dueLabel ? (m.late ? `Late, ${m.dueLabel}` : `Due ${m.dueLabel}`) : 'No date'}
                        </span>
                        {m.owner && <Avatar name={m.owner} />}
                    </Link>
                </li>
            ))}
        </ul>
    );
}
