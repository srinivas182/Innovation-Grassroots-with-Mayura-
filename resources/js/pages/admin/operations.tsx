import { DashboardBriefing, type Briefing } from '@/components/ai/dashboard-briefing';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ShieldAlert } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';

interface Queue {
    queue: string;
    label: string;
    url: string;
    target: number;
    count: number;
    overdue: number;
    oldestHours: number;
}

interface Item {
    queue: string;
    queueLabel: string;
    title: string;
    url: string;
    targetHours: number;
    ageHours: number;
    dueInHours: number;
    overdue: boolean;
    safeguarding: boolean;
}

interface Props {
    briefing: Briefing;
    figures: { people: number; newThisWeek: number; listedVentures: number; raised: number; revenueThisMonth: number; popiaOnTime: number | null };
    roles: Record<string, number>;
    pipeline: { ventures: Record<string, number>; reviews: Record<string, number> };
    queues: Queue[];
    attention: Item[];
}

const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;
const hours = (h: number) => (Math.abs(h) >= 48 ? `${Math.round(Math.abs(h) / 24)} days` : `${Math.abs(h)} h`);
const pretty = (s: string) => label(s);

/** S7-A1 Operations dashboard (PT-01). */
export default function Operations({ figures, roles, pipeline, queues, attention, briefing }: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Operations', href: '/admin' }]}>
            <Head title="Operations" />
            <div className="mx-auto w-full max-w-6xl space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Operations"
                    description="What needs doing, in order: safeguarding first, then anything past its target."
                />
                <DashboardBriefing context="staff" briefing={briefing} title="Today's order of work: AI briefing" />
                <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <StatTile label="People" value={String(figures.people)} hint={`${figures.newThisWeek} new this week`} />
                    <StatTile label="Listed ventures" value={String(figures.listedVentures)} />
                    <StatTile label="Raised (verified)" value={zar(figures.raised)} />
                    <StatTile label="Revenue this month" value={zar(Math.round(figures.revenueThisMonth / 100))} />
                    <StatTile label="POPIA on time" value={figures.popiaOnTime === null ? '–' : `${figures.popiaOnTime}%`} />
                    <StatTile label="Open items" value={String(attention.length)} hint={`${attention.filter((a) => a.overdue).length} overdue`} />
                </div>

                <section className="space-y-3">
                    <h2 className="font-semibold">Needs attention</h2>
                    {attention.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Every queue is clear.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {attention.map((a, i) => (
                                <li key={i} className="flex flex-wrap items-center gap-3 p-3">
                                    {a.safeguarding ? (
                                        <ShieldAlert className="size-4 text-red-600 dark:text-red-300" aria-label="Safeguarding" />
                                    ) : a.overdue ? (
                                        <AlertTriangle className="size-4 text-amber-600 dark:text-amber-300" aria-label="Overdue" />
                                    ) : (
                                        <span className="size-4" />
                                    )}
                                    <Link href={a.url} className="min-w-48 flex-1 hover:underline">
                                        {a.title}
                                    </Link>
                                    <Badge variant="neutral">{a.queueLabel}</Badge>
                                    <span
                                        className={
                                            a.overdue ? 'text-xs font-semibold text-red-700 dark:text-red-300' : 'text-muted-foreground text-xs'
                                        }
                                    >
                                        {a.overdue ? `${hours(a.dueInHours)} over target` : `due in ${hours(a.dueInHours)}`}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-3">
                    <h2 className="font-semibold">Queues</h2>
                    <div tabIndex={0} role="region" aria-label="Scrollable content" className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-surface text-muted-foreground text-xs">
                                <tr>
                                    <th className="p-3">Queue</th>
                                    <th className="p-3">Waiting</th>
                                    <th className="p-3">Over target</th>
                                    <th className="p-3">Oldest</th>
                                    <th className="p-3">Target</th>
                                </tr>
                            </thead>
                            <tbody>
                                {queues.length === 0 && (
                                    <tr>
                                        <td className="text-muted-foreground p-3" colSpan={5}>
                                            Nothing waiting.
                                        </td>
                                    </tr>
                                )}
                                {queues.map((q) => (
                                    <tr key={q.queue} className="border-t">
                                        <td className="p-3">
                                            <Link href={q.url} className="hover:underline">
                                                {q.label}
                                            </Link>
                                        </td>
                                        <td className="p-3">{q.count}</td>
                                        <td className="p-3">{q.overdue > 0 ? <Badge variant="danger">{q.overdue}</Badge> : 0}</td>
                                        <td className="p-3">{hours(q.oldestHours)}</td>
                                        <td className="p-3">{hours(q.target)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                <div className="grid gap-6 md:grid-cols-3">
                    {[
                        ['People by role', roles],
                        ['Ventures by status', pipeline.ventures],
                        ['Due diligence by stage', pipeline.reviews],
                    ].map(([title, data]) => (
                        <section key={title as string} className="space-y-2">
                            <h2 className="font-semibold">{title as string}</h2>
                            <ul className="divide-y rounded-xl border text-sm">
                                {Object.entries(data as Record<string, number>).map(([k, v]) => (
                                    <li key={k} className="flex justify-between p-2">
                                        <span>{title === 'People by role' ? k : pretty(k)}</span>
                                        <span className="font-medium">{v}</span>
                                    </li>
                                ))}
                                {Object.keys(data as Record<string, number>).length === 0 && <li className="text-muted-foreground p-2">None yet</li>}
                            </ul>
                        </section>
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}
