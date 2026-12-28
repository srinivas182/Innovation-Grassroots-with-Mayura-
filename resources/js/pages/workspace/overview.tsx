import { Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, CalendarClock, CircleCheck, ClipboardList, MessageSquare, Sparkles, Video } from 'lucide-react';
import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { ProgressBar } from '@/components/ui/progress-bar';
import { Textarea } from '@/components/ui/textarea';
import { BarList, Ring, StatTiles } from '@/components/ux/charts';
import { ActionList } from '@/components/workspace/action-list';
import { AddToCalendar, type CalendarLinksData } from '@/components/workspace/add-to-calendar';
import { Discussion, type DiscussionComment } from '@/components/workspace/discussion';
import { ActivityFeed, type ActivityRow } from '@/components/workspace/plan-bits';
import { type ActionItem, type WorkspaceFrame, WorkspaceShell } from '@/components/workspace/workspace-shell';
import { useMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

export interface MeetingRow {
    id: number;
    startsAt: string;
    label: string;
    minutes: number;
    joinUrl: string;
    provider: string;
    agenda: string | null;
    status: string;
    hasLog: boolean | null;
    calendar?: CalendarLinksData | null;
    outcome: string;
    cancelledBy: string | null;
    cancelledAt: string | null;
    cancelReason: string | null;
}

interface Props extends WorkspaceFrame {
    health: 'on_track' | 'watch' | 'behind';
    plan: { progress: number; agreed: boolean; goal: string | null };
    milestones: { done: number; total: number; review: number; rows: { title: string; progress: number; status: string }[] };
    sessions: { count: number; hours: number; next: string | null; months: { label: string; hours: number }[] };
    tasks: { done: number; total: number; late: number };
    questions: { answered: number; waiting: number };
    money: { requested: number; approved: number; received: number };
    attention: { tone: 'red' | 'amber'; text: string; who: string | null; href: string }[];
    activity: ActivityRow[];
    readiness: { venture: string; slug: string; score: number } | null;
    nextMeeting: MeetingRow | null;
    latestSummary: { text: string; date: string | null } | null;
    goals: {
        id: number;
        title: string;
        progress: number;
        status: string;
        light: string;
        due: string | null;
        projection: { projected: number; willMeet: boolean } | null;
        suggestion: { id: number; output: string } | null;
        discussion: DiscussionComment[];
    }[];
    actions: ActionItem[];
}

const HEALTH = {
    on_track: ['On track', 'bg-emerald-50 text-[#0b5f46] dark:bg-emerald-950/40 dark:text-emerald-200'],
    watch: ['Needs a look', 'bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200'],
    behind: ['Behind', 'bg-red-50 text-red-800 dark:bg-red-950/40 dark:text-red-200'],
} as const;

/** S41b The workspace at a glance: one screen both the team and the mentor read to know where things stand. */
export default function WorkspaceOverview({
    health,
    plan,
    milestones,
    sessions,
    tasks,
    questions,
    money,
    attention,
    activity,
    readiness,
    nextMeeting,
    latestSummary,
    goals,
    actions,
    ...frame
}: Props) {
    const zar = useMoney();
    const base = `/teams/${frame.team.slug}/workspace`;
    const [healthLabel, healthClass] = HEALTH[health];

    return (
        <WorkspaceShell frame={frame} title="Overview">
            {frame.role === 'member' && <RateMentoring slug={frame.team.slug} mentor={frame.mentor.name} />}
            <section className="bg-card flex flex-wrap items-center gap-3 rounded-2xl border p-4">
                <CalendarClock aria-hidden="true" className="size-6 text-[#0b7f67]" />
                {/* Retest 27 Dec: on phones the date takes the row and the buttons go below it. */}
                <div className="min-w-0 flex-1 basis-[calc(100%-3rem)] sm:basis-auto">
                    <p className="text-muted-foreground text-xs">Next session</p>
                    <p className="font-semibold">{nextMeeting ? `${nextMeeting.label} SAST · ${nextMeeting.minutes} min` : 'Nothing booked yet'}</p>
                </div>
                {nextMeeting ? (
                    <Button asChild>
                        <a href={nextMeeting.joinUrl} target="_blank" rel="noopener noreferrer">
                            <Video className="size-4" /> Join
                        </a>
                    </Button>
                ) : null}
                {nextMeeting?.calendar && <AddToCalendar links={nextMeeting.calendar} />}
                {nextMeeting
                    ? null
                    : frame.role !== 'staff' && (
                          <Button asChild variant="outline">
                              <Link href={`${base}/meetings`}>Book a session</Link>
                          </Button>
                      )}
            </section>
            {milestones.total === 0 ? (
                <EmptyState
                    icon={ClipboardList}
                    title="Start your plan"
                    description={
                        frame.role === 'mentor'
                            ? 'Add the first milestones with your team. Each one holds the tasks that get it done.'
                            : 'Agree with your mentor what you will reach, and by when. Each milestone holds the tasks that get it done.'
                    }
                    action={
                        frame.role !== 'staff' && (
                            <Button asChild>
                                <Link href={`${base}/plan`}>Add the first milestone</Link>
                            </Button>
                        )
                    }
                />
            ) : (
                <section className="bg-card rounded-2xl border p-4 md:p-5" aria-label="Plan progress">
                    <div className="flex items-center gap-4">
                        <Ring percent={plan.progress} label="Plan done" size={72} />
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className={cn('rounded-full px-2.5 py-0.5 text-xs font-semibold', healthClass)}>{healthLabel}</span>
                                {!plan.agreed && <span className="text-muted-foreground text-xs">Plan not signed by both yet</span>}
                            </div>
                            <p className="mt-1 text-sm font-medium">{plan.progress}% of the plan’s tasks done</p>
                            {plan.goal && <p className="text-muted-foreground line-clamp-2 text-sm">Next: {plan.goal}</p>}
                        </div>
                        <Button asChild size="sm" variant="outline" className="hidden sm:inline-flex">
                            <Link href={`${base}/plan`}>Open plan</Link>
                        </Button>
                    </div>
                </section>
            )}

            <StatTiles
                items={[
                    { label: 'Milestones done', value: `${milestones.done}/${milestones.total}` },
                    { label: `Sessions · ${sessions.hours} h`, value: String(sessions.count) },
                    { label: tasks.late > 0 ? `Tasks · ${tasks.late} late` : 'Tasks done', value: `${tasks.done}/${tasks.total}` },
                    {
                        label: questions.waiting > 0 ? `Answered · ${questions.waiting} waiting` : 'Questions answered',
                        value: String(questions.answered),
                    },
                ]}
            />

            {attention.length > 0 && (
                <section className="space-y-2" aria-labelledby="attention">
                    <h2 id="attention" className="font-semibold">
                        Needs attention
                    </h2>
                    <ul className="bg-card divide-y rounded-2xl border">
                        {attention.map((a) => (
                            <li key={a.text}>
                                <Link href={a.href} className="hover:bg-muted/50 flex min-h-12 items-center gap-3 px-4 py-2.5 text-sm">
                                    <AlertTriangle
                                        aria-hidden="true"
                                        className={cn(
                                            'size-4 shrink-0',
                                            a.tone === 'red' ? 'text-red-700 dark:text-red-300' : 'text-amber-700 dark:text-amber-300',
                                        )}
                                    />
                                    <span className="min-w-0 flex-1">{a.text}</span>
                                    {a.who && <span className="text-muted-foreground shrink-0 text-xs">{a.who}</span>}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <div className="grid gap-4 md:grid-cols-2">
                <section className="bg-card space-y-3 rounded-2xl border p-4" aria-labelledby="ms">
                    <h2 id="ms" className="font-semibold">
                        Milestones
                    </h2>
                    {milestones.rows.length === 0 ? (
                        <p className="text-muted-foreground text-sm">None yet.</p>
                    ) : (
                        <BarList
                            max={100}
                            rows={milestones.rows.map((m) => ({
                                label: m.title,
                                value: m.progress,
                                shown: m.status === 'done' ? 'Done' : `${m.progress}%`,
                                tone: m.status === 'done' ? 'green' : m.status === 'review' ? 'amber' : 'blue',
                            }))}
                        />
                    )}
                </section>
                <section className="bg-card space-y-3 rounded-2xl border p-4" aria-labelledby="hrs">
                    <div className="flex items-center justify-between gap-2">
                        <h2 id="hrs" className="font-semibold">
                            Mentor time
                        </h2>
                        <Link
                            href={`${base}/meetings`}
                            className="text-sm font-medium text-[#0b5f46] underline-offset-4 hover:underline dark:text-emerald-200"
                        >
                            Sessions
                        </Link>
                    </div>
                    <BarList rows={sessions.months.map((m) => ({ label: m.label, value: m.hours, shown: `${m.hours} h`, tone: 'green' }))} />
                    <p className="text-muted-foreground text-sm">
                        {sessions.count} {sessions.count === 1 ? 'session' : 'sessions'}, {sessions.hours} h in all
                    </p>
                </section>
            </div>

            <section className="bg-card space-y-3 rounded-2xl border p-4" aria-labelledby="money">
                <div className="flex items-center justify-between gap-2">
                    <h2 id="money" className="font-semibold">
                        Money
                    </h2>
                    <Link
                        href={`${base}/money`}
                        className="text-sm font-medium text-[#0b5f46] underline-offset-4 hover:underline dark:text-emerald-200"
                    >
                        Open
                    </Link>
                </div>
                <StatTiles
                    items={[
                        { label: 'Asked for', value: zar(money.requested) },
                        { label: 'Approved', value: zar(money.approved) },
                        { label: 'Received', value: zar(money.received) },
                    ]}
                />
            </section>

            <section className="bg-card space-y-2 rounded-2xl border p-4" aria-labelledby="last">
                <h2 id="last" className="font-semibold">
                    Latest session
                </h2>
                {latestSummary ? (
                    <>
                        <p className="text-muted-foreground text-xs">{latestSummary.date}</p>
                        <p className="text-sm whitespace-pre-line">{latestSummary.text}</p>
                    </>
                ) : (
                    <p className="text-muted-foreground text-sm">The mentor's summary appears here after your first session.</p>
                )}
            </section>

            {goals.length > 0 && (
                <section className="space-y-2" aria-labelledby="goals">
                    <div className="flex items-center justify-between gap-2">
                        <h2 id="goals" className="font-semibold">
                            Results you report
                        </h2>
                        <Link
                            href={`${base}/team`}
                            className="text-sm font-medium text-[#0b5f46] underline-offset-4 hover:underline dark:text-emerald-200"
                        >
                            Update
                        </Link>
                    </div>
                    {goals.map((g) => (
                        <div key={g.id} className="bg-card space-y-1 rounded-2xl border p-3 text-sm">
                            <div className="flex items-center gap-2">
                                <span className="flex-1">{g.title}</span>
                                <Badge variant={GOAL[g.status] ?? 'info'}>{g.status.replace('_', ' ')}</Badge>
                            </div>
                            <ProgressBar
                                value={g.progress}
                                label={g.title}
                                tone={g.light === 'green' ? 'success' : g.light === 'amber' ? 'warning' : g.status === 'done' ? 'brand' : 'danger'}
                            />
                            <GoalTalk slug={frame.team.slug} goalId={g.id} thread={g.discussion} canPost={frame.role !== 'staff'} />
                            {g.projection && !g.projection.willMeet && (
                                <p className="text-xs font-medium text-amber-800 dark:text-amber-300">
                                    Early warning: at this pace about {g.projection.projected} by {g.due}.
                                </p>
                            )}
                            {frame.role === 'mentor' &&
                                g.status !== 'done' &&
                                (g.suggestion ? (
                                    <Suggestion slug={frame.team.slug} goalId={g.id} draft={g.suggestion} />
                                ) : (
                                    (g.status !== 'on_track' || g.projection?.willMeet === false) && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.post(
                                                    route('mentorship.workspace.goals.suggest', [frame.team.slug, g.id]),
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Sparkles className="size-4" /> Suggest next steps
                                        </Button>
                                    )
                                ))}
                        </div>
                    ))}
                </section>
            )}

            {actions.length > 0 && <ActionList frame={frame} actions={actions} />}

            {readiness && (
                <p className="text-muted-foreground text-sm">
                    Investor readiness of {readiness.venture}: {readiness.score}.{' '}
                    <Link className="font-medium text-[#0b5f46] underline dark:text-emerald-200" href={`/ventures/${readiness.slug}/advisor`}>
                        Set up an advisor agreement (optional)
                    </Link>
                </p>
            )}

            <section className="space-y-2" aria-labelledby="act">
                <h2 id="act" className="flex items-center gap-2 font-semibold">
                    <CircleCheck aria-hidden="true" className="size-4" /> What happened
                </h2>
                <ActivityFeed rows={activity} empty="Changes to the plan show here." />
            </section>
        </WorkspaceShell>
    );
}

const GOAL: Record<string, 'success' | 'info' | 'warning' | 'danger'> = { done: 'info', on_track: 'success', at_risk: 'warning', overdue: 'danger' };

function Suggestion({ slug, goalId, draft }: { slug: string; goalId: number; draft: { id: number; output: string } }) {
    const form = useForm({ decision: 'share', text: draft.output });
    const send = (decision: string) => {
        form.transform((d) => ({ ...d, decision }));
        form.post(route('mentorship.workspace.goals.share', [slug, goalId, draft.id]), { preserveScroll: true });
    };
    return (
        <div className="space-y-2 rounded-lg border border-violet-300 bg-violet-50 p-3 text-violet-950 dark:bg-violet-950/40 dark:text-violet-200">
            <p className="flex items-center gap-1 text-xs font-medium">
                <Sparkles className="size-3.5" /> AI suggestion: edit before sharing with the team
            </p>
            <Textarea aria-label="Suggested next steps" rows={5} value={form.data.text} onChange={(e) => form.setData('text', e.target.value)} />
            <div className="flex gap-2">
                <Button size="sm" onClick={() => send('share')}>
                    Share with the team
                </Button>
                <Button size="sm" variant="outline" onClick={() => send('discard')}>
                    Discard
                </Button>
            </div>
        </div>
    );
}

/** S19.3 Team members rate their mentoring once a month; mentors and their organisation see only the average. */
function RateMentoring({ slug, mentor }: { slug: string; mentor: string }) {
    const [score, setScore] = useState(0);
    const [sent, setSent] = useState(false);
    if (sent) {
        return <p className="text-muted-foreground text-sm">Thank you for rating your mentoring.</p>;
    }
    return (
        <section className="bg-card flex flex-wrap items-center gap-2 rounded-2xl border p-4 text-sm" aria-label="Rate your mentoring">
            <span>How is mentoring with {mentor} going?</span>
            {[1, 2, 3, 4, 5].map((n) => (
                <button
                    key={n}
                    type="button"
                    aria-label={`${n} out of 5`}
                    className={`size-10 rounded-full border ${n <= score ? 'bg-[#b45309] text-white' : ''}`}
                    onClick={() => setScore(n)}
                >
                    {n}
                </button>
            ))}
            <Button
                size="sm"
                disabled={score === 0}
                onClick={() => router.post(route('mentorship.rating', slug), { score }, { preserveScroll: true, onSuccess: () => setSent(true) })}
            >
                Send
            </Button>
        </section>
    );
}

/** S53 Discussion on a goal: closed until opened, with the count on the button so nobody misses a new comment. */
function GoalTalk({ slug, goalId, thread, canPost }: { slug: string; goalId: number; thread: DiscussionComment[]; canPost: boolean }) {
    const [open, setOpen] = useState(false);

    return (
        <div className="pt-1">
            <button
                type="button"
                className="inline-flex min-h-9 items-center gap-1 text-xs font-medium text-[#0b5f46] underline-offset-4 hover:underline dark:text-emerald-200"
                aria-expanded={open}
                onClick={() => setOpen(!open)}
            >
                <MessageSquare className="size-3.5" aria-hidden="true" /> Discussion ({thread.length})
            </button>
            {open && (
                <div className="mt-2 space-y-2">
                    <Discussion
                        thread={thread}
                        people={[]}
                        maxKilobytes={0}
                        canPost={canPost}
                        files={false}
                        extra={{ team_goal_id: goalId }}
                        postUrl={route('mentorship.workspace.feedback', slug)}
                        empty="Ask about this goal, share what is blocking it or what helped."
                    />
                </div>
            )}
        </div>
    );
}
