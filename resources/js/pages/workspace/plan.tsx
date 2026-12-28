import { Link, router, useForm } from '@inertiajs/react';
import { CalendarDays, ClipboardList, Columns3, List, MessageSquare, Paperclip, PenLine, Plus, Sparkles } from 'lucide-react';
import { type DragEvent, type FormEventHandler, useMemo, useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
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
    templates: { key: string; label: string; description: string; milestones: string[] }[];
    suggestedTemplate: string;
    draft: { id: number; milestones: DraftMilestone[] } | null;
    checkIn: { ask: true; last: string | null } | { ask: false; wins: string; week: string } | null;
}
interface DraftMilestone {
    title: string;
    doneWhen: string | null;
    weeks: number;
    tasks: string[];
}

const ORDER: MilestoneCard['status'][] = ['todo', 'doing', 'review', 'done'];
const BAR: Record<MilestoneCard['status'], string> = { todo: 'bg-slate-400', doing: 'bg-[#2f6bd6]', review: 'bg-[#E8A33D]', done: 'bg-[#0b7f67]' };
const VIEWS = [
    ['board', 'Board', Columns3],
    ['timeline', 'Timeline', CalendarDays],
    ['list', 'List', List],
] as const;

/** S41b The team plan: milestones that hold tasks, on a board, a timeline or a list. Both sides sign the plan to agree it. */
export default function Plan({ view, statuses, plan, milestones, activity, people, templates, suggestedTemplate, draft, checkIn, ...frame }: Props) {
    const base = `/teams/${frame.team.slug}/workspace`;
    const canEdit = frame.role !== 'staff';
    const [adding, setAdding] = useState(false);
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
            {checkIn && <CheckIn slug={frame.team.slug} checkIn={checkIn} />}
            {draft && canEdit && <DraftReview slug={frame.team.slug} draft={draft} />}
            {milestones.length === 0 && canEdit && !draft && !adding && (
                <StartPlan slug={frame.team.slug} templates={templates} suggested={suggestedTemplate} onHand={() => setAdding(true)} />
            )}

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
                <span
                    className={cn(
                        'inline-flex items-center gap-1',
                        m.comments > 0 ? 'font-medium text-[#0b5f46] dark:text-emerald-200' : 'text-muted-foreground',
                    )}
                >
                    <MessageSquare aria-hidden="true" className="size-3.5" />
                    Discussion ({m.comments})
                </span>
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

function StartPlan({ slug, templates, suggested, onHand }: { slug: string; templates: Props['templates']; suggested: string; onHand: () => void }) {
    const ai = useForm({ notes: '' });
    const [picked, setPicked] = useState(suggested);
    const ordered = [...templates].sort((a, b) => (a.key === suggested ? -1 : b.key === suggested ? 1 : 0));
    const chosen = templates.find((t) => t.key === picked);

    return (
        <section className="bg-card space-y-4 rounded-2xl border p-4 md:p-5" aria-labelledby="start">
            <div>
                <h2 id="start" className="text-lg font-semibold">
                    Start your plan
                </h2>
                <p className="text-muted-foreground text-sm">
                    Pick a ready-made plan, let AI draft one from your notes, or add milestones yourself. You can change everything after.
                </p>
            </div>
            <div className="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="Ready-made plans">
                {ordered.map((t) => (
                    <button
                        key={t.key}
                        type="button"
                        role="radio"
                        aria-checked={picked === t.key}
                        onClick={() => setPicked(t.key)}
                        className={cn(
                            'rounded-xl border p-3 text-left text-sm',
                            picked === t.key ? 'border-[#0b7f67] ring-2 ring-[#0b7f67]' : 'hover:bg-muted/50',
                        )}
                    >
                        <span className="font-semibold">{t.label}</span>
                        {t.key === suggested && <span className="ml-2 text-xs font-medium text-[#0b5f46] dark:text-emerald-200">For your stage</span>}
                        <span className="text-muted-foreground block">{t.description}</span>
                    </button>
                ))}
            </div>
            {chosen && (
                <div className="bg-muted/50 rounded-xl p-3 text-sm">
                    <p className="font-medium">{chosen.label}: what you get</p>
                    <ol className="text-muted-foreground mt-1 list-decimal space-y-0.5 pl-5">
                        {chosen.milestones.map((m) => (
                            <li key={m}>{m}</li>
                        ))}
                    </ol>
                    <Button
                        className="mt-3"
                        onClick={() =>
                            router.post(route('mentorship.workspace.plan.template', slug), { template: chosen.key }, { preserveScroll: true })
                        }
                    >
                        Use this plan
                    </Button>
                </div>
            )}
            <form
                className="space-y-2 border-t pt-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    ai.post(route('mentorship.workspace.plan.draft', slug), { preserveScroll: true });
                }}
            >
                <Label htmlFor="ai-notes" className="flex items-center gap-1.5">
                    <Sparkles aria-hidden="true" className="size-4" /> Or draft my plan with AI
                </Label>
                <Textarea
                    id="ai-notes"
                    rows={2}
                    placeholder="What do you want to achieve in the next 3 months?"
                    value={ai.data.notes}
                    onChange={(e) => ai.setData('notes', e.target.value)}
                />
                <InputError message={(ai.errors as Record<string, string>).draft} />
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" variant="outline" disabled={ai.processing}>
                        {ai.processing ? 'Drafting…' : 'Draft with AI'}
                    </Button>
                    <Button type="button" variant="ghost" onClick={onHand}>
                        Add milestones myself
                    </Button>
                </div>
            </form>
        </section>
    );
}

function DraftReview({ slug, draft }: { slug: string; draft: NonNullable<Props['draft']> }) {
    const [keep, setKeep] = useState<number[]>(draft.milestones.map((_, i) => i));
    const decide = (decision: 'use' | 'discard') =>
        router.post(route('mentorship.workspace.plan.draft.decide', [slug, draft.id]), { decision, keep }, { preserveScroll: true });

    return (
        <section
            className="space-y-3 rounded-2xl border border-violet-300 bg-violet-50 p-4 text-violet-950 dark:bg-violet-950/40 dark:text-violet-100"
            aria-labelledby="draft"
        >
            <h2 id="draft" className="flex items-center gap-1.5 font-semibold">
                <Sparkles aria-hidden="true" className="size-4" /> AI draft: check it before it goes on the plan
            </h2>
            <ul className="space-y-2">
                {draft.milestones.map((m, i) => (
                    <li key={i} className="bg-background/70 text-foreground rounded-xl p-3 text-sm">
                        <label className="flex items-start gap-2">
                            <input
                                type="checkbox"
                                className="mt-1 size-4"
                                checked={keep.includes(i)}
                                onChange={(e) => setKeep(e.target.checked ? [...keep, i] : keep.filter((k) => k !== i))}
                            />
                            <span>
                                <span className="font-semibold">{m.title}</span>
                                <span className="text-muted-foreground"> · {m.weeks} weeks</span>
                                {m.doneWhen && <span className="text-muted-foreground block">Done when: {m.doneWhen}</span>}
                                <span className="text-muted-foreground block">{m.tasks.join(' · ')}</span>
                            </span>
                        </label>
                    </li>
                ))}
            </ul>
            <div className="flex flex-wrap gap-2">
                <Button onClick={() => decide('use')} disabled={keep.length === 0}>
                    Add {keep.length} to the plan
                </Button>
                <Button variant="outline" onClick={() => decide('discard')}>
                    Discard
                </Button>
            </div>
        </section>
    );
}

function CheckIn({ slug, checkIn }: { slug: string; checkIn: NonNullable<Props['checkIn']> }) {
    const form = useForm({ wins: '', blockers: '', asks: '' });
    if (!checkIn.ask) {
        return (
            <div className="bg-card flex flex-wrap items-center gap-3 rounded-2xl border p-4 text-sm">
                <p className="min-w-0 flex-1">
                    <span className="font-semibold">Weekly check-in, {checkIn.week}:</span> {checkIn.wins}
                </p>
                <Button asChild size="sm">
                    <Link href={`/teams/${slug}/workspace/updates`}>Read and confirm</Link>
                </Button>
            </div>
        );
    }

    return (
        <form
            className="bg-card space-y-2 rounded-2xl border p-4"
            aria-labelledby="checkin"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('mentorship.workspace.updates.store', slug), { preserveScroll: true });
            }}
        >
            <h2 id="checkin" className="font-semibold">
                This week’s check-in
            </h2>
            <p className="text-muted-foreground text-xs">
                Two minutes. Your mentor reads it before your next session.{checkIn.last && ` Last one: ${checkIn.last}.`}
            </p>
            <Textarea
                rows={2}
                aria-label="What went well this week"
                placeholder="What went well this week?"
                value={form.data.wins}
                onChange={(e) => form.setData('wins', e.target.value)}
            />
            <InputError message={form.errors.wins} />
            <div className="grid gap-2 sm:grid-cols-2">
                <Textarea
                    rows={2}
                    aria-label="What is in the way"
                    placeholder="What is in the way? (optional)"
                    value={form.data.blockers}
                    onChange={(e) => form.setData('blockers', e.target.value)}
                />
                <Textarea
                    rows={2}
                    aria-label="What you need from your mentor"
                    placeholder="What do you need from your mentor? (optional)"
                    value={form.data.asks}
                    onChange={(e) => form.setData('asks', e.target.value)}
                />
            </div>
            <Button type="submit" size="sm" disabled={!form.data.wins || form.processing}>
                Send check-in
            </Button>
        </form>
    );
}
