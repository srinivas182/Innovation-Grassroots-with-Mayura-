import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

type Payment = {
    id: number;
    reference: string;
    amount: number;
    fee: number;
    status: string;
    investor: string;
    venture: string;
    created: string;
    due: { kind: string; amount: number }[];
    mismatch: string | null;
    reported: string[];
};
type IdeaDeal = {
    id: number;
    reference: string | null;
    title: string;
    buyer: string;
    amount: number;
    payout: number;
    status: string;
    reported: string[];
};
interface Props {
    partner: { name: string; manual: boolean; roles: string[]; contractExpiresOn: string | null };
    others: { id: number; name: string }[];
    totals: Record<string, number>;
    statuses: Record<string, string>;
    payments: Payment[];
    ideas: IdeaDeal[];
    kinds: Record<string, string>;
}

const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;
const selectClass = 'border-input bg-background h-9 rounded-md border px-2 text-sm';

function Report({ type, id, kinds, label }: { type: 'escrow_payment' | 'idea_offer'; id: number; kinds: Record<string, string>; label: string }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ subject_type: type, subject_id: id, kind: 'received', reference: '', note: '' });
    if (!open) {
        return (
            <Button size="sm" variant="outline" onClick={() => setOpen(true)}>
                Report a movement
            </Button>
        );
    }

    return (
        <div className="flex flex-wrap items-end gap-2">
            <select
                aria-label={`What happened for ${label}`}
                className={selectClass}
                value={form.data.kind}
                onChange={(e) => form.setData('kind', e.target.value)}
            >
                {Object.entries(kinds).map(([k, l]) => (
                    <option key={k} value={k}>
                        {l}
                    </option>
                ))}
            </select>
            <Input
                className="h-9 max-w-56"
                placeholder="Your transaction reference"
                aria-label="Your transaction reference"
                value={form.data.reference}
                onChange={(e) => form.setData('reference', e.target.value)}
            />
            <Input
                className="h-9 max-w-72"
                placeholder="Note (optional)"
                aria-label="Note"
                value={form.data.note}
                onChange={(e) => form.setData('note', e.target.value)}
            />
            <Button
                size="sm"
                disabled={form.processing}
                onClick={() => form.post(route('investing.partner.report'), { preserveScroll: true, onSuccess: () => setOpen(false) })}
            >
                Send to the platform team
            </Button>
            <InputError message={form.errors.reference} className="w-full" />
        </div>
    );
}

/** S22.3 The partner portal: what the partner holds, what is due, and reports for staff to verify. */
export default function PartnerPortal({ partner, others, totals, statuses, payments, ideas, kinds }: Props) {
    const { flash } = usePage<SharedData>().props;

    return (
        <AppLayout breadcrumbs={[{ title: 'Partner portal', href: '/partner' }]}>
            <Head title="Partner portal" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Partner portal"
                    title={partner.name}
                    description={
                        partner.manual
                            ? 'Payments you hold for Grassroots Enterprise. Report money received, released or refunded; our team verifies every report.'
                            : 'Payments you hold for Grassroots Enterprise. Your API reports movements; this page is read-only.'
                    }
                />
                {others.length > 0 && (
                    <p className="text-sm">
                        Also:{' '}
                        {others.map((o) => (
                            <Link key={o.id} className="text-primary mr-2 underline" href={`/partner?p=${o.id}`}>
                                {o.name}
                            </Link>
                        ))}
                    </p>
                )}
                {flash?.status?.includes(' ') && (
                    <p className="rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-950 dark:bg-emerald-950/40 dark:text-emerald-300">
                        {flash.status}
                    </p>
                )}
                <div className="grid gap-3 sm:grid-cols-4">
                    <StatTile label="In escrow" value={zar(totals.funds_received ?? 0)} />
                    <StatTile label="Release due" value={zar(totals.release_due ?? 0)} />
                    <StatTile label="Partly released" value={zar(totals.partly_released ?? 0)} />
                    <StatTile label="Refund due" value={zar(totals.refund_due ?? 0)} />
                </div>
                {partner.contractExpiresOn && (
                    <p className="text-muted-foreground text-sm">Your contract with Grassroots Enterprise runs until {partner.contractExpiresOn}.</p>
                )}
                <section className="space-y-2">
                    <h2 className="text-lg font-semibold">Investment payments</h2>
                    {payments.length === 0 ? (
                        <EmptyState
                            title="No payments yet"
                            description="Payments appear here when an investor's commitment is countersigned and you are the active escrow partner."
                        />
                    ) : (
                        <ul className="divide-y rounded-xl border">
                            {payments.map((p) => (
                                <li key={p.id} className="space-y-2 p-3 text-sm">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <strong className="flex-1">
                                            {p.reference} · {zar(p.amount)} · {p.investor} → {p.venture}
                                        </strong>
                                        <Badge
                                            variant={
                                                ['release_due', 'refund_due'].includes(p.status) || p.mismatch
                                                    ? 'warning'
                                                    : p.status === 'released'
                                                      ? 'success'
                                                      : 'info'
                                            }
                                        >
                                            {statuses[p.status]}
                                        </Badge>
                                    </div>
                                    <p className="text-muted-foreground text-xs">
                                        Your fee {zar(p.fee)} · opened {p.created}
                                        {p.due.length > 0 && (
                                            <>
                                                {' '}
                                                · due now:{' '}
                                                {p.due.map((d) => `${d.kind === 'refund' ? 'refund' : 'release'} ${zar(d.amount)}`).join(', ')}
                                            </>
                                        )}
                                    </p>
                                    {p.mismatch && <p className="text-destructive text-xs">Our records and yours differ: {p.mismatch}</p>}
                                    {p.reported.length > 0 && <p className="text-xs">Reported, waiting for our team: {p.reported.join(', ')}</p>}
                                    {partner.manual && !['released', 'refunded', 'cancelled', 'setup_failed'].includes(p.status) && (
                                        <Report type="escrow_payment" id={p.id} kinds={kinds} label={p.reference} />
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                {ideas.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="text-lg font-semibold">Idea Bank payments</h2>
                        <ul className="divide-y rounded-xl border">
                            {ideas.map((d) => (
                                <li key={d.id} className="space-y-2 p-3 text-sm">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <strong className="flex-1">
                                            {d.reference} · {d.title} · buyer {d.buyer} pays {zar(d.amount)}
                                        </strong>
                                        <Badge variant="warning">{d.status}</Badge>
                                    </div>
                                    <p className="text-muted-foreground text-xs">Payout to the innovator: {zar(d.payout)}</p>
                                    {d.reported.length > 0 && <p className="text-xs">Reported, waiting for our team: {d.reported.join(', ')}</p>}
                                    {partner.manual && (
                                        <Report
                                            type="idea_offer"
                                            id={d.id}
                                            kinds={{ received: kinds.received, released: kinds.released }}
                                            label={d.reference ?? d.title}
                                        />
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
