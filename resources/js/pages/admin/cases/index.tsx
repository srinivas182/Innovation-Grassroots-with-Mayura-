import { Head, Link, router } from '@inertiajs/react';
import { LifeBuoy } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

export interface CaseRow {
    id: number;
    kind: string;
    kindLabel: string;
    source: string;
    reason: string;
    subject: string | null;
    details: string | null;
    status: string;
    involvesMinor: boolean;
    reporter: string | null;
    assignee: string | null;
    author: string | null;
    message: string | null;
    conversationId: number | null;
    waiting: string;
    due: string | null;
    overdue: boolean;
    escalated: boolean;
}
type Filters = { kind: string | null; mine: boolean; closed: boolean };

export default function Cases({
    cases,
    filters,
    kinds,
    counts,
    overdue,
}: {
    cases: CaseRow[];
    filters: Filters;
    kinds: Record<string, string>;
    counts: Record<string, number>;
    overdue: number;
}) {
    const go = (next: Partial<Filters>) => {
        const f = { ...filters, ...next };
        router.get(
            '/admin/cases',
            { kind: f.kind ?? undefined, mine: f.mine ? 1 : undefined, closed: f.closed ? 1 : undefined },
            { preserveScroll: true },
        );
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Cases', href: '/admin/cases' }]}>
            <Head title="Cases" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Cases"
                    description="Safeguarding first (under-18 cases first), then by due time. Targets: safeguarding 24 hours, disputes 3 days, POPIA 30 days."
                />
                <div className="flex flex-wrap gap-2">
                    <Button size="sm" variant={filters.kind === null ? 'default' : 'outline'} onClick={() => go({ kind: null })}>
                        All
                    </Button>
                    {Object.entries(kinds).map(([k, label]) => (
                        <Button key={k} size="sm" variant={filters.kind === k ? 'default' : 'outline'} onClick={() => go({ kind: k })}>
                            {label} ({counts[k] ?? 0})
                        </Button>
                    ))}
                    <Button size="sm" variant={filters.mine ? 'default' : 'ghost'} onClick={() => go({ mine: !filters.mine })}>
                        Mine
                    </Button>
                    <Button size="sm" variant={filters.closed ? 'default' : 'ghost'} onClick={() => go({ closed: !filters.closed })}>
                        Closed
                    </Button>
                    {overdue > 0 && <Badge variant="danger">{overdue} overdue</Badge>}
                </div>
                {cases.length === 0 ? (
                    <EmptyState
                        icon={LifeBuoy}
                        title="Nothing waiting"
                        description="Reports, flagged messages, disputes and POPIA requests appear here."
                    />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {cases.map((c) => (
                            <li key={c.id} className={cn('space-y-1 p-4 text-sm', c.kind === 'safeguarding' && 'bg-red-50/40 dark:bg-red-950/30')}>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Link href={`/admin/cases/${c.id}`} className="font-semibold hover:underline">
                                        #{c.id} {c.subject ?? c.reason}
                                    </Link>
                                    <Badge variant={c.kind === 'safeguarding' ? 'danger' : c.kind === 'popia' ? 'info' : 'neutral'}>
                                        {c.kindLabel}
                                    </Badge>
                                    {c.involvesMinor && <Badge variant="danger">Under-18</Badge>}
                                    {c.escalated && <Badge variant="warning">Escalated</Badge>}
                                    <span
                                        className={cn(
                                            'ml-auto text-xs',
                                            c.overdue ? 'font-semibold text-red-700 dark:text-red-300' : 'text-muted-foreground',
                                        )}
                                    >
                                        {c.overdue ? 'Overdue' : `Due ${c.due}`} · waiting {c.waiting}
                                    </span>
                                </div>
                                <p className="text-muted-foreground text-xs">
                                    {/* QA GE-038 The reason is not repeated when it is already the case's title. */}
                                    {c.subject && c.subject !== c.reason ? c.reason : null}
                                    {c.reporter && `${c.subject && c.subject !== c.reason ? ' · ' : ''}from ${c.reporter}`}
                                    {c.assignee ? ` · with ${c.assignee}` : ' · not assigned'}
                                </p>
                                {c.message && (
                                    <p className="bg-muted line-clamp-2 rounded-md p-2">
                                        <span className="font-medium">{c.author}:</span> {c.message}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
