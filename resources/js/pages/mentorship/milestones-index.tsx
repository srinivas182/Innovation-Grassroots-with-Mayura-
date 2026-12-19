import { Head, Link } from '@inertiajs/react';
import { Flag } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

type Row = { id: number; title: string; venture: string; status: string; statusLabel: string; submitted: string | null; needsYou: boolean };

/** QA GE-012 Funded milestones of the ventures the mentor mentors: those waiting for a recommendation first. */
export default function MentorMilestones({ milestones }: { milestones: Row[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Milestone reviews', href: '/mentor/milestones' }]}>
            <Head title="Milestone reviews" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Mentoring"
                    title="Milestone reviews"
                    description="When a funded venture you mentor submits evidence for a milestone, you recommend whether investors' money is released. Our team decides."
                />
                {milestones.length === 0 ? (
                    <EmptyState
                        icon={Flag}
                        title="Nothing to review"
                        description="Milestones from ventures you mentor appear here when evidence is submitted."
                    />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {milestones.map((m) => (
                            <li key={m.id} className="flex flex-wrap items-center gap-3 p-4 text-sm">
                                <div className="min-w-0 flex-1">
                                    <Link className="font-medium underline" href={`/milestones/${m.id}`}>
                                        {m.title}
                                    </Link>
                                    <p className="text-muted-foreground text-xs">
                                        {m.venture}
                                        {m.submitted && ` · evidence ${m.submitted}`}
                                    </p>
                                </div>
                                <Badge variant={m.needsYou ? 'warning' : 'neutral'}>{m.needsYou ? 'Needs your recommendation' : m.statusLabel}</Badge>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
