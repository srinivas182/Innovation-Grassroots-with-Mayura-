import { Head, Link } from '@inertiajs/react';
import { UserCheck } from 'lucide-react';

import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Row {
    id: number;
    name: string;
    sectors: string[];
    years: number;
    waiting: string;
    waitingDays: number;
    passed: number;
    total: number;
}

export default function MentorQueue({ queue }: { queue: Row[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Mentor vetting', href: '/admin/mentors' }]}>
            <Head title="Mentor vetting" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader eyebrow="Staff" title="Mentor vetting" description="Oldest first. Approve only when every step has passed." />
                {queue.length === 0 ? (
                    <EmptyState icon={UserCheck} title="No applications waiting" description="New mentor applications appear here." />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {queue.map((r) => (
                            <li key={r.id}>
                                <Link
                                    href={route('mentorship.admin.show', r.id)}
                                    className="hover:bg-muted flex flex-wrap items-center gap-3 p-4 text-sm"
                                >
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium">{r.name}</span>
                                        <span className="text-muted-foreground text-xs">
                                            {r.years} years · {r.sectors.join(', ')}
                                        </span>
                                    </span>
                                    <span className="font-medium">
                                        {r.passed}/{r.total} steps
                                    </span>
                                    <span className={r.waitingDays >= 7 ? 'font-medium text-red-700' : 'text-muted-foreground'}>
                                        Waiting {r.waiting}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
