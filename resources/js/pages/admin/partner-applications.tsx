import { Head, Link } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

type Row = { id: number; company: string; roles: string[]; status: string; statusLabel: string; missing: number; received: string };

/** S22.3 Partner applications waiting for checks and approval. */
export default function PartnerApplications({ applications }: { applications: Row[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Partner applications', href: '/admin/partner-applications' }]}>
            <Head title="Partner applications" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Money"
                    title="Partner applications"
                    description="Licensed partners apply at /partners/apply. Record five checks, upload the signed contract, then a second administrator approves."
                />
                {applications.length === 0 ? (
                    <EmptyState
                        title="No applications yet"
                        description="Share /partners/apply with the escrow, intermediary and FICA partners you are talking to."
                    />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {applications.map((a) => (
                            <li key={a.id}>
                                <Link
                                    href={`/admin/partner-applications/${a.id}`}
                                    className="hover:bg-muted/50 flex flex-wrap items-center gap-2 p-3 text-sm"
                                >
                                    <span className="flex-1 font-medium">{a.company}</span>
                                    <span className="text-muted-foreground">{a.roles.join(', ')}</span>
                                    <span className="text-muted-foreground">{a.received}</span>
                                    {!['approved', 'rejected'].includes(a.status) && a.missing > 0 && (
                                        <Badge variant="neutral">{a.missing} to do</Badge>
                                    )}
                                    <Badge variant={a.status === 'approved' ? 'success' : a.status === 'rejected' ? 'neutral' : 'warning'}>
                                        {a.statusLabel}
                                    </Badge>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
