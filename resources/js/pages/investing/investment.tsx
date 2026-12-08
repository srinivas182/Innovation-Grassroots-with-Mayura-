import { useMoney } from '@/lib/money';
import { Head, Link } from '@inertiajs/react';

import { METRIC_LABELS, PlanVsActual, UpdateList, type PlanRow, type UpdateRow } from '@/components/investing/update-list';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';

interface Props {
    venture: { slug: string; name: string; tagline: string | null; sector: string | null };
    invested: number;
    documents: number[];
    position: { shares: number; percent: number; asOf: string | undefined } | null;
    streak: number;
    updates: UpdateRow[];
    planVsActual: PlanRow[];
    exit: { kind: string; on: string; value: number | null; details: string } | null;
}

/** S7-C1 One investment: updates, plan against actual, documents and cap-table position (IN-12). */
export default function Investment({ venture, invested, documents, position, streak, updates, planVsActual, exit }: Props) {
    const rand = useMoney();
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'My portfolio', href: '/investor/portfolio' },
                { title: venture.name, href: `/investor/portfolio/${venture.slug}` },
            ]}
        >
            <Head title={`${venture.name} · investment`} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow="Your investment" title={venture.name} description={venture.tagline ?? undefined} />
                {exit && (
                    <p className="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-900">
                        Exit confirmed: {exit.kind} on {exit.on}
                        {exit.value !== null && ` (${rand(exit.value)})`}. {exit.details}
                    </p>
                )}
                <div className="grid gap-3 sm:grid-cols-4">
                    <StatTile label="You invested" value={rand(invested)} />
                    <StatTile
                        label="Your stake"
                        value={position ? `${position.percent}%` : '–'}
                        hint={position ? `${new Intl.NumberFormat('en-ZA').format(position.shares)} shares, ${position.asOf}` : undefined}
                    />
                    <StatTile label="Update streak" value={`${streak}`} hint="Months in a row on time" />
                    <StatTile label="Behind plan" value={`${planVsActual.filter((r) => r.behind).length}`} hint="More than 25% behind" />
                </div>
                {documents.length > 0 && (
                    <section className="space-y-1 text-sm">
                        <h2 className="font-semibold">Documents</h2>
                        {documents.map((id) => (
                            <Link key={id} className="block underline" href={`/documents/legal/${id}`}>
                                Signed investment agreement #{id}
                            </Link>
                        ))}
                    </section>
                )}
                <section className="space-y-2">
                    <h2 className="font-semibold">Plan against actual</h2>
                    <PlanVsActual rows={planVsActual} metrics={METRIC_LABELS} />
                </section>
                <section className="space-y-2">
                    <h2 className="font-semibold">Monthly updates</h2>
                    <UpdateList updates={updates} />
                </section>
            </div>
        </AppLayout>
    );
}
