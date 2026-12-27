import { Head, Link } from '@inertiajs/react';
import { Download } from 'lucide-react';

import { PeriodChart, type Periods, StakeList, type StakeRow, SupplierPayments, type SupplierRow } from '@/components/funding/periods';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { Ring, StatTiles } from '@/components/ux/charts';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/lib/money';

interface TeamRow {
    name: string;
    slug: string;
    since: string;
    active: boolean;
    sessions: number;
    hours: number;
    progress: number;
    milestonesDone: number;
    milestones: number;
    funding: number;
}
interface Props {
    mentor: { id: number; name: string };
    totals: { teams: number; sessions: number; hours: number; funding: number; milestones: number; checked: number };
    teams: TeamRow[];
    periods: Periods;
    suppliers: SupplierRow[];
    stakes: StakeRow[];
    own: boolean;
    csv: string;
}

/** S48 What a mentor has put in, team by team: sessions, hours, progress, money and milestones. */
export default function Contribution({ mentor, totals, teams, periods, suppliers, stakes, own, csv }: Props) {
    const zar = useMoney();

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: own ? 'My contribution' : `${mentor.name}: contribution`,
                    href: own ? '/mentor/contribution' : `/mentors/${mentor.id}/contribution`,
                },
            ]}
        >
            <Head title={own ? 'My contribution' : `${mentor.name}: contribution`} />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    title={own ? 'My contribution' : mentor.name}
                    description={own ? 'Everything you have put into your teams.' : 'What this mentor has put into their teams.'}
                    actions={
                        <Button asChild variant="outline">
                            <a href={csv}>
                                <Download className="size-4" /> Money history (CSV)
                            </a>
                        </Button>
                    }
                />
                <StatTiles
                    items={[
                        { label: 'Teams', value: String(totals.teams) },
                        { label: `Sessions · ${totals.hours} h`, value: String(totals.sessions) },
                        { label: 'Money put in', value: zar(totals.funding) },
                        { label: 'Milestones done', value: String(totals.milestones) },
                    ]}
                />

                <section className="space-y-2" aria-labelledby="teams">
                    <h2 id="teams" className="font-semibold">
                        Team by team
                    </h2>
                    {teams.length === 0 ? (
                        <p className="text-muted-foreground bg-card rounded-2xl border p-4 text-sm">No teams yet.</p>
                    ) : (
                        <ul className="grid gap-3 md:grid-cols-2">
                            {teams.map((t) => (
                                <li key={t.slug} className="bg-card space-y-3 rounded-2xl border p-4 text-sm">
                                    <div className="flex items-center gap-3">
                                        <Ring percent={t.progress} size={52} label={`${t.name} plan done`} />
                                        <div className="min-w-0 flex-1">
                                            {own ? (
                                                <Link href={`/teams/${t.slug}/workspace`} className="font-semibold hover:underline">
                                                    {t.name}
                                                </Link>
                                            ) : (
                                                <span className="font-semibold">{t.name}</span>
                                            )}
                                            <span className="text-muted-foreground block text-xs">
                                                Since {t.since}
                                                {!t.active && ' · ended'}
                                            </span>
                                        </div>
                                    </div>
                                    <dl className="grid grid-cols-4 gap-2 text-center">
                                        {[
                                            ['Sessions', String(t.sessions)],
                                            ['Hours', String(t.hours)],
                                            ['Milestones', `${t.milestonesDone}/${t.milestones}`],
                                            ['Money', zar(t.funding)],
                                        ].map(([k, v]) => (
                                            <div key={k} className="bg-muted/60 rounded-lg px-1 py-2">
                                                <dd className="truncate font-semibold tabular-nums">{v}</dd>
                                                <dt className="text-muted-foreground text-[11px]">{k}</dt>
                                            </div>
                                        ))}
                                    </dl>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <PeriodChart periods={periods} />
                <StakeList rows={stakes} />
                <SupplierPayments rows={suppliers} />
                <p className="text-muted-foreground text-xs">
                    {zar(totals.checked)} of {zar(totals.funding)} checked against receipts by HQ. Grassroots Enterprise never holds money.
                </p>
            </div>
        </AppLayout>
    );
}
