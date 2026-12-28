import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Trash2 } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

import { askConfirm } from '@/components/app-feedback';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Ring } from '@/components/ux/charts';
import { Discussion, type DiscussionComment } from '@/components/workspace/discussion';
import { Avatar, type MilestoneCard, type Person, STATUS_TONE } from '@/components/workspace/plan-bits';
import { type WorkspaceFrame, WorkspaceShell } from '@/components/workspace/workspace-shell';
import { cn } from '@/lib/utils';

interface Task {
    id: number;
    title: string;
    done: boolean;
    owner: string | null;
    ownerId: number | null;
    due: string | null;
    late: boolean;
}
interface Props extends WorkspaceFrame {
    milestone: MilestoneCard & {
        doneWhen: string | null;
        startsOn: string | null;
        reviewNote: string | null;
        tasks: Task[];
        thread: DiscussionComment[];
        teamSignedBy: string | null;
    };
    side: 'team' | 'mentor' | 'staff';
    people: Person[];
    statuses: Record<MilestoneCard['status'], string>;
    maxKilobytes: number;
}

/** S41b One milestone: its tasks, the conversation about it, and the sign-off by both sides. */
export default function Milestone({ milestone: m, side, people, statuses, maxKilobytes, ...frame }: Props) {
    const slug = frame.team.slug;
    const canEdit = side !== 'staff' && m.status !== 'done';
    const opts = { preserveScroll: true };

    return (
        <WorkspaceShell frame={frame} title={m.title}>
            <Link
                href={`/teams/${slug}/workspace/plan`}
                className="text-muted-foreground inline-flex min-h-10 items-center gap-1 text-sm hover:underline"
            >
                <ArrowLeft aria-hidden="true" className="size-4" /> Plan
            </Link>

            <section className="bg-card space-y-3 rounded-2xl border p-4 md:p-5">
                <div className="flex items-start gap-4">
                    <Ring percent={m.progress} size={64} label="Tasks done" />
                    <div className="min-w-0 flex-1">
                        <span className={cn('rounded-full px-2 py-0.5 text-xs font-medium', STATUS_TONE[m.status])}>{statuses[m.status]}</span>
                        <h1 className="mt-1 text-lg leading-snug font-semibold md:text-xl">{m.title}</h1>
                        {m.doneWhen && <p className="text-muted-foreground text-sm">Done when: {m.doneWhen}</p>}
                        <p className="text-muted-foreground mt-1 text-xs">
                            {m.owner ? `Owner ${m.owner}` : 'No owner'}
                            {m.dueLabel && ` · ${m.late ? 'late, was due' : 'due'} ${m.dueLabel}`}
                        </p>
                    </div>
                </div>
                <SignOff m={m} side={side} slug={slug} />
            </section>

            <section className="space-y-2" aria-labelledby="tasks">
                <h2 id="tasks" className="font-semibold">
                    Tasks · {m.tasksDone}/{m.tasksTotal}
                </h2>
                <ul className="bg-card divide-y rounded-2xl border">
                    {m.tasks.length === 0 && (
                        <li className="text-muted-foreground p-4 text-sm">Break the milestone into small steps anyone can tick.</li>
                    )}
                    {m.tasks.map((t) => (
                        <li key={t.id} className="flex min-h-12 items-center gap-3 px-3 py-2 text-sm">
                            <button
                                type="button"
                                disabled={!canEdit}
                                onClick={() => router.patch(route('mentorship.workspace.plan.tasks.update', [slug, t.id]), { toggle: true }, opts)}
                                aria-pressed={t.done}
                                aria-label={t.done ? `Untick ${t.title}` : `Tick ${t.title}`}
                                className={cn(
                                    'flex size-7 shrink-0 items-center justify-center rounded-md border-2',
                                    t.done ? 'border-[#0b7f67] bg-[#0b7f67] text-white' : 'border-muted-foreground/50',
                                )}
                            >
                                {t.done && <Check className="size-4" aria-hidden="true" />}
                            </button>
                            <span className={cn('min-w-0 flex-1', t.done && 'text-muted-foreground line-through')}>{t.title}</span>
                            {t.due && (
                                <span className={cn('text-xs', t.late ? 'font-semibold text-red-700 dark:text-red-300' : 'text-muted-foreground')}>
                                    {t.due.slice(5).split('-').reverse().join('/')}
                                </span>
                            )}
                            {t.owner && <Avatar name={t.owner} mentor={people.find((p) => p.id === t.ownerId)?.mentor} />}
                            {canEdit && (
                                <button
                                    type="button"
                                    className="text-muted-foreground hover:text-foreground flex size-9 items-center justify-center"
                                    aria-label={`Remove ${t.title}`}
                                    onClick={() => router.delete(route('mentorship.workspace.plan.tasks.destroy', [slug, t.id]), opts)}
                                >
                                    <Trash2 className="size-4" aria-hidden="true" />
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
                {canEdit && <AddTask slug={slug} id={m.id} people={people} />}
            </section>

            <section className="space-y-2" aria-labelledby="talk">
                <h2 id="talk" className="font-semibold">
                    Discussion and files
                </h2>
                <Discussion
                    thread={m.thread}
                    people={people}
                    maxKilobytes={maxKilobytes}
                    canPost={side !== 'staff'}
                    postUrl={route('mentorship.workspace.plan.comment', [slug, m.id])}
                    empty="Ask a question, share a photo of progress or a voice note."
                />
            </section>

            {canEdit && m.status !== 'review' && (
                <Button
                    variant="ghost"
                    className="text-red-700 dark:text-red-300"
                    onClick={async () =>
                        (await askConfirm('Remove this milestone and its tasks?', { destructive: true })) &&
                        router.delete(route('mentorship.workspace.plan.destroy', [slug, m.id]))
                    }
                >
                    Remove milestone
                </Button>
            )}
        </WorkspaceShell>
    );
}

function SignOff({ m, side, slug }: { m: Props['milestone']; side: Props['side']; slug: string }) {
    const [changes, setChanges] = useState(false);
    const form = useForm({ decision: 'changes', note: '' });
    const opts = { preserveScroll: true };

    if (m.status === 'done') {
        return (
            <p className="rounded-xl bg-emerald-50 px-3 py-2 text-sm text-[#0b5f46] dark:bg-emerald-950/40 dark:text-emerald-200">
                Done. Signed by {m.teamSignedBy ?? 'the team'} on {m.teamSigned} and the mentor on {m.mentorSigned}.
            </p>
        );
    }

    return (
        <div className="space-y-2">
            {m.reviewNote && (
                <p className="rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-950 dark:bg-amber-950/40 dark:text-amber-100">
                    <span className="font-semibold">Changes asked:</span> {m.reviewNote}
                </p>
            )}
            <ol className="text-muted-foreground flex flex-wrap gap-x-4 gap-y-1 text-xs">
                <li className={cn(m.teamSigned && 'text-[#0b5f46] dark:text-emerald-200')}>
                    {m.teamSigned ? `✓ Team signed ${m.teamSigned}` : '1. Team signs it as done'}
                </li>
                <li className={cn(m.mentorSigned && 'text-[#0b5f46] dark:text-emerald-200')}>
                    {m.mentorSigned ? `✓ Mentor approved ${m.mentorSigned}` : '2. Mentor approves and signs'}
                </li>
            </ol>
            {side === 'team' && !m.teamSigned && (
                <Button onClick={() => router.post(route('mentorship.workspace.plan.milestone.sign', [slug, m.id]), {}, opts)}>Sign as done</Button>
            )}
            {side === 'mentor' && (m.status === 'review' || m.status === 'doing') && !changes && (
                <div className="flex flex-wrap gap-2">
                    <Button onClick={() => router.post(route('mentorship.workspace.plan.review', [slug, m.id]), { decision: 'approve' }, opts)}>
                        Approve and sign
                    </Button>
                    <Button variant="outline" onClick={() => setChanges(true)}>
                        Needs changes
                    </Button>
                </div>
            )}
            {changes && (
                <form
                    className="space-y-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('mentorship.workspace.plan.review', [slug, m.id]), { ...opts, onSuccess: () => setChanges(false) });
                    }}
                >
                    <Textarea
                        rows={3}
                        aria-label="What needs to change"
                        value={form.data.note}
                        onChange={(e) => form.setData('note', e.target.value)}
                    />
                    <InputError message={form.errors.note} />
                    <div className="flex gap-2">
                        <Button type="submit">Send back</Button>
                        <Button type="button" variant="ghost" onClick={() => setChanges(false)}>
                            Cancel
                        </Button>
                    </div>
                </form>
            )}
        </div>
    );
}

function AddTask({ slug, id, people }: { slug: string; id: number; people: Person[] }) {
    const form = useForm({ title: '', owner_id: '' as number | '', due_on: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, owner_id: d.owner_id || null, due_on: d.due_on || null }));
        form.post(route('mentorship.workspace.plan.tasks.store', [slug, id]), { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <form onSubmit={submit} className="grid gap-2 sm:grid-cols-[1fr_auto_auto_auto]" aria-label="Add a task">
            <Input aria-label="New task" placeholder="Add a task" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
            <select
                aria-label="Owner"
                className="border-input bg-background h-11 rounded-md border px-2 text-sm"
                value={form.data.owner_id}
                onChange={(e) => form.setData('owner_id', e.target.value ? Number(e.target.value) : '')}
            >
                <option value="">Owner</option>
                {people.map((p) => (
                    <option key={p.id} value={p.id}>
                        {p.name}
                    </option>
                ))}
            </select>
            <DateInput aria-label="Due" value={form.data.due_on} onValue={(v) => form.setData('due_on', v)} showHint={false} className="sm:w-36" />
            <Button type="submit" disabled={!form.data.title || form.processing}>
                Add
            </Button>
            <InputError message={form.errors.title} />
        </form>
    );
}
