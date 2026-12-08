import { Head, Link, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { ProgressBar } from '@/components/ui/progress-bar';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/lib/money';
import { type SharedData } from '@/types';

export interface SyndicateCard {
    id: number;
    slug: string;
    name: string;
    venture: string;
    ventureSlug: string;
    lead: string;
    target: number;
    minimum: number;
    carry: string;
    status: string;
    statusLabel: string;
    closesAt: string | null;
    fromClub: boolean;
    committed: number;
    inEscrow: number;
    backers: number;
}

export function SyndicateRow({ s }: { s: SyndicateCard }) {
    const money = useMoney();
    return (
        <li className="space-y-2 p-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <Link className="flex-1 font-medium underline" href={`/syndicates/${s.slug}`}>
                    {s.name}
                </Link>
                {s.fromClub && <Badge variant="info">From a club</Badge>}
                <Badge variant={s.status === 'open' ? 'success' : 'neutral'}>{s.statusLabel}</Badge>
            </div>
            <p className="text-muted-foreground">
                {s.venture} · led by {s.lead} · carry {s.carry} · from {money(s.minimum)}
                {s.closesAt && <> · closes {s.closesAt}</>}
            </p>
            <ProgressBar
                value={s.target > 0 ? Math.min(100, Math.round((s.committed / s.target) * 100)) : 0}
                label={`${money(s.committed)} of ${money(s.target)} committed`}
            />
            <p className="text-muted-foreground text-xs">
                {s.backers} backer{s.backers === 1 ? '' : 's'} · {money(s.inEscrow)} in escrow
            </p>
        </li>
    );
}

/** S14.1 Syndicates open to backers, and the ones you lead or back. */
export default function Syndicates({
    available,
    cannotLead,
    open,
    mine,
}: {
    available: boolean;
    cannotLead: string | null;
    open: SyndicateCard[];
    mine: SyndicateCard[];
}) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;

    return (
        <AppLayout breadcrumbs={[{ title: 'Syndicates', href: '/investor/syndicates' }]}>
            <Head title="Syndicates" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Investing"
                    title="Syndicates"
                    description="Back a deal alongside a lead investor. You pay the licensed escrow partner; a nominee partner holds the shares for all backers. The platform never holds your money."
                    actions={
                        available && !cannotLead ? (
                            <Button asChild>
                                <Link href="/investor/syndicates/new">Lead a syndicate</Link>
                            </Button>
                        ) : undefined
                    }
                />
                <InputError message={errors.lead} />
                {!available && <p className="rounded-lg border p-3 text-sm">Syndicates open once escrow and a nominee partner are active.</p>}
                {available && cannotLead && <p className="text-muted-foreground text-sm">To lead one: {cannotLead}</p>}
                <section className="space-y-2">
                    <h2 className="text-lg font-semibold">Open to backers</h2>
                    {open.length === 0 && <p className="text-muted-foreground text-sm">None open right now.</p>}
                    <ul className="divide-y rounded-xl border">
                        {open.map((s) => (
                            <SyndicateRow key={s.id} s={s} />
                        ))}
                    </ul>
                </section>
                {mine.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="text-lg font-semibold">Yours</h2>
                        <ul className="divide-y rounded-xl border">
                            {mine.map((s) => (
                                <SyndicateRow key={s.id} s={s} />
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
