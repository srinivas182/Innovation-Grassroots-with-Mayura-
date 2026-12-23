import { MilestonePlan, type PlanView } from '@/components/investing/milestone-plan';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import { Textarea } from '@/components/ui/textarea';
import { Conversation, type ConversationData } from '@/components/ux/thread';
import { VentureTabs } from '@/components/ventures/venture-tabs';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface CapRow {
    name: string;
    before: number;
    new: number;
    total: number;
    percent: number;
    amount: number;
}

interface Props {
    venture: { slug: string; name: string; status: string };
    listingFee: { url: string } | null;
    interest: { interested: number; invest: number; pass: number };
    passReasons: { reason: string; comment: string | null }[];
    questions: { id: number; body: string; shared: boolean; answer: string | null; askedOn: string | null; conversation: ConversationData }[];
    meetings: {
        id: number;
        investor: string;
        agenda: string;
        status: string;
        proposed: { value: string; label: string }[];
        scheduledAt: string | null;
        joinUrl: string | null;
        conflict: boolean;
    }[];
    milestones?: PlanView | null;
    milestonesRequired?: boolean;
    fees?: { successFeePercent: number; escrowActive: boolean; released: number; partnerFees: number; successFees: number; net: number } | null;
    commitments: {
        id: number;
        investor: string;
        amount: number;
        status: string;
        statusLabel: string;
        document: number | null;
        conflict: boolean;
        escrow?: string | null;
    }[];
    commitmentsEnabled: boolean;
    round: { status: string; totalRaised: number; pricePerShare: number; capTable: CapRow[]; closedOn: string; verifiedOn: string | null } | null;
    escrow: string;
}

const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;
const fmt = (n: number) => new Intl.NumberFormat('en-ZA').format(n);

function Answer({ id }: { id: number }) {
    const form = useForm({ answer: '' });
    return (
        <div className="space-y-2">
            <Textarea rows={2} value={form.data.answer} onChange={(e) => form.setData('answer', e.target.value)} placeholder="Your answer" />
            <Button size="sm" onClick={() => form.post(route('investing.founder.answer', id), { preserveScroll: true })}>
                Answer
            </Button>
        </div>
    );
}

function RoundForm({ slug, countersigned }: { slug: string; countersigned: number }) {
    const form = useForm<{ price_per_share: string; holders: { name: string; shares: string }[]; others: { name: string; amount: string }[] }>({
        price_per_share: '',
        holders: [{ name: '', shares: '' }],
        others: [],
    });
    const set = <K extends 'holders' | 'others'>(key: K, i: number, field: string, value: string) =>
        form.setData(key, form.data[key].map((r, j) => (j === i ? { ...r, [field]: value } : r)) as never);

    return (
        <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
            <h2 className="font-semibold">Close the round</h2>
            <p className="text-muted-foreground">
                {countersigned} countersigned commitment{countersigned === 1 ? '' : 's'} will be included. Add anyone who invested outside the
                platform too. Our team checks the close before it shows on portfolios.
            </p>
            <label className="block max-w-56 space-y-1">
                <span>Price per share (rand)</span>
                <Input
                    type="number"
                    step="0.0001"
                    value={form.data.price_per_share}
                    onChange={(e) => form.setData('price_per_share', e.target.value)}
                />
                <InputError message={form.errors.price_per_share} />
            </label>
            <p>Shareholders before this round</p>
            {form.data.holders.map((h, i) => (
                <div key={i} className="grid grid-cols-2 gap-2">
                    <Input
                        placeholder="Name"
                        value={h.name}
                        onChange={(e) => set('holders', i, 'name', e.target.value)}
                        aria-label={`Shareholder ${i + 1}`}
                    />
                    <Input
                        placeholder="Shares"
                        type="number"
                        value={h.shares}
                        onChange={(e) => set('holders', i, 'shares', e.target.value)}
                        aria-label={`Shares ${i + 1}`}
                    />
                </div>
            ))}
            <Button size="sm" variant="ghost" onClick={() => form.setData('holders', [...form.data.holders, { name: '', shares: '' }])}>
                Add a shareholder
            </Button>
            <InputError message={form.errors.holders} />
            <p>Investors outside the platform in this round</p>
            {form.data.others.map((o, i) => (
                <div key={i} className="grid grid-cols-2 gap-2">
                    <Input
                        placeholder="Name"
                        value={o.name}
                        onChange={(e) => set('others', i, 'name', e.target.value)}
                        aria-label={`Investor ${i + 1}`}
                    />
                    <Input
                        placeholder="Amount (rand)"
                        type="number"
                        value={o.amount}
                        onChange={(e) => set('others', i, 'amount', e.target.value)}
                        aria-label={`Amount ${i + 1}`}
                    />
                </div>
            ))}
            <Button size="sm" variant="ghost" onClick={() => form.setData('others', [...form.data.others, { name: '', amount: '' }])}>
                Add an investor
            </Button>
            <InputError message={form.errors.others} />
            <Button disabled={form.processing} onClick={() => form.post(route('investing.founder.round', slug), { preserveScroll: true })}>
                Close the round
            </Button>
        </section>
    );
}

/** S6-C1/C2 Investor interest, Q&A, meetings, commitments and the round (FO-09 to FO-12). */
export default function Investors(props: Props) {
    const { flash } = usePage<SharedData>().props;
    const [times, setTimes] = useState<Record<number, string>>({});
    const countersigned = props.commitments.filter((c) => c.status === 'countersigned').length;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Ventures', href: '/ventures' },
                { title: props.venture.name, href: `/ventures/${props.venture.slug}/pitch` },
                { title: 'Investors', href: `/ventures/${props.venture.slug}/investors` },
            ]}
        >
            <Head title={`Investors · ${props.venture.name}`} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <VentureTabs slug={props.venture.slug} current="investors" />
                <PageHeader eyebrow="Investors" title="Interest, questions and commitments" description={props.escrow} />
                {props.listingFee && (
                    <div className="flex flex-wrap items-center gap-3 rounded-xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                        <span className="flex-1">You passed due diligence. Pay the listing package to go live for investors.</span>
                        <Button asChild size="sm">
                            <Link href={props.listingFee.url}>Pay the listing package</Link>
                        </Button>
                    </div>
                )}
                {flash?.status === 'round-closed' && (
                    <p className="text-sm text-green-700 dark:text-green-300">Round closed. Our team will check it.</p>
                )}
                <div className="grid gap-3 sm:grid-cols-3">
                    <StatTile label="Interested" value={String(props.interest.interested)} />
                    <StatTile label="Want to invest" value={String(props.interest.invest)} />
                    <StatTile label="Passed" value={String(props.interest.pass)} />
                </div>
                {props.passReasons.length > 0 && (
                    <section className="space-y-2 text-sm">
                        <h2 className="font-semibold">Why investors passed</h2>
                        <ul className="divide-y rounded-xl border">
                            {props.passReasons.map((p, i) => (
                                <li key={i} className="p-3">
                                    {p.reason}
                                    {p.comment ? <span className="text-muted-foreground">: {p.comment}</span> : null}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
                <section className="space-y-2 text-sm">
                    <h2 className="font-semibold">Questions</h2>
                    {props.questions.length === 0 && <p className="text-muted-foreground">No questions yet.</p>}
                    {props.questions.map((q) => (
                        <article key={q.id} className="bg-card space-y-3 rounded-xl border p-4">
                            {q.shared && <Badge variant="secondary">Shared with all investors</Badge>}
                            <Conversation data={q.conversation} compact />
                            {!q.answer && <Answer id={q.id} />}
                        </article>
                    ))}
                </section>
                <section className="space-y-2 text-sm">
                    <h2 className="font-semibold">Meeting requests</h2>
                    {props.meetings.length === 0 && <p className="text-muted-foreground">No requests yet.</p>}
                    {props.meetings.map((m) => (
                        <article key={m.id} className="bg-card space-y-2 rounded-xl border p-4">
                            <p className="font-medium">
                                {m.investor} {m.conflict && <Badge variant="warning">Declared a link to you</Badge>}
                            </p>
                            <p>{m.agenda}</p>
                            {m.status === 'requested' ? (
                                <div className="flex flex-wrap items-center gap-2">
                                    <select
                                        className="border-input bg-background h-11 rounded-md border px-3"
                                        value={times[m.id] ?? ''}
                                        onChange={(e) => setTimes({ ...times, [m.id]: e.target.value })}
                                        aria-label="Time"
                                    >
                                        <option value="">Choose a time</option>
                                        {m.proposed.map((p) => (
                                            <option key={p.value} value={p.value}>
                                                {p.label}
                                            </option>
                                        ))}
                                    </select>
                                    <Button
                                        size="sm"
                                        disabled={!times[m.id]}
                                        onClick={() =>
                                            router.post(
                                                route('investing.founder.schedule', m.id),
                                                { decision: 'accept', time: times[m.id] },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Confirm
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                            router.post(route('investing.founder.schedule', m.id), { decision: 'decline' }, { preserveScroll: true })
                                        }
                                    >
                                        None of these
                                    </Button>
                                </div>
                            ) : m.status === 'scheduled' ? (
                                <p>
                                    <Badge variant="success">{m.scheduledAt}</Badge>{' '}
                                    {m.joinUrl && (
                                        <a className="underline" href={m.joinUrl} target="_blank" rel="noopener noreferrer">
                                            Join
                                        </a>
                                    )}
                                </p>
                            ) : (
                                <Badge variant="neutral">Declined</Badge>
                            )}
                        </article>
                    ))}
                </section>
                <section className="space-y-2 text-sm">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="flex-1 font-semibold">Milestone plan</h2>
                        <Link className="underline" href={`/ventures/${props.venture.slug}/milestones`}>
                            {props.milestones ? 'Open the plan' : 'Set up a plan'}
                        </Link>
                    </div>
                    {props.milestones ? (
                        <MilestonePlan plan={props.milestones} />
                    ) : (
                        <p className="text-muted-foreground">
                            {props.milestonesRequired
                                ? 'Your raise needs a published milestone plan before investors can commit.'
                                : 'Optional: release the money in stages to build investor confidence.'}
                        </p>
                    )}
                </section>
                <section className="space-y-2 text-sm">
                    <h2 className="font-semibold">Commitments</h2>
                    {!props.commitmentsEnabled && <p className="text-muted-foreground">Commitments open once our legal review is complete.</p>}
                    {props.fees?.escrowActive && (
                        <p className="text-muted-foreground">
                            From money released to you, the escrow partner's fee and a {props.fees.successFeePercent}% success fee are deducted.
                            Investors pay only what they commit.
                        </p>
                    )}
                    {props.fees && props.fees.released > 0 && (
                        <p className="space-x-2">
                            <a className="underline" href={route('investing.founder.statement', props.venture.slug)}>
                                Download the funding statement (PDF)
                            </a>
                        </p>
                    )}
                    {props.fees && props.fees.released > 0 && (
                        <p>
                            Released {zar(props.fees.released)} · escrow fees {zar(props.fees.partnerFees)} · success fees{' '}
                            {zar(props.fees.successFees)} · net to {props.venture.name} <strong>{zar(props.fees.net)}</strong>
                        </p>
                    )}
                    {props.commitments.length > 0 && (
                        <ul className="divide-y rounded-xl border">
                            {props.commitments.map((c) => (
                                <li key={c.id} className="flex flex-wrap items-center gap-3 p-3">
                                    <span className="flex-1">
                                        {c.investor} · {zar(c.amount)} {c.conflict && <Badge variant="warning">Declared a link to you</Badge>}
                                    </span>
                                    <Badge variant={c.status === 'countersigned' || c.status === 'closed' ? 'success' : 'info'}>
                                        {c.statusLabel}
                                    </Badge>
                                    {c.escrow && <Badge variant="neutral">Escrow: {c.escrow}</Badge>}
                                    {c.document && (
                                        <Link className="underline" href={`/documents/legal/${c.document}`}>
                                            {c.status === 'signed' ? 'Countersign' : 'Letter'}
                                        </Link>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                {props.round ? (
                    <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">
                            Round closed {props.round.closedOn}{' '}
                            <Badge variant={props.round.status === 'verified' ? 'success' : props.round.status === 'queried' ? 'warning' : 'info'}>
                                {props.round.status === 'verified'
                                    ? `Verified ${props.round.verifiedOn}`
                                    : props.round.status === 'queried'
                                      ? 'Question from our team'
                                      : 'Being checked'}
                            </Badge>
                        </h2>
                        <p>
                            Raised {zar(props.round.totalRaised)} at R{props.round.pricePerShare} per share.
                        </p>
                        <table className="w-full text-left">
                            <thead>
                                <tr className="text-muted-foreground text-xs">
                                    <th className="py-1">Shareholder</th>
                                    <th>Before</th>
                                    <th>New</th>
                                    <th>After</th>
                                    <th>%</th>
                                </tr>
                            </thead>
                            <tbody>
                                {props.round.capTable.map((r, i) => (
                                    <tr key={i} className="border-t">
                                        <td className="py-1">{r.name}</td>
                                        <td>{fmt(r.before)}</td>
                                        <td>{fmt(r.new)}</td>
                                        <td>{fmt(r.total)}</td>
                                        <td>{r.percent}%</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </section>
                ) : (
                    props.venture.status === 'live' && <RoundForm slug={props.venture.slug} countersigned={countersigned} />
                )}
            </div>
        </AppLayout>
    );
}
