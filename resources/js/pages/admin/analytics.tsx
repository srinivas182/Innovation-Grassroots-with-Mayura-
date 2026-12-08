import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';

import { GoalBars, type GoalRow } from '@/components/ops/goal-bars';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Props {
    from: string;
    to: string;
    funnel: { step: string; people: number; percent: number }[];
    engagement: { week: string; activePeople: number; sessionsLogged: number; weeklyUpdates: number; ventureUpdates: number; messages: number }[];
    revenue: { month: string; audience: string; invoices: number; rands: number }[];
    goals: GoalRow[];
}

const fmt = (n: number) => new Intl.NumberFormat('en-ZA').format(n);

function Table({ head, rows }: { head: string[]; rows: (string | number)[][] }) {
    return (
        <div tabIndex={0} role="region" aria-label="Scrollable content" className="overflow-x-auto rounded-xl border">
            <table className="w-full text-left text-sm">
                <thead className="bg-surface text-muted-foreground text-xs">
                    <tr>
                        {head.map((h) => (
                            <th key={h} scope="col" className="p-2">
                                {h}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((r, i) => (
                        <tr key={i} className="border-t">
                            {r.map((c, j) => (
                                <td key={j} className="p-2">
                                    {typeof c === 'number' ? fmt(c) : c}
                                </td>
                            ))}
                        </tr>
                    ))}
                    {rows.length === 0 && (
                        <tr>
                            <td colSpan={head.length} className="text-muted-foreground p-2">
                                Nothing yet.
                            </td>
                        </tr>
                    )}
                </tbody>
            </table>
        </div>
    );
}

/** S8-A2 Funnel, engagement and revenue for the operator, with an Excel export. */
export default function AnalyticsPage({ from, to, funnel, engagement, revenue, goals }: Props) {
    const [range, setRange] = useState({ from, to });
    const query = `from=${range.from}&to=${range.to}`;

    return (
        <AppLayout breadcrumbs={[{ title: 'Analytics', href: '/admin/analytics' }]}>
            <Head title="Analytics" />
            <div className="mx-auto w-full max-w-5xl space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow="Back office"
                    title="Analytics"
                    description="Counts only, never names."
                    actions={
                        <Button asChild variant="outline">
                            <a href={`/admin/analytics/export?${query}`}>
                                <Download className="size-4" /> Excel
                            </a>
                        </Button>
                    }
                />
                <div className="flex flex-wrap items-end gap-2 text-sm">
                    <label className="space-y-1">
                        <span>People who registered from</span>
                        <Input type="date" value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} />
                    </label>
                    <label className="space-y-1">
                        <span>to</span>
                        <Input type="date" value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} />
                    </label>
                    <Button variant="outline" onClick={() => router.get('/admin/analytics', range, { preserveScroll: true })}>
                        Apply
                    </Button>
                </div>
                <section className="space-y-2">
                    <h2 className="font-semibold">Funnel</h2>
                    <Table head={['Step', 'People', '% of registered']} rows={funnel.map((r) => [r.step, r.people, `${r.percent}%`])} />
                </section>
                <section className="space-y-2">
                    <h2 className="font-semibold">Engagement by week</h2>
                    <Table
                        head={['Week starting', 'Active people', 'Sessions logged', 'Team updates', 'Venture updates', 'Messages']}
                        rows={engagement.map((r) => [r.week, r.activePeople, r.sessionsLogged, r.weeklyUpdates, r.ventureUpdates, r.messages])}
                    />
                </section>
                <section className="space-y-2">
                    <h2 className="font-semibold">Revenue by month (paid invoices, incl. VAT)</h2>
                    <Table
                        head={['Month', 'Plan', 'Invoices', 'Rand']}
                        rows={revenue.map((r) => [r.month, r.audience, r.invoices, `R${fmt(r.rands)}`])}
                    />
                </section>
                {goals.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">Platform goals</h2>
                        <GoalBars goals={goals} />
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
