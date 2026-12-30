import { Head, Link, usePage } from '@inertiajs/react';
import { FileText, Plus, Rocket } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Row {
    slug: string;
    name: string;
    tagline: string | null;
    kind: 'team_project' | 'market_ready';
    stage: string;
    status: 'draft' | 'in_review' | 'live' | 'closed';
    statusLabel: string;
    documents: number;
    updatedAt: string | null;
}

const statusVariant = { draft: 'neutral', in_review: 'warning', live: 'success', closed: 'danger' } as const;

export default function FounderHome({ ventures, canCreate }: { ventures: Row[]; canCreate: boolean }) {
    const { flash } = usePage<SharedData>().props;
    const createButton = canCreate && (
        <Button asChild>
            <Link href={route('ventures.create')}>
                <Plus className="size-4" /> Register venture
            </Link>
        </Button>
    );

    return (
        <AppLayout breadcrumbs={[{ title: 'Ventures', href: '/ventures' }]}>
            <Head title="My ventures" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Founder"
                    title="My ventures"
                    description="Your projects and companies, and where each one stands."
                    actions={ventures.length > 0 && createButton}
                />
                {flash?.status === 'venture-submitted' && (
                    <p className="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-950/40 dark:text-green-300" role="status">
                        Sent to Grassroots Enterprise HQ. A reviewer in HQ’s due diligence team checks your company details and documents, usually
                        within 7 days. You will get a message here and on WhatsApp, and they may ask you questions on the venture’s Review tab.
                    </p>
                )}
                {ventures.length === 0 ? (
                    <EmptyState
                        icon={Rocket}
                        title="No ventures yet"
                        description={
                            canCreate
                                ? 'Register your company or team project in three short steps.'
                                : 'Choose the Founder role in settings, or ask your team lead to add you.'
                        }
                        action={createButton || undefined}
                    />
                ) : (
                    <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {ventures.map((v) => (
                            <li key={v.slug}>
                                <Link
                                    href={route('ventures.setup', [v.slug, 'company'])}
                                    className="bg-card hover:border-primary/60 flex h-full flex-col gap-3 rounded-xl border p-4 transition-colors"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <Badge variant={statusVariant[v.status]}>{v.statusLabel}</Badge>
                                        <span className="text-muted-foreground text-xs">
                                            {v.kind === 'team_project' ? 'Team project' : 'Registered business'}
                                        </span>
                                    </div>
                                    <div>
                                        <h2 className="font-semibold">{v.name}</h2>
                                        {v.tagline && <p className="text-muted-foreground mt-1 line-clamp-2 text-sm">{v.tagline}</p>}
                                    </div>
                                    <div className="text-muted-foreground mt-auto flex items-center gap-4 text-xs">
                                        <span className="capitalize">Stage: {v.stage}</span>
                                        <span className="inline-flex items-center gap-1">
                                            <FileText className="size-3.5" aria-hidden /> {v.documents}
                                        </span>
                                        {v.updatedAt && <span>Updated {v.updatedAt}</span>}
                                    </div>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
