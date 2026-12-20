import { Head, Link } from '@inertiajs/react';
import { Coins } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

type Team = {
    name: string;
    slug: string;
    active: boolean;
    total: number;
    entries: number;
    equity: { percent: number; months: number; status: string; vestedPercent: number } | null;
};

const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

/** QA GE-012 The mentor's investment ledger across every team they mentor. */
export default function MentorLedgerIndex({ teams, terms }: { teams: Team[]; terms: { percent: number; vestingMonths: number } | null }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Investment ledger', href: '/mentor/investments' }]}>
            <Head title="Investment ledger" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="My practice"
                    title="Investment ledger"
                    description="Money and work you put into your teams' prototypes, and any shares you hold as an advisor. The team sees each entry and can share the ledger with investors."
                />
                {terms && (
                    <p className="bg-muted/50 rounded-xl p-3 text-sm">
                        Your offer asks for <strong>{terms.percent}%</strong>, vesting over <strong>{terms.vestingMonths} months</strong>. Shares are
                        issued only through an advisor agreement when a venture goes to market; each team's agreement shows below once signed.
                    </p>
                )}
                {teams.length === 0 ? (
                    <EmptyState icon={Coins} title="No teams yet" description="Once you mentor a team, its ledger appears here." />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {teams.map((t) => (
                            <li key={t.slug} className="flex flex-wrap items-center gap-3 p-4 text-sm">
                                <Link className="flex-1 font-medium underline" href={`/teams/${t.slug}/mentor-investment`}>
                                    {t.name}
                                </Link>
                                {!t.active && <Badge variant="neutral">Ended</Badge>}
                                <span className="tabular-nums">
                                    {zar(t.total)} · {t.entries} {t.entries === 1 ? 'entry' : 'entries'}
                                </span>
                                <span className="text-muted-foreground w-full text-xs">
                                    {t.equity
                                        ? `Advisor shares: ${t.equity.percent}% over ${t.equity.months} months (${t.equity.status}) · about ${t.equity.vestedPercent}% vested so far`
                                        : 'No advisor agreement yet: no shares.'}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
