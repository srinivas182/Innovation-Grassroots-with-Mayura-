import { Head, Link } from '@inertiajs/react';
import { Coins } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

type Team = { name: string; slug: string; active: boolean; total: number; entries: number };

const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

/** QA GE-012 The mentor's investment ledger across every team they mentor. */
export default function MentorLedgerIndex({ teams }: { teams: Team[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Investment ledger', href: '/mentor/investments' }]}>
            <Head title="Investment ledger" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="My practice"
                    title="Investment ledger"
                    description="Money and work you put into your teams' prototypes. The team sees each entry and can share the ledger with investors."
                />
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
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
