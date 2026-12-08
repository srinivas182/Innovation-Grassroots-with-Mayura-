import { Head, Link } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Waiting {
    id: number;
    venture: string;
    position: number;
    title: string;
    percent: number;
    status: string;
    statusLabel: string;
    mentorRecommends: boolean | null;
    decideBy: string;
    overdue: boolean;
}

/** S15.2 Milestones waiting for our team's decision, the most urgent first. */
export default function AdminMilestones({
    waiting,
    recent,
}: {
    waiting: Waiting[];
    recent: { id: number; venture: string; position: number; title: string; statusLabel: string; decidedAt: string | null }[];
}) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Milestones', href: '/admin/milestones' }]}>
            <Head title="Milestones" />
            <div className="space-y-6 p-4 text-sm md:p-6">
                <PageHeader
                    title="Milestones"
                    description="Decide within 5 working days of the evidence or the appeal. Money is released only when someone approves; an appeal goes to a different team member."
                />
                {waiting.length === 0 ? (
                    <EmptyState title="Nothing waiting" description="Milestones with evidence to decide appear here." />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {waiting.map((m) => (
                            <li key={m.id} className="flex flex-wrap items-center gap-2 p-3">
                                <Link href={`/milestones/${m.id}`} className="flex-1 font-medium underline">
                                    {m.venture} · milestone {m.position}: {m.title} ({m.percent}%)
                                </Link>
                                {m.mentorRecommends !== null && (
                                    <Badge variant={m.mentorRecommends ? 'success' : 'warning'}>
                                        Mentor {m.mentorRecommends ? 'recommends' : 'does not recommend'}
                                    </Badge>
                                )}
                                <Badge variant="info">{m.statusLabel}</Badge>
                                <span className={m.overdue ? 'text-destructive font-medium' : 'text-muted-foreground'}>
                                    {m.overdue ? 'Overdue since' : 'Decide by'} {m.decideBy}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
                {recent.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">Recent decisions</h2>
                        <ul className="divide-y rounded-xl border">
                            {recent.map((m) => (
                                <li key={m.id} className="flex flex-wrap gap-2 p-3">
                                    <Link href={`/milestones/${m.id}`} className="flex-1 underline">
                                        {m.venture} · milestone {m.position}: {m.title}
                                    </Link>
                                    <span>{m.statusLabel}</span>
                                    <span className="text-muted-foreground">{m.decidedAt}</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
