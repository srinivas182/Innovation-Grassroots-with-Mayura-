import { Head, Link } from '@inertiajs/react';

import { rand } from '@/components/investing/update-list';
import { GroupBars, type Group } from '@/components/report/group-bars';
import { Button } from '@/components/ui/button';
import PublicLayout from '@/layouts/public-layout';

interface Totals {
    rounds: number;
    ventures: number;
    raised: number | null;
    averageRound: number | null;
    jobs: number | null;
    reportingVentures: number;
    pilotsStarted: number;
    pilotsCompleted: number;
}

interface Edition {
    quarter: string;
    label: string;
    totals: Totals;
    byProvince: Group[];
    bySector?: Group[];
    byStage?: Group[];
    minGroup: number;
    commentary: string | null;
    publishedOn: string;
}

interface Props {
    edition: Edition | null;
    editions: { quarter: string; label: string }[];
    premium: boolean;
    onSale: boolean;
    price: number | null;
}

const withheld = (v: number | null, fmt: (n: number) => string) => (v === null ? 'Withheld' : fmt(v));

/** S7-D2 The SA Startup Funding Report: a free summary, and every breakdown with a CSV in the premium edition. */
export default function FundingReportPage({ edition, editions, premium, onSale, price }: Props) {
    return (
        <PublicLayout>
            <Head title={edition ? `SA Startup Funding Report ${edition.label}` : 'SA Startup Funding Report'} />
            <div className="mx-auto max-w-4xl space-y-8 px-4 py-10 md:py-14">
                <header className="space-y-2">
                    <p className="text-primary text-sm font-semibold">SA Startup Funding Report</p>
                    <h1 className="font-display text-4xl font-semibold">{edition ? edition.label : 'Coming soon'}</h1>
                    <p className="text-muted-foreground">
                        From funding rounds checked by our team. No names, and no group of fewer than five ventures, so no venture can be identified.
                    </p>
                    {editions.length > 1 && (
                        <nav className="flex flex-wrap gap-2 text-sm" aria-label="Editions">
                            {editions.map((e) => (
                                <Link key={e.quarter} href={`/funding-report/${e.quarter}`} className="underline">
                                    {e.label}
                                </Link>
                            ))}
                        </nav>
                    )}
                </header>
                {!edition ? (
                    <p className="text-sm">The first edition is published once a quarter of checked rounds is complete.</p>
                ) : (
                    <>
                        <dl className="grid grid-cols-2 gap-3 md:grid-cols-4">
                            {(
                                [
                                    ['Rounds closed', String(edition.totals.rounds)],
                                    ['Ventures funded', String(edition.totals.ventures)],
                                    ['Money raised', withheld(edition.totals.raised, rand)],
                                    ['Average round', withheld(edition.totals.averageRound, rand)],
                                    ['Jobs at funded ventures', withheld(edition.totals.jobs, String)],
                                    ['Pilots started', String(edition.totals.pilotsStarted)],
                                    ['Pilots completed', String(edition.totals.pilotsCompleted)],
                                ] as const
                            ).map(([k, v]) => (
                                <div key={k} className="bg-card rounded-xl border p-4">
                                    <dt className="text-muted-foreground text-xs">{k}</dt>
                                    <dd className="text-xl font-semibold">{v}</dd>
                                </div>
                            ))}
                        </dl>
                        {edition.commentary && <p className="whitespace-pre-line">{edition.commentary}</p>}
                        <GroupBars title="By province" groups={edition.byProvince} minGroup={edition.minGroup} />
                        {premium && edition.bySector && edition.byStage ? (
                            <>
                                <GroupBars title="By sector" groups={edition.bySector} minGroup={edition.minGroup} />
                                <GroupBars title="By stage" groups={edition.byStage} minGroup={edition.minGroup} />
                                <Button asChild variant="outline">
                                    <a href={`/funding-report/${edition.quarter}.csv`}>Download the CSV</a>
                                </Button>
                            </>
                        ) : (
                            <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                                <h2 className="font-semibold">Premium edition</h2>
                                <p>Every breakdown by sector and stage, and a CSV of the edition.</p>
                                {onSale && price !== null ? (
                                    <Button asChild>
                                        <Link href="/billing/checkout/funding_report">Buy for {rand(price / 100)} a quarter</Link>
                                    </Button>
                                ) : (
                                    <p className="text-muted-foreground">
                                        On sale once enough rounds have been checked to make every breakdown meaningful.
                                    </p>
                                )}
                            </section>
                        )}
                        <p className="text-muted-foreground text-xs">
                            Published {edition.publishedOn}. Figures are frozen when an edition is published.
                        </p>
                    </>
                )}
            </div>
        </PublicLayout>
    );
}
