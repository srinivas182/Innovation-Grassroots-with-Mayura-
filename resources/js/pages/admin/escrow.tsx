import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

import { IdeaDealAction } from '@/components/ideas/deal-action';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

const selectClass = 'border-input bg-background h-9 rounded-md border px-2 text-sm';
const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

interface Payment {
    id: number;
    reference: string;
    amount: number;
    fee: number;
    successFee: number;
    net: number;
    status: string;
    partner: string;
    manual: boolean;
    partnerState: string | null;
    investor: string;
    venture: string;
    note: string | null;
    created: string;
    mismatch: string | null;
    reconciled: string | null;
    staged: boolean;
    releasedSoFar: number;
    due: string[];
    partnerReport: { kind: string; reference: string; note: string | null; at: string } | null;
}

/** S64 Mohit 31 Dec, point 6: an idea sale HQ has paid out. */
interface IdeaSaleDone {
    id: number;
    idea: string;
    seller: string;
    buyer: string;
    invoiceNumber: string | null;
    amount: number;
    commission: number;
    paid: string | null;
    reference: string | null;
    files: Record<string, string>;
}

interface IdeaSale {
    id: number;
    idea: string;
    seller: string;
    buyer: string;
    reference: string | null;
    amount: number;
    commission: number;
    step: 'received' | 'released';
    signed: string | null;
    buyerPaid: string | null;
    proof: string | null;
    invoice: string | null;
    payTo: { holder: string; bank: string; account: string; branch: string; type: string } | null;
}

/** S58 Issues 30 Dec: an Idea Bank sale waiting for the buyer's money, or for the seller to be paid. */
function IdeaSaleRow({ s }: { s: IdeaSale }) {
    const received = s.step === 'received';
    return (
        <li className="space-y-2 p-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <strong className="flex-1">
                    {s.reference} · “{s.idea}” · {s.buyer} → {s.seller}
                </strong>
                <Badge variant="warning">
                    {received ? (s.proof ? 'Proof of payment to check' : 'Waiting for the buyer’s money') : 'Pay the seller'}
                </Badge>
            </div>
            <p className="text-muted-foreground text-xs">
                {received
                    ? `Buyer pays ${zar(s.amount + s.commission)} (price ${zar(s.amount)} + commission ${zar(s.commission)}). Signed ${s.signed ?? ''}.`
                    : `Transaction completed. Pay ${zar(s.amount)} to the seller from escrow, then upload the slip.`}
                {received && s.buyerPaid && <span className="block font-medium text-[#b45309]">Buyer paid: {s.buyerPaid}</span>}
            </p>
            <div className="flex flex-wrap gap-3 text-xs">
                {s.proof && (
                    <a className="font-medium underline" href={s.proof} target="_blank" rel="noreferrer">
                        Open the buyer’s proof of payment
                    </a>
                )}
                {s.invoice && (
                    <a className="font-medium underline" href={s.invoice} target="_blank" rel="noreferrer">
                        Invoice
                    </a>
                )}
            </div>
            {!received && s.payTo && (
                <p className="rounded-lg bg-slate-50 p-2 text-xs dark:bg-slate-900">
                    Pay to: {s.payTo.holder} · {s.payTo.bank} · account {s.payTo.account} · branch {s.payTo.branch} · {s.payTo.type}
                </p>
            )}
            {!received && !s.payTo && (
                <p className="text-xs text-[#b45309]">The seller has not added bank details yet. They were asked when the deal was signed.</p>
            )}
            <IdeaDealAction key={`${s.id}-${s.step}`} id={s.id} step={s.step} reference={s.reference} />
        </li>
    );
}

function Row({ p, statuses }: { p: Payment; statuses: Record<string, string> }) {
    const [note, setNote] = useState('');
    const act = (action: string) => router.post(route('investing.admin.escrow.act', p.id), { action, note }, { preserveScroll: true });
    const urgent = p.mismatch !== null || ['setup_failed', 'refund_due', 'release_due'].includes(p.status);

    return (
        <li className="space-y-2 p-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <strong className="flex-1">
                    {p.reference} · {zar(p.amount)} · {p.investor} → {p.venture}
                </strong>
                <Badge variant={urgent ? 'warning' : p.status === 'released' ? 'success' : 'info'}>{statuses[p.status]}</Badge>
            </div>
            <p className="text-muted-foreground text-xs">
                {p.partner}
                {p.partnerState && <> · partner says {p.partnerState}</>} · partner fee {zar(p.fee)} · success fee {zar(p.successFee)} · net to
                venture {zar(p.net)} · opened {p.created}
            </p>
            {p.staged && (
                <p className="text-xs">
                    Released in milestones: {zar(p.releasedSoFar)} of {zar(p.amount)} so far
                    {p.due.length > 0 && <> · due now: {p.due.join(', ')}</>}
                </p>
            )}
            {p.note && <p className="text-xs">{p.note}</p>}
            {p.mismatch && (
                <p className="text-destructive text-xs font-medium">
                    Does not match the partner: {p.mismatch} Check it in the partner's portal before acting.
                </p>
            )}
            {p.reconciled && <p className="text-muted-foreground text-xs">Checked with the partner {p.reconciled}</p>}
            {p.partnerReport && (
                <p className="rounded-md bg-sky-50 p-2 text-xs text-sky-900 dark:bg-sky-950 dark:text-sky-100">
                    Partner reported {p.partnerReport.kind.toLowerCase()} ({p.partnerReport.at}), their reference {p.partnerReport.reference}
                    {p.partnerReport.note ? `: ${p.partnerReport.note}` : ''}. Check it, then record it below.
                </p>
            )}
            <div className="flex flex-wrap items-center gap-2">
                <Input
                    className="h-9 max-w-72"
                    aria-label={`Partner reference or reason for ${p.reference}`}
                    placeholder="Partner's reference or reason"
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                />
                {p.status === 'setup_failed' && (
                    <Button size="sm" onClick={() => act('retry')}>
                        Try again
                    </Button>
                )}
                {!p.manual && ['awaiting_payment', 'funds_received', 'release_due', 'partly_released'].includes(p.status) && (
                    <Button size="sm" variant="outline" onClick={() => act('sync')}>
                        Check with the partner
                    </Button>
                )}
                {p.manual && p.status === 'awaiting_payment' && (
                    <Button size="sm" onClick={() => act('received')}>
                        Money received
                    </Button>
                )}
                {(p.staged
                    ? p.status === 'release_due'
                    : ['funds_received', 'release_due'].includes(p.status) && (p.manual || p.status === 'release_due')) && (
                    <Button size="sm" onClick={() => act('released')}>
                        {p.staged ? 'Due parts released to the venture' : 'Released to the venture'}
                    </Button>
                )}
                {p.status === 'funds_received' && (
                    <Button size="sm" variant="outline" onClick={() => act('refund_due')}>
                        Refund due
                    </Button>
                )}
                {p.status === 'refund_due' && (
                    <Button size="sm" onClick={() => act('refunded')}>
                        Refunded in the partner's portal
                    </Button>
                )}
            </div>
        </li>
    );
}

function VentureAccount({ v }: { v: { id: number; name: string; escrow_token: string | null; slug?: string } }) {
    const form = useForm({ escrow_token: v.escrow_token ?? '' });
    return (
        <form
            className="flex flex-wrap items-center gap-2 p-3 text-sm"
            onSubmit={(e) => {
                e.preventDefault();
                form.put(route('investing.admin.escrow.venture', v.slug ?? v.id), { preserveScroll: true });
            }}
        >
            <span className="flex-1 font-medium">{v.name}</span>
            <Input
                className="h-9 max-w-64"
                aria-label={`Escrow payout token for ${v.name}`}
                placeholder="Partner token or account"
                value={form.data.escrow_token}
                onChange={(e) => form.setData('escrow_token', e.target.value)}
            />
            <Button size="sm" variant="outline" type="submit" disabled={form.processing}>
                Save
            </Button>
        </form>
    );
}

/** S12.2 Every escrow payment, what needs staff action, and the ventures' payout accounts at the partner. */
export default function AdminEscrow({
    payments,
    statuses,
    filters,
    totals,
    ventures,
    ideaSales,
    ideaSalesDone = [],
}: {
    ideaSales: IdeaSale[];
    ideaSalesDone?: IdeaSaleDone[];
    payments: Payment[];
    statuses: Record<string, string>;
    filters: { status?: string };
    totals: Record<string, number>;
    ventures: { id: number; name: string; escrow_token: string | null; slug?: string }[];
}) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    return (
        <AppLayout breadcrumbs={[{ title: 'Escrow', href: '/admin/escrow' }]}>
            <Head title="Escrow" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Money"
                    title="Escrow"
                    description="The partner holds the money; this page records what it reports. Refunds are made in the partner's portal, then recorded here."
                    actions={
                        <Button asChild variant="outline">
                            <a href={route('investing.admin.escrow.export')}>Export to Excel</a>
                        </Button>
                    }
                />
                <section className="grid gap-3 sm:grid-cols-3">
                    <StatTile label="In escrow" value={zar(totals.funds_received ?? 0)} />
                    <StatTile label="Release due" value={zar(totals.release_due ?? 0)} />
                    <StatTile label="Refund due" value={zar(totals.refund_due ?? 0)} />
                </section>
                <InputError message={errors.payment} />
                <section className="space-y-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="flex-1 text-lg font-semibold">Payments</h2>
                        <select
                            aria-label="Filter by status"
                            className={selectClass}
                            value={filters.status ?? ''}
                            onChange={(e) =>
                                router.get(route('investing.admin.escrow'), { status: e.target.value || undefined }, { preserveState: true })
                            }
                        >
                            <option value="">Every status</option>
                            {Object.entries(statuses).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </div>
                    {payments.length === 0 && <p className="text-muted-foreground text-sm">No escrow payments yet.</p>}
                    <ul className="divide-y rounded-xl border">
                        {payments.map((p) => (
                            <Row key={p.id} p={p} statuses={statuses} />
                        ))}
                    </ul>
                </section>
                <section className="space-y-2" aria-labelledby="idea-sales">
                    <h2 id="idea-sales" className="text-lg font-semibold">
                        Idea Bank sales
                    </h2>
                    <p className="text-muted-foreground text-xs">
                        Check the buyer’s proof of payment with the escrow partner, upload HQ’s receipt and tap Transaction completed: the idea passes
                        to the buyer and the invoice and completion certificate are issued. Then pay the seller and upload the slip.
                    </p>
                    {ideaSales.length === 0 ? (
                        <p className="text-muted-foreground text-sm">No idea sales waiting.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border">
                            {ideaSales.map((s) => (
                                <IdeaSaleRow key={s.id} s={s} />
                            ))}
                        </ul>
                    )}
                </section>
                <section className="space-y-2" aria-labelledby="idea-sales-done">
                    <h2 id="idea-sales-done" className="text-lg font-semibold">
                        Completed idea sales
                    </h2>
                    <p className="text-muted-foreground text-xs">
                        Every idea sale HQ has paid out, newest first. The seller sees the same payout slip on the deal page.
                    </p>
                    {ideaSalesDone.length === 0 ? (
                        <p className="text-muted-foreground text-sm">No idea sales paid out yet.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border">
                            {ideaSalesDone.map((s) => (
                                <li key={s.id} className="space-y-1.5 p-3 text-sm">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <strong className="flex-1">
                                            {s.invoiceNumber ?? 'Idea sale'} · “{s.idea}” · {s.buyer} → {s.seller}
                                        </strong>
                                        <Badge variant="success">Seller paid</Badge>
                                    </div>
                                    <p className="text-muted-foreground text-xs">
                                        Paid {zar(s.amount)} to the seller on {s.paid}. Commission {zar(s.commission)}.
                                        {s.reference && ` Reference: ${s.reference}.`}
                                    </p>
                                    <div className="flex flex-wrap gap-3 text-xs">
                                        {Object.entries(s.files).map(([label, url]) => (
                                            <a key={label} className="font-medium underline" href={url} target="_blank" rel="noreferrer">
                                                {label}
                                            </a>
                                        ))}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                <section className="space-y-2">
                    <h2 className="text-lg font-semibold">Venture payout accounts at the partner</h2>
                    <p className="text-muted-foreground text-xs">
                        TradeSafe pays a venture through a token holding its bank details. Set it before investors can pay.
                    </p>
                    {ventures.length === 0 && <p className="text-muted-foreground text-sm">No venture needs one yet.</p>}
                    <div className="divide-y rounded-xl border">
                        {ventures.map((v) => (
                            <VentureAccount key={v.id} v={v} />
                        ))}
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
