import { Head, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { PlanVsActual, UpdateList, type PlanRow, type UpdateRow } from '@/components/investing/update-list';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import { Textarea } from '@/components/ui/textarea';
import { VentureTabs } from '@/components/ventures/venture-tabs';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { router } from '@inertiajs/react';

type Metric = 'revenue' | 'customers' | 'jobs';

interface Props {
    venture: { slug: string; name: string };
    funded: boolean;
    period?: { value: string; label: string; due: string; owed: boolean };
    current?: { revenue: number; customers: number; jobs: number; cash: number; highlights: string; asks: string | null } | null;
    streak?: number;
    history?: UpdateRow[];
    plan?: ({ period: string; label: string } & Record<Metric, number | null>)[];
    planVsActual?: PlanRow[];
    metrics?: Record<Metric, string>;
}

/** S7-C1 Founders: the monthly update (due by the 10th), the plan after funding, and plan against actual (FO-13, FO-15). */
export default function FounderUpdates(props: Props) {
    const { venture } = props;
    const { flash } = usePage<SharedData>().props;

    return (
        <AppLayout breadcrumbs={[{ title: `${venture.name}: monthly updates`, href: `/ventures/${venture.slug}/updates` }]}>
            <Head title="Monthly updates" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <VentureTabs slug={venture.slug} current="updates" />
                <Funded {...props} flash={flash?.status ?? undefined} />
            </div>
        </AppLayout>
    );
}

function Funded({
    venture,
    funded,
    period,
    current,
    streak = 0,
    history = [],
    plan = [],
    planVsActual = [],
    metrics,
    flash,
}: Props & { flash?: string }) {
    const form = useForm({
        period: period?.value ?? '',
        revenue: String(current?.revenue ?? ''),
        customers: String(current?.customers ?? ''),
        jobs: String(current?.jobs ?? ''),
        cash: String(current?.cash ?? ''),
        highlights: current?.highlights ?? '',
        asks: current?.asks ?? '',
    });
    const [rows, setRows] = useState(plan);
    const labels = metrics ?? { revenue: 'Revenue (R)', customers: 'Customers', jobs: 'Jobs' };

    const savePlan = () =>
        router.put(
            route('investing.updates.plan', venture.slug),
            {
                plan: rows.flatMap((r) =>
                    (['revenue', 'customers', 'jobs'] as Metric[]).map((m) => ({
                        period: r.period,
                        metric: m,
                        target: r[m] === null || Number.isNaN(r[m]) ? null : r[m],
                    })),
                ),
            },
            { preserveScroll: true },
        );

    return (
        <>
            <PageHeader
                eyebrow={funded ? 'After funding' : 'Before funding (optional)'}
                title="Monthly updates"
                description={
                    funded
                        ? `Your investors and mentor read these. The ${period?.label} update is due by ${period?.due}.`
                        : 'Optional until your round closes: investors and your mentor see your traction month by month. After funding, an update is due by the 10th of each month.'
                }
            />
            <div className="grid gap-3 sm:grid-cols-3">
                <StatTile label="On-time streak" value={`${streak} month${streak === 1 ? '' : 's'}`} hint="Months in a row sent by the 10th" />
                <StatTile label="Updates sent" value={`${history.length}`} />
                <StatTile label="Behind plan" value={`${planVsActual.filter((r) => r.behind).length}`} hint="More than 25% behind" />
            </div>
            {period?.owed && (
                <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">{current ? `Edit the ${period.label} update` : `Send the ${period.label} update`}</h2>
                    {flash === 'update-sent' && <p className="text-green-700 dark:text-green-300">Sent. Your investors and mentor have it.</p>}
                    <div className="grid gap-3 sm:grid-cols-4">
                        {(
                            [
                                ['revenue', 'Revenue (R)'],
                                ['customers', 'Customers'],
                                ['jobs', 'Jobs'],
                                ['cash', 'Cash in the bank (R)'],
                            ] as const
                        ).map(([key, label]) => (
                            <label key={key} className="space-y-1">
                                <span>{label}</span>
                                <Input type="number" value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} />
                                <InputError message={form.errors[key]} />
                            </label>
                        ))}
                    </div>
                    <label className="block space-y-1">
                        <span>Highlights: what went well, what did not</span>
                        <Textarea rows={4} value={form.data.highlights} onChange={(e) => form.setData('highlights', e.target.value)} />
                        <InputError message={form.errors.highlights} />
                    </label>
                    <label className="block space-y-1">
                        <span>Asks: how investors and your mentor can help (optional)</span>
                        <Textarea rows={2} value={form.data.asks} onChange={(e) => form.setData('asks', e.target.value)} />
                    </label>
                    <InputError message={form.errors.period} />
                    <Button
                        disabled={form.processing}
                        onClick={() => form.post(route('investing.updates.store', venture.slug), { preserveScroll: true })}
                    >
                        {current ? 'Save changes' : 'Send the update'}
                    </Button>
                </section>
            )}
            {funded && (
                <>
                    <section className="space-y-2">
                        <h2 className="font-semibold">Plan against actual</h2>
                        <PlanVsActual rows={planVsActual} metrics={labels} />
                    </section>
                    <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">Your plan for the first 12 months</h2>
                        <p className="text-muted-foreground">
                            Monthly targets. If an actual result is more than 25% behind, your investors and mentor are told so they can help.
                        </p>
                        <div tabIndex={0} role="region" aria-label="Scrollable content" className="overflow-x-auto">
                            <table className="w-full text-left">
                                <thead className="text-muted-foreground text-xs">
                                    <tr>
                                        <th className="p-1">Month</th>
                                        {(['revenue', 'customers', 'jobs'] as Metric[]).map((m) => (
                                            <th key={m} className="p-1">
                                                {labels[m]}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((r, i) => (
                                        <tr key={r.period}>
                                            <td className="p-1 whitespace-nowrap">{r.label}</td>
                                            {(['revenue', 'customers', 'jobs'] as Metric[]).map((m) => (
                                                <td key={m} className="p-1">
                                                    <Input
                                                        type="number"
                                                        min={0}
                                                        aria-label={`${labels[m]} ${r.label}`}
                                                        value={r[m] ?? ''}
                                                        onChange={(e) =>
                                                            setRows(
                                                                rows.map((row, j) =>
                                                                    j === i
                                                                        ? { ...row, [m]: e.target.value === '' ? null : Number(e.target.value) }
                                                                        : row,
                                                                ),
                                                            )
                                                        }
                                                    />
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        {flash === 'plan-saved' && <p className="text-green-700 dark:text-green-300">Plan saved.</p>}
                        <Button variant="outline" onClick={savePlan}>
                            Save the plan
                        </Button>
                    </section>
                </>
            )}
            <section className="space-y-2">
                <h2 className="font-semibold">Updates you sent</h2>
                <UpdateList updates={history} />
            </section>
        </>
    );
}
