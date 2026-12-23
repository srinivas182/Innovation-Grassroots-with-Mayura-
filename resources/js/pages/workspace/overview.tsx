import { Link, router, useForm } from '@inertiajs/react';
import { CalendarClock, Sparkles, Video } from 'lucide-react';
import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ProgressBar } from '@/components/ui/progress-bar';
import { StatTile } from '@/components/ui/stat-tile';
import { Textarea } from '@/components/ui/textarea';
import { ActionList } from '@/components/workspace/action-list';
import { type ActionItem, type WorkspaceFrame, WorkspaceShell } from '@/components/workspace/workspace-shell';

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
}
interface Props extends WorkspaceFrame {
    readiness: { venture: string; slug: string; score: number } | null;
    nextMeeting: MeetingRow | null;
    engagement: { sessions: number; answered: number; updates: number; waiting: number };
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
    }[];
    actions: ActionItem[];
}
const GOAL: Record<string, 'success' | 'info' | 'warning' | 'danger'> = { done: 'info', on_track: 'success', at_risk: 'warning', overdue: 'danger' };

function Suggestion({ slug, goalId, draft }: { slug: string; goalId: number; draft: { id: number; output: string } }) {
    const form = useForm({ decision: 'share', text: draft.output });
    const send = (decision: string) => {
        form.transform((d) => ({ ...d, decision }));
        form.post(route('mentorship.workspace.goals.share', [slug, goalId, draft.id]), { preserveScroll: true });
    };
    return (
        <div className="space-y-2 rounded-lg border border-violet-300 bg-violet-50 p-3 text-violet-950 dark:bg-violet-950/40 dark:text-violet-300">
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
        <section className="bg-card flex flex-wrap items-center gap-2 rounded-xl border p-4 text-sm" aria-label="Rate your mentoring">
            <span>How is mentoring with {mentor} going?</span>
            {[1, 2, 3, 4, 5].map((n) => (
                <button
                    key={n}
                    type="button"
                    aria-label={`${n} out of 5`}
                    className={`size-8 rounded-full border ${n <= score ? 'bg-amber-400 text-white' : ''}`}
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

export default function Overview(props: Props) {
    const { readiness, nextMeeting, engagement, latestSummary, goals, actions } = props;
    const base = `/teams/${props.team.slug}/workspace`;

    return (
        <WorkspaceShell frame={props} title="Overview">
            {props.role === 'member' && <RateMentoring slug={props.team.slug} mentor={props.mentor.name} />}
            <section className="bg-card flex flex-wrap items-center gap-3 rounded-xl border p-4">
                <CalendarClock className="text-emerald size-6" />
                <div className="flex-1">
                    <p className="text-muted-foreground text-xs">Next meeting</p>
                    <p className="font-semibold">{nextMeeting ? `${nextMeeting.label} SAST · ${nextMeeting.minutes} min` : 'Nothing booked yet'}</p>
                </div>
                {nextMeeting ? (
                    <Button asChild>
                        <a href={nextMeeting.joinUrl} target="_blank" rel="noopener noreferrer">
                            <Video className="size-4" /> Join
                        </a>
                    </Button>
                ) : (
                    props.role !== 'staff' && (
                        <Button asChild>
                            <Link href={`${base}/meetings`}>Book a session</Link>
                        </Button>
                    )
                )}
            </section>
            <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                <StatTile label="Readiness" value={readiness ? `${readiness.score}` : '–'} hint={readiness ? readiness.venture : 'No venture yet'} />
                <StatTile label="Sessions (30 days)" value={String(engagement.sessions)} />
                <StatTile
                    label="Questions answered"
                    value={String(engagement.answered)}
                    hint={engagement.waiting ? `${engagement.waiting} waiting` : undefined}
                />
                <StatTile label="Weekly updates" value={String(engagement.updates)} hint="last 30 days" />
            </div>
            {/* QA GE-026 The optional advisor agreement sits under the figures, not inside their grid. */}
            {readiness && (
                <p className="text-muted-foreground -mt-2 text-sm">
                    Want to formalise the mentor's role in {readiness.venture}?{' '}
                    <Link className="text-primary underline" href={`/ventures/${readiness.slug}/advisor`}>
                        Set up an advisor agreement (optional)
                    </Link>
                </p>
            )}
            <section className="bg-card space-y-2 rounded-xl border p-4">
                <h2 className="font-semibold">Latest session</h2>
                {latestSummary ? (
                    <>
                        <p className="text-muted-foreground text-xs">{latestSummary.date}</p>
                        <p className="text-sm whitespace-pre-line">{latestSummary.text}</p>
                    </>
                ) : (
                    <p className="text-muted-foreground text-sm">The mentor's summary appears here after your first session.</p>
                )}
            </section>
            <section className="space-y-2">
                <div className="flex items-center justify-between">
                    <h2 className="font-semibold">Goals</h2>
                    <Link href={`/teams/${props.team.slug}`} className="text-sm underline">
                        Manage goals
                    </Link>
                </div>
                {goals.length === 0 && <p className="text-muted-foreground text-sm">No goals yet.</p>}
                {goals.map((g) => (
                    <div key={g.id} className="bg-card space-y-1 rounded-xl border p-3 text-sm">
                        <div className="flex items-center gap-2">
                            <span className="flex-1">{g.title}</span>
                            <Badge variant={GOAL[g.status] ?? 'info'}>{g.status.replace('_', ' ')}</Badge>
                        </div>
                        <ProgressBar
                            value={g.progress}
                            label={g.title}
                            tone={g.light === 'green' ? 'success' : g.light === 'amber' ? 'warning' : g.status === 'done' ? 'brand' : 'danger'}
                        />
                        {g.projection && !g.projection.willMeet && (
                            <p className="text-xs font-medium text-amber-800 dark:text-amber-300">
                                Early warning: at this pace about {g.projection.projected} by {g.due}.
                            </p>
                        )}
                        {props.role === 'mentor' &&
                            g.status !== 'done' &&
                            (g.suggestion ? (
                                <Suggestion slug={props.team.slug} goalId={g.id} draft={g.suggestion} />
                            ) : (
                                (g.status !== 'on_track' || g.projection?.willMeet === false) && (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                            router.post(
                                                route('mentorship.workspace.goals.suggest', [props.team.slug, g.id]),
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
            <ActionList frame={props} actions={actions} />
        </WorkspaceShell>
    );
}
