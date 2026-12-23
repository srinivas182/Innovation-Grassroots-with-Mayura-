import { Head, Link } from '@inertiajs/react';
import { ClipboardCheck } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

type Row = {
    id: number;
    venture: string;
    round: number;
    status: string;
    assignee: string | null;
    waiting: string;
    due: string;
    late: boolean;
    conflicted: boolean;
    decided: string | null;
};

function Rows({ rows, decided }: { rows: Row[]; decided?: boolean }) {
    return (
        <ul className="divide-y rounded-xl border text-sm">
            {rows.map((r) => (
                <li key={r.id} className="flex flex-wrap items-center gap-2 p-3">
                    <Link href={`/admin/reviews/${r.id}`} className="flex-1 font-medium hover:underline">
                        {r.venture} {r.round > 1 && <span className="text-muted-foreground font-normal">· round {r.round}</span>}
                    </Link>
                    {r.conflicted && <Badge variant="danger">Your conflict</Badge>}
                    {decided ? (
                        <Badge variant={r.status === 'approved' ? 'success' : r.status === 'returned' ? 'warning' : 'danger'}>
                            {r.status} {r.decided}
                        </Badge>
                    ) : (
                        <>
                            <span className="text-muted-foreground text-xs">{r.assignee ? `With ${r.assignee}` : 'Not assigned'}</span>
                            <span className={cn('text-xs', r.late ? 'font-semibold text-red-700 dark:text-red-300' : 'text-muted-foreground')}>
                                {r.late ? 'Late' : `Due ${r.due}`} · waiting {r.waiting}
                            </span>
                        </>
                    )}
                </li>
            ))}
        </ul>
    );
}

export default function Reviews({ active, recent, targetDays }: { active: Row[]; recent: Row[]; targetDays: number }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Due diligence', href: '/admin/reviews' }]}>
            <Head title="Due diligence" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Due diligence"
                    description={`Every pitch is checked before investors see it. Target: ${targetDays} days. You cannot act on a venture you are conflicted with.`}
                />
                {active.length === 0 ? (
                    <EmptyState icon={ClipboardCheck} title="Nothing waiting" description="Pitches submitted by founders appear here." />
                ) : (
                    <Rows rows={active} />
                )}
                {recent.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">Recent decisions</h2>
                        <Rows rows={recent} decided />
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
