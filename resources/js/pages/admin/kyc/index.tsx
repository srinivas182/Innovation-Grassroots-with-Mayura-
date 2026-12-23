import { Head, Link } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';

interface Row {
    id: number;
    name: string;
    email: string;
    roles: string[];
    subject: string;
    status: string;
    statusLabel: string;
    providerStatus: string | null;
    waiting: string;
    waitingHours: number;
}

export default function KycQueue({ queue, decidedToday }: { queue: Row[]; decidedToday: number }) {
    const oldest = queue[0]?.waiting ?? '—';

    return (
        <AppLayout breadcrumbs={[{ title: 'Identity checks', href: '/admin/kyc' }]}>
            <Head title="Identity checks" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Identity checks"
                    description="Oldest first. Aim to decide within 2 days (48 hours) of a submission, the same target the Operations queue uses."
                />
                <div className="grid grid-cols-3 gap-3 md:max-w-xl">
                    <StatTile label="Waiting" value={String(queue.length)} />
                    <StatTile label="Oldest" value={oldest} />
                    <StatTile label="Decided today" value={String(decidedToday)} />
                </div>
                {queue.length === 0 ? (
                    <EmptyState icon={ShieldCheck} title="Nothing waiting" description="New identity checks will appear here." />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {queue.map((r) => (
                            <li key={r.id}>
                                <Link
                                    href={route('identity.admin.kyc.show', r.id)}
                                    className="hover:bg-muted flex flex-wrap items-center gap-3 p-4 text-sm"
                                >
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium">{r.name}</span>
                                        <span className="text-muted-foreground text-xs">
                                            {r.roles.join(', ')} · {r.subject}
                                        </span>
                                    </span>
                                    {r.providerStatus && (
                                        <Badge
                                            variant={
                                                r.providerStatus === 'approved' ? 'success' : r.providerStatus === 'rejected' ? 'danger' : 'neutral'
                                            }
                                        >
                                            Provider: {r.providerStatus}
                                        </Badge>
                                    )}
                                    <Badge variant={r.status === 'more_info' ? 'warning' : 'info'}>{r.statusLabel}</Badge>
                                    <span className={r.waitingHours >= 24 ? 'font-medium text-red-700 dark:text-red-300' : 'text-muted-foreground'}>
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
