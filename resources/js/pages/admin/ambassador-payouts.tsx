import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

type Line = {
    id: number;
    name: string;
    signups: number;
    courses: number;
    events: number;
    points: number;
    amount: number;
    capped: boolean;
    method: string;
    status: string;
    statusLabel: string;
    reference: string | null;
    note: string | null;
    bank: string | null;
};
interface Props {
    balances: { chapter: string; name: string; thisMonth: number; lastMonth: number }[];
    runs: { id: number; chapter: string; month: string; status: string; statusLabel: string; total: number; sponsor: string | null }[];
    escrow: string | null;
    run: {
        id: number;
        chapter: string;
        month: string;
        status: string;
        total: number;
        sponsor: string | null;
        rate: number;
        cap: number;
        statusLabel: string;
        linked: boolean;
        funding: 'escrow' | 'direct' | null;
        escrowReference: string | null;
        declinedReason: string | null;
        approvedBySponsor: string | null;
        fundedAt: string | null;
        lines: Line[];
    } | null;
    chapters: { slug: string; name: string }[];
    isAdmin: boolean;
    links: { slug: string; name: string; sponsor: string | null; sponsorName: string | null; enabled: boolean }[];
    sponsorOptions: { slug: string; name: string }[];
}

/** S23.2 Which sponsor organisation funds each chapter; its administrators then set the funding in the sponsor portal. */
function SponsorLinks({ links, options }: { links: Props['links']; options: Props['sponsorOptions'] }) {
    const [choice, setChoice] = useState<Record<string, string>>(Object.fromEntries(links.map((l) => [l.slug, l.sponsor ?? ''])));

    return (
        <section className="space-y-3 rounded-xl border p-4">
            <h2 className="text-lg font-semibold">Sponsors</h2>
            <p className="text-muted-foreground text-sm">
                Link a verified organisation (for example a government department) to a chapter. Its staff then see the ambassadors in the sponsor
                portal, set the rate and cap, and approve each run.
            </p>
            <ul className="divide-y rounded-lg border text-sm">
                {links.map((l) => (
                    <li key={l.slug} className="flex flex-wrap items-center gap-2 p-3">
                        <span className="min-w-40 flex-1 font-medium">{l.name}</span>
                        <select
                            aria-label={`Sponsor of ${l.name}`}
                            className={selectClass + ' max-w-full'}
                            value={choice[l.slug] ?? ''}
                            onChange={(e) => setChoice({ ...choice, [l.slug]: e.target.value })}
                        >
                            <option value="">No sponsor organisation{l.sponsorName && !l.sponsor ? ` (named: ${l.sponsorName})` : ''}</option>
                            {options.map((o) => (
                                <option key={o.slug} value={o.slug}>
                                    {o.name}
                                </option>
                            ))}
                        </select>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={(choice[l.slug] ?? '') === (l.sponsor ?? '')}
                            onClick={() =>
                                router.post(
                                    route('ecosystem.admin.ambassador-sponsors'),
                                    { chapter: l.slug, sponsor: choice[l.slug] || null },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Save
                        </Button>
                    </li>
                ))}
            </ul>
        </section>
    );
}

const selectClass = 'border-input bg-background h-11 rounded-md border px-3 text-sm';

function Paid({ line }: { line: Line }) {
    const [reference, setReference] = useState('');
    const { errors } = usePage<{ errors: Record<string, string> }>().props;

    return (
        <div className="flex flex-wrap items-center gap-2">
            <Input
                className="h-9 max-w-56"
                placeholder="Sponsor's EFT reference"
                aria-label={`EFT reference for ${line.name}`}
                value={reference}
                onChange={(e) => setReference(e.target.value)}
            />
            <Button
                size="sm"
                variant="outline"
                onClick={() => router.post(route('ecosystem.admin.ambassador-payouts.paid', line.id), { reference }, { preserveScroll: true })}
            >
                Mark paid
            </Button>
            <InputError message={errors.reference} />
        </div>
    );
}

/** S22.4 Monthly ambassador payout runs: check each line, hold any doubtful one, approve to send. */
export default function AmbassadorPayouts({ balances, runs, run, chapters, isAdmin, links, sponsorOptions, escrow }: Props) {
    const { flash, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const build = useForm({ organisation: chapters[0]?.slug ?? '', month: '' });

    return (
        <AppLayout breadcrumbs={[{ title: 'Ambassador payouts', href: '/admin/ambassador-payouts' }]}>
            <Head title="Ambassador payouts" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Money"
                    title="Ambassador payouts"
                    description="Runs are drafted on the 1st for last month, from verified actions only. Sponsors fund them; the platform never holds the money."
                />
                {flash?.status?.includes(' ') && <p className="rounded-lg border p-3 text-sm">{flash.status}</p>}
                {balances.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">Ambassador points</h2>
                        <div tabIndex={0} role="region" aria-label="Ambassador points" className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left text-xs">
                                    <tr>
                                        <th className="p-2">Ambassador</th>
                                        <th className="p-2">Chapter</th>
                                        <th className="p-2 text-right">This month so far</th>
                                        <th className="p-2 text-right">Last month</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {balances.map((b, i) => (
                                        <tr key={i} className="border-t">
                                            <td className="p-2">{b.name}</td>
                                            <td className="p-2">{b.chapter}</td>
                                            <td className="p-2 text-right tabular-nums">{b.thisMonth} pts</td>
                                            <td className="p-2 text-right tabular-nums">{b.lastMonth} pts</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}
                {run && (
                    <section className="space-y-3 rounded-xl border p-4">
                        <div className="flex flex-wrap items-center gap-2">
                            <h2 className="flex-1 text-lg font-semibold">
                                {run.chapter}: {run.month}
                            </h2>
                            <Badge variant={run.status === 'completed' ? 'success' : 'warning'}>{run.statusLabel}</Badge>
                            <Button asChild size="sm" variant="outline">
                                <a href={`/admin/ambassador-payouts/${run.id}/statement.xlsx`}>
                                    <Download className="size-4" /> Statement
                                </a>
                            </Button>
                        </div>
                        <p className="text-muted-foreground text-sm">
                            Funded by {run.sponsor ?? 'the chapter'} · R{run.rate} per point · cap R{run.cap} · total R{run.total}
                        </p>
                        <ul className="divide-y rounded-lg border text-sm">
                            {run.lines.length === 0 && <li className="text-muted-foreground p-3">No ambassador earned points this month.</li>}
                            {run.lines.map((l) => (
                                <li key={l.id} className="space-y-2 p-3">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <strong className="flex-1">{l.name}</strong>
                                        <span className="text-muted-foreground text-xs">
                                            {l.signups} sign-ups · {l.courses} courses · {l.events} events · {l.points} pts
                                        </span>
                                        <span className="font-semibold">
                                            R{l.amount}
                                            {l.capped && ' (capped)'}
                                        </span>
                                        <Badge
                                            variant={['sent', 'paid'].includes(l.status) ? 'success' : l.status === 'failed' ? 'warning' : 'neutral'}
                                        >
                                            {l.statusLabel}
                                        </Badge>
                                    </div>
                                    <p className="text-muted-foreground text-xs">
                                        {l.method}
                                        {l.bank && ` · ${l.bank}`}
                                        {l.reference && ` · ref ${l.reference}`}
                                        {l.note && ` · ${l.note}`}
                                    </p>
                                    {run.status === 'draft' && ['pending', 'held'].includes(l.status) && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                router.post(route('ecosystem.admin.ambassador-payouts.hold', l.id), {}, { preserveScroll: true })
                                            }
                                        >
                                            {l.status === 'held' ? 'Release the hold' : 'Hold this line'}
                                        </Button>
                                    )}
                                    {isAdmin && ['awaiting_eft', 'failed'].includes(l.status) && <Paid line={l} />}
                                </li>
                            ))}
                        </ul>
                        {run.linked && (
                            <ol className="text-muted-foreground list-inside list-decimal space-y-0.5 text-xs">
                                <li>Our team checks the lines{run.status !== 'draft' && ' ✓'}</li>
                                <li>The sponsor approves{run.approvedBySponsor && ` ✓ ${run.approvedBySponsor}`}</li>
                                {run.funding !== 'direct' && (
                                    <>
                                        <li>
                                            The sponsor pays the run into escrow ({escrow ?? 'no escrow partner switched on'}
                                            {run.escrowReference && `, reference ${run.escrowReference}`}){run.fundedAt && ` ✓ ${run.fundedAt}`}
                                        </li>
                                        <li>Our team releases it to the ambassadors{run.status === 'completed' && ' ✓'}</li>
                                    </>
                                )}
                            </ol>
                        )}
                        {run.declinedReason && run.status === 'sponsor_declined' && (
                            <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:bg-amber-950/40 dark:text-amber-300">
                                The sponsor declined: {run.declinedReason}
                            </p>
                        )}
                        {isAdmin && run.status === 'draft' && (
                            <Button
                                onClick={() => router.post(route('ecosystem.admin.ambassador-payouts.approve', run.id), {}, { preserveScroll: true })}
                            >
                                {run.linked ? 'Checked: send to the sponsor' : 'Approve and send'}
                            </Button>
                        )}
                        {isAdmin && run.status === 'funded' && (
                            <Button
                                onClick={() => router.post(route('ecosystem.admin.ambassador-payouts.release', run.id), {}, { preserveScroll: true })}
                            >
                                Release R{run.total} to the ambassadors
                            </Button>
                        )}
                        {isAdmin && run.status === 'sponsor_declined' && (
                            <Button
                                variant="outline"
                                onClick={() => router.post(route('ecosystem.admin.ambassador-payouts.reopen', run.id), {}, { preserveScroll: true })}
                            >
                                Reopen as a draft
                            </Button>
                        )}
                        <InputError message={errors.run} />
                    </section>
                )}
                <section className="space-y-2">
                    <h2 className="text-lg font-semibold">Runs</h2>
                    {runs.length === 0 ? (
                        <EmptyState
                            title="No payout runs yet"
                            description="Chapters switch rewards on from their chapter page; runs are drafted on the 1st of each month."
                        />
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {runs.map((r) => (
                                <li key={r.id}>
                                    <Link
                                        href={`/admin/ambassador-payouts?run=${r.id}`}
                                        preserveScroll
                                        className="hover:bg-muted/50 flex flex-wrap items-center gap-2 p-3"
                                    >
                                        <span className="flex-1 font-medium">
                                            {r.chapter}: {r.month}
                                        </span>
                                        <span>R{r.total}</span>
                                        <Badge variant={r.status === 'completed' ? 'success' : 'warning'}>{r.statusLabel}</Badge>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                {isAdmin && chapters.length > 0 && (
                    <section className="flex flex-wrap items-end gap-2 rounded-xl border border-dashed p-4 text-sm">
                        <label className="space-y-1">
                            <span className="block">Chapter</span>
                            <select
                                className={selectClass}
                                value={build.data.organisation}
                                onChange={(e) => build.setData('organisation', e.target.value)}
                            >
                                {chapters.map((c) => (
                                    <option key={c.slug} value={c.slug}>
                                        {c.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="space-y-1">
                            <span className="block">Month</span>
                            <Input type="month" value={build.data.month} onChange={(e) => build.setData('month', e.target.value)} />
                        </label>
                        <Button
                            variant="outline"
                            disabled={!build.data.month}
                            onClick={() => build.post(route('ecosystem.admin.ambassador-payouts.build'))}
                        >
                            Draft a run now
                        </Button>
                        <InputError message={build.errors.month ?? errors.month} className="w-full" />
                    </section>
                )}
                {isAdmin && links.length > 0 && <SponsorLinks links={links} options={sponsorOptions} />}
            </div>
        </AppLayout>
    );
}
