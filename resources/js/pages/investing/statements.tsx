import { Head } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/lib/money';

/** S13.2 Investment statements by South African tax year (1 March to the end of February). */
export default function Statements({
    years,
    current,
}: {
    years: { year: number; label: string; complete: boolean }[];
    current: { committed: number; paidIn: number; refunded: number; baseCost: number; estimate: number } | null;
}) {
    const money = useMoney();

    return (
        <AppLayout breadcrumbs={[{ title: 'Statements', href: '/investor/statements' }]}>
            <Head title="Statements" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Investing"
                    title="Statements"
                    description="One statement per tax year: your commitments, escrow payments, and the base cost of your holdings for capital gains tax. We tell you each 1 March when last year's is ready."
                />
                {current && (
                    <section className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        <StatTile label="Committed this tax year" value={money(current.committed)} />
                        <StatTile label="Paid into escrow" value={money(current.paidIn)} />
                        <StatTile label="Refunded" value={money(current.refunded)} />
                        <StatTile label="Base cost of holdings" value={money(current.baseCost)} />
                        <StatTile label="Estimated value (latest round price)" value={money(current.estimate)} />
                    </section>
                )}
                {years.length === 0 && <p className="text-muted-foreground text-sm">Your first statement appears once you make a commitment.</p>}
                <ul className="divide-y rounded-xl border text-sm">
                    {years.map((y) => (
                        <li key={y.year} className="flex flex-wrap items-center gap-2 p-3">
                            <span className="flex-1">{y.label}</span>
                            {!y.complete && <Badge variant="info">So far</Badge>}
                            <Button asChild size="sm" variant="outline">
                                <a href={route('investing.statements.download', y.year)}>Download PDF</a>
                            </Button>
                        </li>
                    ))}
                </ul>
                <p className="text-muted-foreground text-xs">
                    No tax certificate is issued: the section 12J venture capital deduction closed to new investments on 30 June 2021. This is not tax
                    advice.
                </p>
            </div>
        </AppLayout>
    );
}
