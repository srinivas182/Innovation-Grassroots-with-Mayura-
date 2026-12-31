import { Head, Link, router } from '@inertiajs/react';
import { ClipboardCheck, ShieldCheck } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

interface Row {
    id: number;
    name: string;
    role: string;
    sent: string | null;
    waitingDays: number | null;
    joined: string | null;
    passed: number;
    total: number;
    criminal: string | null;
    status?: string;
}

interface Props {
    rows: Row[];
    counts: { key: string; label: string; count: number }[];
    roles: { value: string; label: string }[];
    filters: { role: string; status: string };
}

/** S26 Part B HQ's one list of members to verify: filter by role and by where each check is. */
export default function Verifications({ rows, counts, roles, filters, ventureReviews = 0 }: Props & { ventureReviews?: number }) {
    const go = (next: Partial<Props['filters']>) =>
        router.get('/admin/verifications', { ...filters, ...next }, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <AppLayout breadcrumbs={[{ title: 'Verifications', href: '/admin/verifications' }]}>
            <Head title="Verifications" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Verifications"
                    description="Every member except students is checked once: ID and selfie, code of conduct and a criminal record check, plus references for mentors and registration documents for organisations and service providers. Nobody can be approved without a criminal record check result."
                />
                {/* S64 Mohit 31 Dec, point 9: ventures are checked under Due diligence, not here. */}
                <Link
                    href="/admin/reviews"
                    className="flex flex-wrap items-center gap-3 rounded-xl border border-sky-200 bg-sky-50 p-3 text-sm text-sky-950 hover:bg-sky-100 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-100"
                >
                    <ClipboardCheck className="size-5 shrink-0" aria-hidden />
                    <span className="flex-1">
                        Looking for ventures? {ventureReviews === 0 ? 'None are waiting.' : `${ventureReviews} waiting for HQ review.`} They are
                        checked under Due diligence.
                    </span>
                    <span className="font-semibold underline">Open Due diligence</span>
                </Link>
                <div className="flex flex-wrap items-center gap-2">
                    <div className="flex flex-wrap items-center gap-2" role="tablist" aria-label="Status">
                        {counts.map((c) => (
                            <button
                                key={c.key}
                                type="button"
                                role="tab"
                                aria-selected={filters.status === c.key}
                                onClick={() => go({ status: c.key })}
                                className={cn(
                                    'min-h-10 rounded-full border px-4 text-sm',
                                    filters.status === c.key ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-muted',
                                )}
                            >
                                {c.label} ({c.count})
                            </button>
                        ))}
                    </div>
                    <label className="ml-auto flex items-center gap-2 text-sm">
                        Role
                        <select
                            className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                            value={filters.role}
                            onChange={(e) => go({ role: e.target.value })}
                        >
                            <option value="">All roles</option>
                            {roles.map((r) => (
                                <option key={r.value} value={r.value}>
                                    {r.label}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
                {rows.length === 0 ? (
                    <EmptyState icon={ShieldCheck} title="Nobody here" description="Choose another status or role." />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {rows.map((r) => (
                            <li key={r.id}>
                                <Link href={`/admin/verifications/${r.id}`} className="hover:bg-muted flex flex-wrap items-center gap-3 p-4 text-sm">
                                    <span className="min-w-0 flex-1 basis-full sm:basis-auto">
                                        <span className="block font-medium">{r.name}</span>
                                        <span className="text-muted-foreground text-xs">
                                            {r.role} · joined {r.joined}
                                            {r.sent ? ` · sent ${r.sent}` : ''}
                                            {r.status ? ` · ${r.status}` : ''}
                                        </span>
                                    </span>
                                    <Badge variant={r.criminal === 'clear' ? 'success' : r.criminal === 'record' ? 'danger' : 'neutral'}>
                                        {r.criminal === 'clear'
                                            ? 'Criminal check clear'
                                            : r.criminal === 'record'
                                              ? 'Record found'
                                              : 'Criminal check to do'}
                                    </Badge>
                                    <span className="font-medium">
                                        {r.passed}/{r.total} steps
                                    </span>
                                    {r.waitingDays !== null && (
                                        <span className={r.waitingDays >= 2 ? 'font-medium text-red-700 dark:text-red-300' : 'text-muted-foreground'}>
                                            {r.waitingDays === 0 ? 'Today' : r.waitingDays === 1 ? '1 day' : `${r.waitingDays} days`}
                                        </span>
                                    )}
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
