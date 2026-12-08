import { Head, Link, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { MilestonePlan, type PlanView } from '@/components/investing/milestone-plan';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

interface Summary {
    goals: { title: string; progress: number; status: string }[];
    updates: { count: number; onTime: number; revenue: number | null; customers: number | null; jobs: number | null };
    pilots: { title: string; outcome: string | null }[];
    hires: number;
}

interface Review {
    id: number;
    position: number;
    title: string;
    evidenceRequired: string;
    percent: number;
    dueOn: string | null;
    status: string;
    statusLabel: string;
    evidence: string | null;
    file: boolean;
    summary: Summary | null;
    submittedAt: string | null;
    mentor: string | null;
    mentorRecommends: boolean | null;
    mentorNote: string | null;
    decidedBy: string | null;
    decisionNote: string | null;
    decidedAt: string | null;
    appealReason: string | null;
    appealed: boolean;
    appealDecidedBy: string | null;
    decideBy: string | null;
    overdue: boolean;
    inEscrow: number;
    releases: number;
}

function SummaryView({ s }: { s: Summary }) {
    return (
        <ul className="list-disc space-y-1 pl-5">
            <li>
                Monthly updates: {s.updates.count} sent ({s.updates.onTime} on time)
                {s.updates.revenue !== null && (
                    <>
                        {' '}
                        · latest revenue {zar(s.updates.revenue)}, {s.updates.customers} customers, {s.updates.jobs} jobs
                    </>
                )}
            </li>
            {s.goals.map((g) => (
                <li key={g.title}>
                    Goal "{g.title}": {g.progress}% ({g.status.replace('_', ' ')})
                </li>
            ))}
            {s.pilots.map((p) => (
                <li key={p.title}>
                    Pilot "{p.title}" completed{p.outcome && <>: {p.outcome}</>}
                </li>
            ))}
            <li>Hires confirmed by both sides: {s.hires}</li>
        </ul>
    );
}

/** S15.2 One milestone's review: evidence, the mentor's recommendation, our team's decision and one appeal. */
export default function MilestoneReview({
    role,
    venture,
    plan,
    milestone: m,
    canDecide,
}: {
    role: 'founder' | 'mentor' | 'staff';
    venture: { name: string; slug: string };
    plan: PlanView;
    milestone: Review;
    canDecide: boolean;
}) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const submit = useForm<{ evidence: string; file: File | null }>({ evidence: m.evidence ?? '', file: null });
    const recommend = useForm<{ recommends: boolean; note: string }>({ recommends: true, note: '' });
    const decide = useForm<{ approve: boolean; note: string }>({ approve: true, note: '' });
    const appeal = useForm({ reason: '' });
    const canSubmit = role === 'founder' && ['pending', 'rejected'].includes(m.status) && m.position > 1;

    return (
        <AppLayout breadcrumbs={[{ title: `Milestone ${m.position}`, href: `/milestones/${m.id}` }]}>
            <Head title={`Milestone ${m.position}: ${m.title}`} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 text-sm md:p-6">
                <PageHeader
                    eyebrow={venture.name}
                    title={`Milestone ${m.position}: ${m.title}`}
                    description={`${m.percent}% of the money in escrow (${zar(m.releases)} across all investors) is released when our team approves it.`}
                />
                <section className="bg-card space-y-2 rounded-xl border p-4">
                    <div className="flex flex-wrap items-center gap-2">
                        <strong className="flex-1">Evidence needed</strong>
                        <Badge variant={m.overdue ? 'warning' : 'info'}>{m.statusLabel}</Badge>
                    </div>
                    <p>
                        {m.evidenceRequired}
                        {m.dueOn && <> · target {m.dueOn}</>}
                    </p>
                    {m.decideBy && (
                        <p className={m.overdue ? 'text-destructive font-medium' : 'text-muted-foreground'}>
                            Our team decides by {m.decideBy}
                            {m.overdue && ' (overdue)'}. Nothing is released until someone decides.
                        </p>
                    )}
                    <p className="text-muted-foreground">Still in escrow under this plan: {zar(m.inEscrow)}</p>
                    <InputError message={errors.milestone} />
                </section>

                {m.submittedAt && (
                    <section className="space-y-3 rounded-xl border p-4">
                        <h2 className="font-semibold">Evidence sent on {m.submittedAt}</h2>
                        <p className="whitespace-pre-line">{m.evidence}</p>
                        {m.file && (
                            <a className="underline" href={`/milestones/${m.id}/evidence`}>
                                Download the evidence file
                            </a>
                        )}
                        {m.summary && (
                            <div className="space-y-1">
                                <h3 className="font-medium">What the platform shows since the last milestone</h3>
                                <SummaryView s={m.summary} />
                            </div>
                        )}
                        {m.mentorRecommends !== null && (
                            <p>
                                <strong>{m.mentor}</strong> (mentor){' '}
                                {m.mentorRecommends ? 'recommends releasing it' : 'does not recommend releasing it'}: {m.mentorNote}
                            </p>
                        )}
                        {m.decidedAt && m.decisionNote && (
                            <p>
                                <strong>{m.decidedBy ?? 'Our team'}</strong> decided on {m.decidedAt}: {m.decisionNote}
                            </p>
                        )}
                        {m.appealReason && (
                            <p>
                                <strong>Appeal:</strong> {m.appealReason}
                                {m.appealDecidedBy && <> · decided by {m.appealDecidedBy}</>}
                            </p>
                        )}
                    </section>
                )}

                {canSubmit && (
                    <form
                        className="space-y-2 rounded-xl border p-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            submit.post(route('investing.milestones.submit', m.id), { forceFormData: true, preserveScroll: true });
                        }}
                    >
                        <h2 className="font-semibold">{m.status === 'rejected' ? 'Send more evidence' : 'Send your evidence'}</h2>
                        <p className="text-muted-foreground">
                            We add a summary of your goals, monthly updates, pilots and confirmed hires automatically. Your mentor recommends; our
                            team decides within 5 working days.
                        </p>
                        <Textarea
                            aria-label="What you achieved and how the evidence shows it"
                            rows={6}
                            value={submit.data.evidence}
                            onChange={(e) => submit.setData('evidence', e.target.value)}
                        />
                        <InputError message={submit.errors.evidence} />
                        <input
                            type="file"
                            aria-label="Evidence file"
                            accept=".pdf,.jpg,.jpeg,.png,.xlsx,.docx,.csv"
                            onChange={(e) => submit.setData('file', e.target.files?.[0] ?? null)}
                        />
                        <InputError message={submit.errors.file} />
                        <Button type="submit" disabled={submit.processing}>
                            Send evidence
                        </Button>
                    </form>
                )}

                {role === 'founder' && m.status === 'rejected' && !m.appealed && (
                    <form
                        className="space-y-2 rounded-xl border p-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            appeal.post(route('investing.milestones.appeal', m.id), { preserveScroll: true });
                        }}
                    >
                        <h2 className="font-semibold">Appeal the decision</h2>
                        <p className="text-muted-foreground">You can appeal once. A different team member reviews it within 5 working days.</p>
                        <Textarea
                            aria-label="Why the decision should change"
                            value={appeal.data.reason}
                            onChange={(e) => appeal.setData('reason', e.target.value)}
                        />
                        <InputError message={appeal.errors.reason} />
                        <Button type="submit" variant="outline" disabled={appeal.processing}>
                            Appeal
                        </Button>
                    </form>
                )}

                {role === 'mentor' && m.status === 'submitted' && (
                    <form
                        className="space-y-2 rounded-xl border p-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            recommend.post(route('investing.milestones.recommend', m.id), { preserveScroll: true });
                        }}
                    >
                        <h2 className="font-semibold">Your recommendation</h2>
                        <div className="flex gap-4">
                            <label className="flex items-center gap-2">
                                <input type="radio" checked={recommend.data.recommends} onChange={() => recommend.setData('recommends', true)} />
                                Release it
                            </label>
                            <label className="flex items-center gap-2">
                                <input type="radio" checked={!recommend.data.recommends} onChange={() => recommend.setData('recommends', false)} />
                                Do not release yet
                            </label>
                        </div>
                        <Textarea aria-label="Why" value={recommend.data.note} onChange={(e) => recommend.setData('note', e.target.value)} />
                        <InputError message={recommend.errors.note} />
                        <Button type="submit" disabled={recommend.processing}>
                            Send recommendation
                        </Button>
                    </form>
                )}

                {canDecide && (
                    <form
                        className="space-y-2 rounded-xl border p-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            decide.post(route('investing.milestones.decide', m.id), { preserveScroll: true });
                        }}
                    >
                        <h2 className="font-semibold">{m.status === 'appealed' ? 'Decide the appeal' : 'Decision'}</h2>
                        <div className="flex gap-4">
                            <label className="flex items-center gap-2">
                                <input type="radio" checked={decide.data.approve} onChange={() => decide.setData('approve', true)} />
                                Approve and release
                            </label>
                            <label className="flex items-center gap-2">
                                <input type="radio" checked={!decide.data.approve} onChange={() => decide.setData('approve', false)} />
                                Not approved
                            </label>
                        </div>
                        <Textarea aria-label="Decision note" value={decide.data.note} onChange={(e) => decide.setData('note', e.target.value)} />
                        <Button type="submit" disabled={decide.processing}>
                            Record the decision
                        </Button>
                    </form>
                )}

                <section className="space-y-2">
                    <h2 className="font-semibold">The plan</h2>
                    <MilestonePlan plan={plan} links />
                    {role === 'founder' && <Link href={`/ventures/${venture.slug}/milestones`}>Back to the milestone plan</Link>}
                </section>
            </div>
        </AppLayout>
    );
}
