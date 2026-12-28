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
    market: MarketSettings;
    prototypes: { id: number; slug: string; title: string; seller: string; proof: string }[];
    fees: { id: number; fee: string; who: string; idea: string | null; amount: number; status: string; reason: string | null; on: string }[];
    listed: { id: number; title: string; featuredUntil: string | null }[];
}

type MarketSettings = {
    fees_on: boolean;
    listing_idea: number;
    listing_prototype: number;
    unlock: number;
    featured_7: number;
    featured_30: number;
    featured_max: number;
    cover_first_listing: boolean;
    cover_youth: boolean;
    cover_certified: boolean;
};

/** S55 Idea marketplace: fees on or off, amounts (in cents), and what Grassroots Enterprise covers. */
function MarketSettingsForm({ market }: { market: MarketSettings }) {
    const form = useForm<MarketSettings>(market);
    const money: [keyof MarketSettings, string][] = [
        ['listing_idea', 'Listing an idea'],
        ['listing_prototype', 'Listing a prototype'],
        ['unlock', 'One extra unlock'],
        ['featured_7', 'Featured, 7 days'],
        ['featured_30', 'Featured, 30 days'],
    ];
    const covers: [keyof MarketSettings, string][] = [
        ['cover_first_listing', "A seller's first listing"],
        ['cover_youth', 'Sellers aged 35 and under'],
        ['cover_certified', 'Venture Builder certified sellers'],
    ];
    return (
        <form
            className="bg-card space-y-4 rounded-xl border p-4 text-sm"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('ventures.admin.idea-deals.market'), { preserveScroll: true });
            }}
        >
            <h2 className="font-semibold">Idea Bank fees</h2>
            <label className="flex items-center gap-2 font-medium">
                <input type="checkbox" checked={form.data.fees_on} onChange={(e) => form.setData('fees_on', e.target.checked)} />
                Charge fees (when off, every fee shows as covered by Grassroots Enterprise)
            </label>
            <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                {money.map(([k, l]) => (
                    <label key={k} className="space-y-1">
                        <span>{l} (R)</span>
                        <Input
                            inputMode="decimal"
                            value={String(Number(form.data[k]) / 100)}
                            onChange={(e) => form.setData(k, Math.round(Number(e.target.value || 0) * 100) as never)}
                        />
                    </label>
                ))}
                <label className="space-y-1">
                    <span>Featured spots per category</span>
                    <Input
                        type="number"
                        min={1}
                        max={10}
                        value={form.data.featured_max}
                        onChange={(e) => form.setData('featured_max', Number(e.target.value))}
                    />
                </label>
            </div>
            <fieldset className="space-y-1">
                <legend className="font-medium">Grassroots Enterprise covers the listing fee for</legend>
                {covers.map(([k, l]) => (
                    <label key={k} className="flex items-center gap-2">
                        <input type="checkbox" checked={Boolean(form.data[k])} onChange={(e) => form.setData(k, e.target.checked as never)} />
                        {l}
                    </label>
                ))}
            </fieldset>
            <Button type="submit" disabled={form.processing}>
                Save fees
            </Button>
        </form>
    );
}

function IdeaAction({
    id,
    action,
    children,
    variant = 'outline',
}: {
    id: number;
    action: string;
    children: string;
    variant?: 'outline' | 'ghost' | 'default';
}) {
    const form = useForm({ action, note: '' });
    return (
        <Button
            size="sm"
            variant={variant}
            disabled={form.processing}
            onClick={() => form.post(route('ventures.admin.idea-deals.idea', id), { preserveScroll: true })}
        >
            {children}
        </Button>
    );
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
export default function IdeaDeals({ deals, negotiations, ndas, settings, levels, isAdmin, market, prototypes, fees, listed }: Props) {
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
                <section className="space-y-2">
                    <h2 className="font-semibold">Prototypes waiting for a check ({prototypes.length})</h2>
                    {prototypes.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Nothing waiting.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {prototypes.map((p) => (
                                <li key={p.id} className="flex flex-wrap items-center gap-2 p-3">
                                    <span className="flex-1">
                                        <span className="font-medium">{p.title}</span> · {p.seller}
                                    </span>
                                    <a href={p.proof} className="underline" target="_blank" rel="noopener noreferrer">
                                        Open the proof
                                    </a>
                                    <IdeaAction id={p.id} action="verify" variant="default">
                                        Checked
                                    </IdeaAction>
                                    <IdeaAction id={p.id} action="reject">
                                        Ask for better proof
                                    </IdeaAction>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                <section className="space-y-2">
                    <h2 className="font-semibold">Feature an idea for free</h2>
                    <ul className="divide-y rounded-xl border text-sm">
                        {listed.map((i) => (
                            <li key={i.id} className="flex flex-wrap items-center gap-2 p-3">
                                <span className="flex-1">{i.title}</span>
                                {i.featuredUntil ? (
                                    <>
                                        <span className="text-xs">Featured until {i.featuredUntil}</span>
                                        <IdeaAction id={i.id} action="unfeature" variant="ghost">
                                            Stop
                                        </IdeaAction>
                                    </>
                                ) : (
                                    <IdeaAction id={i.id} action="feature">
                                        Feature 30 days
                                    </IdeaAction>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
                <section className="space-y-2">
                    <h2 className="font-semibold">Idea Bank fees, newest first</h2>
                    {fees.length === 0 ? (
                        <p className="text-muted-foreground text-sm">No fees yet.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {fees.map((f) => (
                                <li key={f.id} className="flex flex-wrap gap-2 p-3">
                                    <span className="flex-1">
                                        {f.fee}
                                        {f.idea && ` · ${f.idea}`} · {f.who}
                                    </span>
                                    <span>R{f.amount}</span>
                                    <span className="text-muted-foreground text-xs">
                                        {f.status}
                                        {f.reason && `: ${f.reason}`} · {f.on}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                {isAdmin && <MarketSettingsForm market={market} />}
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
