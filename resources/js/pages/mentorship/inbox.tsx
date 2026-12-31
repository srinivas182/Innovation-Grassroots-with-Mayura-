import { Head, Link } from '@inertiajs/react';
import { Inbox } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Row {
    id: number;
    team: string;
    sector: string | null;
    province: string | null;
    status: string;
    match: number;
    daysLeft: number;
    waitlistPosition: number | null;
}

export default function MentorInbox({
    requests,
    hasRoom,
    closed = [],
}: {
    requests: Row[];
    hasRoom: boolean;
    closed?: { id: number; team: string; reason: string; at: string | null }[];
}) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Mentoring', href: '/mentor/dashboard' },
                { title: 'Applications', href: '/mentor/inbox' },
            ]}
        >
            <Head title="Applications" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Applications"
                    description={
                        hasRoom ? 'Reply within 7 days so teams are not left waiting.' : 'You are at capacity. You can still waitlist or decline.'
                    }
                />
                {requests.length === 0 ? (
                    <EmptyState icon={Inbox} title="No applications" description="When teams apply to you, they appear here." />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {requests.map((r) => (
                            <li key={r.id}>
                                <Link href={`/mentor/inbox/${r.id}`} className="hover:bg-muted flex flex-wrap items-center gap-3 p-4 text-sm">
                                    <span className="flex-1">
                                        <span className="block font-medium">{r.team}</span>
                                        <span className="text-muted-foreground text-xs">{[r.sector, r.province].filter(Boolean).join(' · ')}</span>
                                    </span>
                                    <Badge variant="info" className="whitespace-nowrap">
                                        Match {r.match}%
                                    </Badge>
                                    {r.status === 'waitlisted' ? (
                                        <Badge variant="warning">Waitlist #{r.waitlistPosition}</Badge>
                                    ) : (
                                        <span className={r.daysLeft <= 2 ? 'font-medium text-red-700 dark:text-red-300' : 'text-muted-foreground'}>
                                            {r.daysLeft} days to reply
                                        </span>
                                    )}
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                {closed.length > 0 && (
                    <section aria-labelledby="closed-h" className="space-y-2">
                        <h2 id="closed-h" className="text-sm font-semibold">
                            Closed in the last 30 days: nothing to do
                        </h2>
                        <ul className="divide-y rounded-xl border">
                            {closed.map((c) => (
                                <li key={c.id} className="text-muted-foreground flex flex-wrap items-center gap-3 p-3 text-sm">
                                    <span className="text-foreground flex-1">{c.team}</span>
                                    <Badge variant="neutral">{c.reason}</Badge>
                                    <span className="text-xs">{c.at}</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
