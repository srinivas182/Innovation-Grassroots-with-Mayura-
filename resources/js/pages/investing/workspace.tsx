import { InvestorCheckNotice, LargeCommitmentWarning } from '@/components/investing/investor-protection';
import { MilestonePlan, type PlanView } from '@/components/investing/milestone-plan';
import { useMoney } from '@/lib/money';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { ReportButton } from '@/components/operations/report-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { Conversation, type ConversationData } from '@/components/ux/thread';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Props {
    venture: { slug: string; name: string; dealType: string | null; amount: number | null; preMoney: number | null; valuationCap: number | null };
    questions: { id: number; body: string; shared: boolean; mine: boolean; answer: string | null; answeredOn: string | null }[];
    conversation: ConversationData;
    meetings: { id: number; agenda: string; status: string; proposed: string[]; scheduledAt: string | null; joinUrl: string | null }[];
    notes: { id: number; body: string; at: string | null }[];
    decisions: { decision: string; label: string; reason: string | null; comment: string | null; at: string }[];
    commitment: {
        id: number;
        amount: number;
        status: string;
        statusLabel: string;
        document: number | null;
        active: boolean;
        escrow?: { reference: string; status: string } | null;
    } | null;
    milestones?: PlanView | null;
    commitments: { enabled: boolean; minimum: number; escrow: string; ficaNeeded?: boolean; checkNeeded?: boolean; warnAbove?: number | null };
    options: { decisions: Record<string, string>; passReasons: Record<string, string> };
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

function Section({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
            <h2 className="font-semibold">{title}</h2>
            {children}
        </section>
    );
}

/** S6-C1 Investor workspace for one pitch (IN-09, IN-11). */
export default function Workspace(props: Props) {
    const zar = useMoney();
    const { flash } = usePage<SharedData>().props;
    const { venture } = props;
    const question = useForm<{ body: string; shared: boolean }>({ body: '', shared: false });
    const meeting = useForm({ agenda: '', times: ['', '', ''] });
    const note = useForm({ body: '' });
    const decision = useForm({ decision: '', reason: '', comment: '' });
    const commit = useForm<{ amount: string; risks: boolean; large_ack: boolean }>({ amount: '', risks: false, large_ack: false });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Pitches', href: '/investor/pitches' },
                { title: venture.name, href: `/investor/pitches/${venture.slug}` },
                { title: 'Workspace', href: `/investor/pitches/${venture.slug}/workspace` },
            ]}
        >
            <Head title={`Workspace · ${venture.name}`} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Your workspace"
                    title={venture.name}
                    description={`${venture.dealType ?? 'Deal type not stated'}${venture.amount ? ` · raising ${zar(venture.amount)}` : ''}. Only you see your notes and decisions.`}
                />

                <Section title="Your decision">
                    {props.decisions[0] && (
                        <p>
                            Now: <Badge variant={props.decisions[0].decision === 'pass' ? 'neutral' : 'success'}>{props.decisions[0].label}</Badge>
                        </p>
                    )}
                    <div className="flex flex-wrap gap-2">
                        {Object.entries(props.options.decisions).map(([k, v]) => (
                            <Button
                                key={k}
                                size="sm"
                                variant={decision.data.decision === k ? 'default' : 'outline'}
                                onClick={() => decision.setData('decision', k)}
                            >
                                {v}
                            </Button>
                        ))}
                    </div>
                    {decision.data.decision === 'pass' && (
                        <label className="block space-y-1">
                            <span>Why? The founders see the reason, not your name.</span>
                            <select className={selectClass} value={decision.data.reason} onChange={(e) => decision.setData('reason', e.target.value)}>
                                <option value="">Choose</option>
                                {Object.entries(props.options.passReasons).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                            <InputError message={decision.errors.reason} />
                        </label>
                    )}
                    {decision.data.decision && (
                        <>
                            <Textarea
                                rows={2}
                                placeholder="A comment (optional)"
                                value={decision.data.comment}
                                onChange={(e) => decision.setData('comment', e.target.value)}
                            />
                            <Button
                                size="sm"
                                onClick={() =>
                                    decision.post(route('investing.workspace.decide', venture.slug), {
                                        preserveScroll: true,
                                        onSuccess: () => decision.reset(),
                                    })
                                }
                            >
                                Save decision
                            </Button>
                        </>
                    )}
                    {props.decisions.length > 0 && (
                        <ul className="text-muted-foreground space-y-1 text-xs">
                            {props.decisions.map((d, i) => (
                                <li key={i}>
                                    {d.at}: {d.label}
                                    {d.reason ? ` (${d.reason})` : ''}
                                    {d.comment ? `: ${d.comment}` : ''}
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>

                <Section title="Commit to this round">
                    {!props.commitments.enabled ? (
                        <p className="text-muted-foreground">
                            Commitments open once our legal review is complete. Until then, save your decision as &quot;Want to invest&quot;.
                        </p>
                    ) : props.commitment?.active ? (
                        <div className="space-y-2">
                            <p>
                                You committed <strong>{zar(props.commitment.amount)}</strong>.{' '}
                                <Badge variant="info">{props.commitment.statusLabel}</Badge>
                            </p>
                            <div className="flex flex-wrap gap-2">
                                {props.commitment.escrow && (
                                    <Button asChild size="sm">
                                        <Link href={`/escrow/${props.commitment.escrow.reference}`}>Escrow: {props.commitment.escrow.status}</Link>
                                    </Button>
                                )}
                                {props.commitment.document && (
                                    <Button asChild size="sm" variant="outline">
                                        <Link href={`/documents/legal/${props.commitment.document}`}>Open the commitment letter</Link>
                                    </Button>
                                )}
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() =>
                                        router.post(route('investing.commitments.withdraw', props.commitment!.id), {}, { preserveScroll: true })
                                    }
                                >
                                    Withdraw
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <div className="space-y-2">
                            <label className="block max-w-56 space-y-1">
                                <span>Amount in rand (at least {zar(props.commitments.minimum)})</span>
                                <Input type="number" value={commit.data.amount} onChange={(e) => commit.setData('amount', e.target.value)} />
                                <InputError message={commit.errors.amount} />
                            </label>
                            <StakeEstimate amount={Number(commit.data.amount)} venture={venture} />
                            <label className="flex items-start gap-2">
                                <Checkbox
                                    className="mt-0.5"
                                    checked={commit.data.risks}
                                    onCheckedChange={(v) => commit.setData('risks', v === true)}
                                    aria-label="I understand the risks"
                                />
                                I understand that early-stage investments can lose all their value and are hard to sell.
                            </label>
                            <InputError message={commit.errors.risks} />
                            <LargeCommitmentWarning
                                amount={Number(commit.data.amount)}
                                warnAbove={props.commitments.warnAbove ?? null}
                                checked={commit.data.large_ack}
                                onChange={(v) => commit.setData('large_ack', v)}
                                error={commit.errors.large_ack}
                            />
                            <Button
                                size="sm"
                                disabled={commit.processing}
                                onClick={() => commit.post(route('investing.workspace.commit', venture.slug))}
                            >
                                Prepare my commitment letter
                            </Button>
                        </div>
                    )}
                    {props.commitments.enabled && props.commitments.checkNeeded && !props.commitment?.active && (
                        <InvestorCheckNotice back={`/investor/pitches/${venture.slug}/workspace`} />
                    )}
                    {props.commitments.ficaNeeded && (
                        <p className="text-sm">
                            Before you commit, complete <Link href="/investor/fica">FICA for investing</Link>.
                        </p>
                    )}
                    {props.milestones && (
                        <div className="space-y-2">
                            <h3 className="font-medium">How the money is released</h3>
                            <MilestonePlan plan={props.milestones} />
                        </div>
                    )}
                    <p className="text-muted-foreground text-xs">{props.commitments.escrow}</p>
                </Section>

                <Section title="Questions to the founders">
                    {/* S41d Your questions and the shared answers as one conversation with the founders. */}
                    {props.conversation.entries.length > 0 ? (
                        <Conversation data={props.conversation} compact />
                    ) : (
                        <p className="text-muted-foreground">
                            Ask the founders anything before you decide. They see your question without your name if you share it.
                        </p>
                    )}
                    {props.questions.some((q) => !q.mine) && (
                        <details className="text-xs">
                            <summary className="text-muted-foreground cursor-pointer">Report a question from another investor</summary>
                            <ul className="mt-2 space-y-1">
                                {props.questions
                                    .filter((q) => !q.mine)
                                    .map((q) => (
                                        <li key={q.id} className="flex items-center gap-2">
                                            <span className="min-w-0 flex-1 truncate">{q.body}</span>
                                            <ReportButton type="investor_question" id={q.id} />
                                        </li>
                                    ))}
                            </ul>
                        </details>
                    )}
                    <Textarea
                        rows={3}
                        value={question.data.body}
                        onChange={(e) => question.setData('body', e.target.value)}
                        placeholder="Ask the founders"
                    />
                    <InputError message={question.errors.body} />
                    <label className="flex items-center gap-2">
                        <Checkbox
                            checked={question.data.shared}
                            onCheckedChange={(v) => question.setData('shared', v === true)}
                            aria-label="Share with other investors"
                        />
                        Share the question and answer with other investors (without my name)
                    </label>
                    <Button
                        size="sm"
                        onClick={() =>
                            question.post(route('investing.workspace.ask', venture.slug), { preserveScroll: true, onSuccess: () => question.reset() })
                        }
                    >
                        Send question
                    </Button>
                    {flash?.status === 'question-sent' && <p className="text-green-700 dark:text-green-300">Sent.</p>}
                </Section>

                <Section title="Meetings">
                    {props.meetings.map((m) => (
                        <div key={m.id} className="flex flex-wrap items-center gap-2">
                            <span className="flex-1">{m.agenda}</span>
                            {m.status === 'scheduled' ? (
                                <>
                                    <Badge variant="success">{m.scheduledAt}</Badge>
                                    {m.joinUrl && (
                                        <a className="underline" href={m.joinUrl} target="_blank" rel="noopener noreferrer">
                                            Join
                                        </a>
                                    )}
                                </>
                            ) : (
                                <Badge variant={m.status === 'declined' ? 'neutral' : 'warning'}>
                                    {m.status === 'declined' ? 'Declined' : 'Waiting for the founders'}
                                </Badge>
                            )}
                        </div>
                    ))}
                    <Input
                        value={meeting.data.agenda}
                        onChange={(e) => meeting.setData('agenda', e.target.value)}
                        placeholder="What do you want to discuss?"
                    />
                    <InputError message={meeting.errors.agenda} />
                    <p>Suggest up to three times:</p>
                    <div className="grid gap-2 sm:grid-cols-3">
                        {meeting.data.times.map((t, i) => (
                            <Input
                                key={i}
                                type="datetime-local"
                                value={t}
                                aria-label={`Time ${i + 1}`}
                                onChange={(e) =>
                                    meeting.setData(
                                        'times',
                                        meeting.data.times.map((x, j) => (j === i ? e.target.value : x)),
                                    )
                                }
                            />
                        ))}
                    </div>
                    <InputError message={meeting.errors.times} />
                    <Button
                        size="sm"
                        onClick={() => {
                            meeting.transform((d) => ({ ...d, times: d.times.filter(Boolean) }));
                            meeting.post(route('investing.workspace.meeting', venture.slug), {
                                preserveScroll: true,
                                onSuccess: () => meeting.reset(),
                            });
                        }}
                    >
                        Ask to meet
                    </Button>
                </Section>

                <Section title="Private notes">
                    {props.notes.map((n) => (
                        <p key={n.id} className="whitespace-pre-line">
                            <span className="text-muted-foreground text-xs">{n.at} · </span>
                            {n.body}
                        </p>
                    ))}
                    <Textarea
                        rows={3}
                        value={note.data.body}
                        onChange={(e) => note.setData('body', e.target.value)}
                        placeholder="Only you see this"
                    />
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            note.post(route('investing.workspace.note', venture.slug), { preserveScroll: true, onSuccess: () => note.reset() })
                        }
                    >
                        Save note
                    </Button>
                </Section>
            </div>
        </AppLayout>
    );
}

/**
 * What an amount buys, before committing: stake = amount ÷ (pre-money valuation + amount raised), the usual post-money
 * calculation. Final shares are confirmed when the round closes (cap table).
 */
function StakeEstimate({ amount, venture }: { amount: number; venture: Props['venture'] }) {
    const zar = useMoney();
    if (!amount || amount <= 0) return null;
    if (venture.preMoney) {
        const post = venture.preMoney + (venture.amount ?? amount);
        const pct = (amount / post) * 100;

        return (
            <p className="bg-muted/50 max-w-prose rounded-md p-2 text-xs">
                About <strong>{pct.toFixed(2)}%</strong> of {venture.name} for {zar(amount)}, at a pre-money valuation of {zar(venture.preMoney)} if
                the full {zar(venture.amount ?? amount)} is raised. Your exact shares are confirmed on the cap table when the round closes.
            </p>
        );
    }
    if (venture.valuationCap) {
        return (
            <p className="bg-muted/50 max-w-prose rounded-md p-2 text-xs">
                This converts into shares later, at a valuation of no more than {zar(venture.valuationCap)}: at the cap, {zar(amount)} would be about{' '}
                <strong>{((amount / venture.valuationCap) * 100).toFixed(2)}%</strong>.
            </p>
        );
    }

    return null;
}
