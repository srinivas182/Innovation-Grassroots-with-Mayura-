import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';

import { DemographicGroup, type DemographicGroupData } from '@/components/demographic-group';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

type Counts = { signups: number; courses: number; events: number; points: number };
type Ambassador = { name: string | null; agreed: boolean; month: Counts & { amount: number }; toDate: Counts; paid: number | null };
type Chapter = {
    slug: string;
    name: string;
    enabled: boolean;
    randPerPoint: number;
    cap: number;
    ambassadors: Ambassador[];
    totals: { signups: number; courses: number; events: number };
};
type Run = {
    id: number;
    chapter: string;
    month: string;
    status: string;
    total: number;
    lines: number;
    reference: string | null;
    checkoutUrl: string | null;
    funding: 'escrow' | 'direct' | null;
    declinedReason: string | null;
    approval: string | null;
    payees: { name: string; points: number; amount: number }[];
};

interface SponsoredChallenge {
    slug: string;
    title: string;
    host: string;
    phase: string;
    closes: string;
    prize: string;
    prizeValue: number | null;
    entries: number;
    people: number;
    viaCampus: number;
    byChapter: { chapter: string; people: string }[];
    shortlisted: number;
    winners: string[];
}

export interface SponsorPortalProps {
    sponsor: { slug: string; name: string; isAdmin: boolean };
    others: { slug: string; name: string }[];
    profile: { auto_approve: boolean; finance_email: string; monthly_budget: number | null };
    budget: { budget: number | null; estimate: number; lastMonth: number; month: string };
    chapters: Chapter[];
    challenges?: SponsoredChallenge[];
    impact: DemographicGroupData;
    runs: Run[];
    statuses: Record<string, string>;
    escrow: string | null;
    testPayments: boolean;
}

const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

function Funding({ sponsor, chapter }: { sponsor: string; chapter: Chapter }) {
    const form = useForm({ enabled: chapter.enabled, rand_per_point: chapter.randPerPoint, monthly_cap: chapter.cap });

    return (
        <div className="bg-muted/40 grid items-end gap-3 rounded-xl p-3 text-sm sm:grid-cols-4">
            <label className="flex items-center gap-2 sm:col-span-4">
                <input
                    type="checkbox"
                    className="accent-primary size-4"
                    checked={form.data.enabled}
                    onChange={(e) => form.setData('enabled', e.target.checked)}
                />
                Fund this chapter&apos;s ambassadors
            </label>
            <label className="space-y-1">
                <span>Rand per point</span>
                <Input
                    type="number"
                    step="0.5"
                    min={0}
                    value={form.data.rand_per_point}
                    onChange={(e) => form.setData('rand_per_point', Number(e.target.value))}
                />
                <InputError message={form.errors.rand_per_point} />
            </label>
            <label className="space-y-1">
                <span>Cap per ambassador a month (R)</span>
                <Input type="number" min={0} value={form.data.monthly_cap} onChange={(e) => form.setData('monthly_cap', Number(e.target.value))} />
                <InputError message={form.errors.monthly_cap} />
            </label>
            <Button
                size="sm"
                disabled={form.processing}
                onClick={() => form.put(route('ecosystem.sponsor.chapter', [sponsor, chapter.slug]), { preserveScroll: true })}
            >
                Save funding
            </Button>
        </div>
    );
}

function Profile({ sponsor, profile }: { sponsor: string; profile: SponsorPortalProps['profile'] }) {
    const form = useForm({ ...profile, monthly_budget: profile.monthly_budget ?? ('' as number | '') });

    return (
        <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
            <h2 className="font-semibold">Sponsor profile</h2>
            <label className="flex items-start gap-2">
                <input
                    type="checkbox"
                    className="accent-primary mt-0.5 size-4"
                    checked={form.data.auto_approve}
                    onChange={(e) => form.setData('auto_approve', e.target.checked)}
                />
                <span>
                    Approve monthly runs automatically
                    <span className="text-muted-foreground block text-xs">
                        Off: each run waits for one of your administrators after our team has checked it. On: runs go straight to payment after our
                        check.
                    </span>
                </span>
            </label>
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="space-y-1">
                    <span>Finance email (statements and payment requests)</span>
                    <Input type="email" value={form.data.finance_email} onChange={(e) => form.setData('finance_email', e.target.value)} />
                    <InputError message={form.errors.finance_email} />
                </label>
                <label className="space-y-1">
                    <span>Monthly budget across all chapters (R, optional)</span>
                    <Input
                        type="number"
                        min={0}
                        value={form.data.monthly_budget}
                        onChange={(e) => form.setData('monthly_budget', e.target.value === '' ? '' : Number(e.target.value))}
                    />
                    <InputError message={form.errors.monthly_budget} />
                </label>
            </div>
            <Button
                size="sm"
                disabled={form.processing}
                onClick={() => {
                    form.transform((d) => ({ ...d, monthly_budget: d.monthly_budget === '' ? null : d.monthly_budget }));
                    form.put(route('ecosystem.sponsor.profile', sponsor), { preserveScroll: true });
                }}
            >
                Save profile
            </Button>
        </section>
    );
}

/** S23.3 One monthly run: the sponsor approves or declines it, then pays it into escrow with one payment. */
function RunCard({
    run,
    isAdmin,
    statuses,
    escrow,
    testPayments,
}: {
    run: Run;
    isAdmin: boolean;
    statuses: Record<string, string>;
    escrow: string | null;
    testPayments: boolean;
}) {
    const [declining, setDeclining] = useState(false);
    const decline = useForm({ reason: '' });
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const post = (name: string) => router.post(route(name, run.id), {}, { preserveScroll: true });

    return (
        <li className="space-y-2 p-3">
            <div className="flex flex-wrap items-center gap-2">
                <span className="min-w-40 flex-1 font-medium">
                    {run.month} · {run.chapter}
                </span>
                <span className="tabular-nums">
                    {run.lines} {run.lines === 1 ? 'ambassador' : 'ambassadors'} · {zar(run.total)}
                </span>
                <Badge variant={run.status === 'completed' ? 'success' : run.status === 'sponsor_declined' ? 'danger' : 'warning'}>
                    {statuses[run.status] ?? run.status}
                </Badge>
                <a className="text-primary inline-flex items-center gap-1 underline" href={`/admin/ambassador-payouts/${run.id}/statement.xlsx`}>
                    <Download className="size-3.5" aria-hidden /> Statement
                </a>
            </div>
            {run.approval && <p className="text-muted-foreground text-xs">{run.approval}</p>}
            {run.status === 'sponsor_declined' && run.declinedReason && (
                <p className="text-muted-foreground text-xs">You declined: {run.declinedReason}</p>
            )}
            {run.status === 'awaiting_sponsor' && (
                <div className="bg-muted/40 space-y-2 rounded-lg p-3">
                    <p className="text-xs font-semibold">Checked by our team. To be paid:</p>
                    <ul className="text-xs">
                        {run.payees.map((p) => (
                            <li key={p.name} className="flex justify-between gap-2">
                                <span>{p.name}</span>
                                <span className="tabular-nums">
                                    {p.points} pts · {zar(p.amount)}
                                </span>
                            </li>
                        ))}
                    </ul>
                    {isAdmin ? (
                        <div className="flex flex-wrap gap-2">
                            <Button size="sm" onClick={() => post('ecosystem.sponsor.runs.approve')}>
                                Approve {zar(run.total)}
                            </Button>
                            <Button size="sm" variant="outline" onClick={() => setDeclining(!declining)}>
                                Decline
                            </Button>
                        </div>
                    ) : (
                        <p className="text-muted-foreground text-xs">An administrator of your organisation approves it.</p>
                    )}
                    {declining && (
                        <div className="space-y-2">
                            <Input
                                aria-label="Why you decline"
                                placeholder="Why, so our team can fix it"
                                value={decline.data.reason}
                                onChange={(e) => decline.setData('reason', e.target.value)}
                            />
                            <InputError message={decline.errors.reason} />
                            <Button
                                size="sm"
                                variant="destructive"
                                disabled={decline.processing}
                                onClick={() => decline.post(route('ecosystem.sponsor.runs.decline', run.id), { preserveScroll: true })}
                            >
                                Decline this run
                            </Button>
                        </div>
                    )}
                    <InputError message={errors.run} />
                </div>
            )}
            {run.status === 'awaiting_funds' && (
                <div className="bg-muted/40 space-y-2 rounded-lg p-3 text-sm">
                    <p>
                        Pay <strong>{zar(run.total)}</strong> into escrow with {escrow ?? 'the escrow partner'}, reference{' '}
                        <strong>{run.reference}</strong>. The ambassadors are paid after our team confirms.
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {run.checkoutUrl && (
                            <Button asChild size="sm">
                                <a href={run.checkoutUrl} target="_blank" rel="noreferrer">
                                    Pay into escrow
                                </a>
                            </Button>
                        )}
                        <Button size="sm" variant="outline" onClick={() => post('ecosystem.sponsor.runs.check-payment')}>
                            Check payment
                        </Button>
                        {testPayments && isAdmin && (
                            <Button size="sm" variant="outline" onClick={() => post('ecosystem.sponsor.runs.test-payment')}>
                                Record a test payment (no money moves)
                            </Button>
                        )}
                    </div>
                </div>
            )}
        </li>
    );
}

/** S23.2 The sponsor portal: whom the sponsor supports, what they achieved, the monthly runs and statements. */
export default function SponsorPortal(props: SponsorPortalProps) {
    const { sponsor, others, profile, budget, chapters, impact, runs, challenges = [] } = props;
    const { flash } = usePage<SharedData>().props;
    const totals = chapters.reduce(
        (t, c) => ({ signups: t.signups + c.totals.signups, courses: t.courses + c.totals.courses, events: t.events + c.totals.events }),
        {
            signups: 0,
            courses: 0,
            events: 0,
        },
    );

    return (
        <AppLayout breadcrumbs={[{ title: 'Sponsor portal', href: '/sponsor' }]}>
            <Head title="Sponsor portal" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Sponsor portal"
                    title={sponsor.name}
                    description="The campus ambassadors you fund, what they achieved, and each month's payouts. The money is held by a licensed escrow partner, never by Grassroots Enterprise."
                />
                {others.length > 0 && (
                    <p className="text-sm">
                        Also:{' '}
                        {others.map((o) => (
                            <Link key={o.slug} className="text-primary mr-2 underline" href={`/sponsor?o=${o.slug}`}>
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

                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <StatTile label="Verified sign-ups" value={String(totals.signups)} hint="Brought in by your ambassadors" />
                    <StatTile label="Courses finished" value={String(totals.courses)} />
                    <StatTile label="Events attended" value={String(totals.events)} />
                    <StatTile
                        label={`Estimate for ${budget.month}`}
                        value={zar(budget.estimate)}
                        hint={
                            budget.budget !== null
                                ? `Budget ${zar(budget.budget)} · last month ${zar(budget.lastMonth)}`
                                : `Last month ${zar(budget.lastMonth)}`
                        }
                        trend={budget.budget !== null && budget.estimate > budget.budget ? 'down' : 'neutral'}
                    />
                </div>

                {challenges.length > 0 && (
                    <section className="space-y-3" aria-labelledby="sponsored-challenges">
                        <h2 id="sponsored-challenges" className="text-lg font-semibold">
                            Challenges you sponsor
                        </h2>
                        {challenges.map((c) => (
                            <article key={c.slug} className="space-y-3 rounded-xl border-2 border-[#F7B32B]/60 bg-[#FFF4DA] p-4 dark:bg-amber-950/20">
                                <div className="flex flex-wrap items-baseline gap-2">
                                    <Link href={`/challenges/${c.slug}`} className="flex-1 font-semibold underline">
                                        {c.title}
                                    </Link>
                                    <span className="rounded-full bg-white px-2.5 py-0.5 text-xs font-medium dark:bg-slate-900">{c.phase}</span>
                                </div>
                                <p className="text-muted-foreground text-xs">
                                    Run by {c.host} · prize: {c.prize} · closes {c.closes}
                                </p>
                                <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    {[
                                        ['Entries', c.entries],
                                        ['People reached', c.people],
                                        ['Through campus ambassadors', c.viaCampus],
                                        ['Shortlisted', c.shortlisted],
                                    ].map(([label, value]) => (
                                        <div key={label} className="rounded-lg bg-white p-3 dark:bg-slate-900">
                                            <p className="text-muted-foreground text-xs">{label}</p>
                                            <p className="font-display text-2xl font-semibold tabular-nums">{value}</p>
                                        </div>
                                    ))}
                                </div>
                                {c.byChapter.length > 0 && (
                                    <p className="text-sm">By campus: {c.byChapter.map((b) => `${b.chapter} (${b.people})`).join(' · ')}</p>
                                )}
                                {c.winners.length > 0 && <p className="text-sm font-medium">Winners: {c.winners.join(', ')}</p>}
                                <p className="text-muted-foreground text-xs">
                                    Totals only. You never see entrants’ names, contact details or demographics.
                                </p>
                            </article>
                        ))}
                    </section>
                )}

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Chapters you fund</h2>
                    {chapters.length === 0 ? (
                        <EmptyState
                            title="No chapters yet"
                            description="Our team links your organisation to the campus chapters you fund. Ask us to add one."
                        />
                    ) : (
                        chapters.map((c) => (
                            <article key={c.slug} className="bg-card space-y-3 rounded-xl border p-4">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h3 className="flex-1 font-semibold">{c.name}</h3>
                                    <Badge variant={c.enabled ? 'success' : 'secondary'}>{c.enabled ? 'Funded' : 'Funding off'}</Badge>
                                    <span className="text-muted-foreground text-sm">
                                        R{c.randPerPoint} a point, up to R{c.cap} an ambassador a month
                                    </span>
                                </div>
                                {sponsor.isAdmin && <Funding sponsor={sponsor.slug} chapter={c} />}
                                {c.ambassadors.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">No ambassadors yet.</p>
                                ) : (
                                    <div className="overflow-x-auto" tabIndex={0} role="region" aria-label={`Ambassadors at ${c.name}`}>
                                        <table className="w-full min-w-[560px] text-sm">
                                            <caption className="sr-only">Ambassadors at {c.name}</caption>
                                            <thead className="text-muted-foreground text-left text-xs">
                                                <tr>
                                                    <th scope="col" className="py-2 pr-2 font-medium">
                                                        Ambassador
                                                    </th>
                                                    <th scope="col" className="px-2 py-2 text-right font-medium">
                                                        This month
                                                    </th>
                                                    <th scope="col" className="px-2 py-2 text-right font-medium">
                                                        Estimate
                                                    </th>
                                                    <th scope="col" className="px-2 py-2 text-right font-medium">
                                                        Sign-ups to date
                                                    </th>
                                                    <th scope="col" className="py-2 pl-2 text-right font-medium">
                                                        Paid to date
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {c.ambassadors.map((a, i) => (
                                                    <tr key={a.name ?? `hidden-${i}`}>
                                                        <td className="py-2 pr-2">
                                                            {a.name ?? <span className="text-muted-foreground">Not shared yet</span>}
                                                        </td>
                                                        <td className="px-2 py-2 text-right tabular-nums">{a.month.points} pts</td>
                                                        <td className="px-2 py-2 text-right tabular-nums">{zar(a.month.amount)}</td>
                                                        <td className="px-2 py-2 text-right tabular-nums">{a.toDate.signups}</td>
                                                        <td className="py-2 pl-2 text-right tabular-nums">{a.paid === null ? '–' : zar(a.paid)}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                                <p className="text-muted-foreground text-xs">
                                    Names appear for ambassadors who agreed to share them with you. Only verified sign-ups, finished courses and event
                                    attendance count.
                                </p>
                            </article>
                        ))
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Monthly runs</h2>
                    {runs.length === 0 ? (
                        <p className="text-muted-foreground text-sm">The first run is prepared on the 1st of next month.</p>
                    ) : (
                        <ul className="bg-card divide-y rounded-xl border text-sm">
                            {runs.map((r) => (
                                <RunCard
                                    key={r.id}
                                    run={r}
                                    isAdmin={sponsor.isAdmin}
                                    statuses={props.statuses}
                                    escrow={props.escrow}
                                    testPayments={props.testPayments}
                                />
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-2">
                    <DemographicGroup group={impact} />
                    <p className="text-muted-foreground text-xs">
                        Totals only, from the optional questions people chose to answer. Groups smaller than 5 are shown as &quot;under 5&quot;.
                    </p>
                </section>

                {sponsor.isAdmin && <Profile sponsor={sponsor.slug} profile={profile} />}
            </div>
        </AppLayout>
    );
}
