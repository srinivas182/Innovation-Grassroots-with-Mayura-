import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/lib/money';

interface Deal {
    id: number;
    idea: string;
    innovator: string;
    buyer: string;
    deal: string;
    amount: number;
    commission: number;
    reference: string | null;
    status: 'concluded' | 'transferred';
    received: string | null;
    released: string | null;
    note: string | null;
    partnerReport: { kind: string; reference: string; note: string | null; at: string } | null;
}

interface Props {
    deals: Deal[];
    negotiations: {
        id: number;
        idea: string;
        innovator: string;
        buyer: string;
        deal: string;
        amount: number;
        status: string;
        updated: string | null;
    }[];
    ndas: { idea: string; buyer: string; signed: string | null; document: number | null }[];
    settings: { commission_percent: number; guidance: Record<string, [number, number]> };
    levels: Record<string, string>;
    isAdmin: boolean;
}

function Act({ deal }: { deal: Deal }) {
    const action = deal.status === 'concluded' ? 'received' : 'released';
    const form = useForm({ action, note: '' });
    if (deal.status === 'transferred' && (deal.released || deal.amount === 0)) {
        return null;
    }
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('ventures.admin.idea-deals.act', deal.id), { preserveScroll: true });
    };
    return (
        <form onSubmit={submit} className="flex flex-wrap items-start gap-2">
            <div className="min-w-56 flex-1">
                <Input
                    aria-label="Note"
                    placeholder="Escrow partner's reference"
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                />
                <InputError message={form.errors.note} />
            </div>
            <Button size="sm" type="submit" disabled={form.processing}>
                {action === 'received' ? 'Funds received: transfer the idea' : 'Released to the innovator'}
            </Button>
        </form>
    );
}

/** S19.4 Idea deals paid through escrow, and the commission and guidance prices. */
export default function IdeaDeals({ deals, negotiations, ndas, settings, levels, isAdmin }: Props) {
    const zar = useMoney();
    const form = useForm({ commission_percent: settings.commission_percent, guidance: settings.guidance });
    const save: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('ventures.admin.idea-deals.settings'), { preserveScroll: true });
    };
    return (
        <AppLayout breadcrumbs={[{ title: 'Idea deals', href: '/admin/idea-deals' }]}>
            <Head title="Idea deals" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Idea deals"
                    description="Signed idea sales and licences. Mark the funds received only when the escrow partner confirms them: that transfers the idea to the buyer."
                />
                <section className="space-y-2">
                    <h2 className="font-semibold">Open negotiations</h2>
                    {negotiations.length === 0 ? (
                        <p className="text-muted-foreground text-sm">No offers being negotiated.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {negotiations.map((n) => (
                                <li key={n.id} className="flex flex-wrap items-center gap-2 p-3">
                                    <Link href={`/idea-offers/${n.id}`} className="flex-1 font-medium underline">
                                        {n.idea}
                                    </Link>
                                    <span className="text-muted-foreground text-xs">
                                        {n.buyer} → {n.innovator} · {n.deal} · {zar(n.amount)} · {n.status} · {n.updated}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                <section className="space-y-2">
                    <h2 className="font-semibold">NDAs</h2>
                    {ndas.length === 0 ? (
                        <p className="text-muted-foreground text-sm">No NDAs yet.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {ndas.map((n, i) => (
                                <li key={i} className="flex flex-wrap items-center gap-2 p-3">
                                    <span className="flex-1">
                                        {n.buyer} · {n.idea}
                                    </span>
                                    <span className="text-muted-foreground text-xs">{n.signed ? `Signed ${n.signed}` : 'Waiting for signature'}</span>
                                    {n.document && (
                                        <Link href={`/documents/legal/${n.document}`} className="text-primary text-xs underline">
                                            Open
                                        </Link>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                <h2 className="font-semibold">Signed deals</h2>
                <ul className="divide-y rounded-xl border">
                    {deals.length === 0 && <li className="text-muted-foreground p-4 text-sm">No signed deals yet.</li>}
                    {deals.map((d) => (
                        <li key={d.id} className="space-y-2 p-3 text-sm">
                            <p className="font-medium">
                                {d.idea}: {d.innovator} → {d.buyer} · {d.deal} · {zar(d.amount)} + {zar(d.commission)} commission{' '}
                                <Badge variant={d.status === 'transferred' ? 'success' : 'warning'}>
                                    {d.status === 'transferred' ? 'Transferred' : 'Waiting for funds'}
                                </Badge>
                            </p>
                            <p className="text-muted-foreground text-xs">
                                Reference {d.reference}
                                {d.received && ` · funds received ${d.received}`}
                                {d.released && ` · released ${d.released}`}
                                {d.note && ` · ${d.note}`}
                            </p>
                            {d.partnerReport && (
                                <p className="rounded-md bg-sky-50 p-2 text-xs text-sky-900 dark:bg-sky-950 dark:text-sky-100">
                                    Escrow partner reported {d.partnerReport.kind.toLowerCase()} ({d.partnerReport.at}), their reference{' '}
                                    {d.partnerReport.reference}. Check it, then record it below.
                                </p>
                            )}
                            <Act deal={d} />
                        </li>
                    ))}
                </ul>
                {isAdmin && (
                    <form onSubmit={save} className="bg-card grid gap-3 rounded-xl border p-4 sm:grid-cols-4">
                        <h2 className="font-semibold sm:col-span-4">Commission and guidance prices</h2>
                        <div className="grid gap-1.5">
                            <Label htmlFor="commission">Commission (%), paid by the buyer</Label>
                            <Input
                                id="commission"
                                type="number"
                                step="0.5"
                                value={form.data.commission_percent}
                                onChange={(e) => form.setData('commission_percent', Number(e.target.value))}
                            />
                        </div>
                        {Object.entries(levels).map(([key, label]) => (
                            <div key={key} className="grid gap-1.5">
                                <Label>{label} (R from, to)</Label>
                                <div className="flex gap-1">
                                    {[0, 1].map((i) => (
                                        <Input
                                            key={i}
                                            aria-label={`${label} ${i === 0 ? 'from' : 'to'}`}
                                            type="number"
                                            value={form.data.guidance[key]?.[i] ?? 0}
                                            onChange={(e) => {
                                                const next = [...(form.data.guidance[key] ?? [0, 0])] as [number, number];
                                                next[i] = Number(e.target.value);
                                                form.setData('guidance', { ...form.data.guidance, [key]: next });
                                            }}
                                        />
                                    ))}
                                </div>
                            </div>
                        ))}
                        <div className="sm:col-span-4">
                            <Button type="submit" disabled={form.processing}>
                                Save
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
