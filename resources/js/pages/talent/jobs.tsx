import { Head, Link, router } from '@inertiajs/react';
import { Briefcase } from 'lucide-react';

import { JobCard, type JobCardData } from '@/components/talent/job-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import { Pager, type Paginated } from '@/components/ui/pager';
import AppLayout from '@/layouts/app-layout';

interface Mine {
    id: number;
    title: string;
    slug: string;
    venture: string;
    stage: string;
    stageLabel: string;
    needsConfirmation: boolean;
    confirmed: boolean;
}

interface Props {
    jobs: Paginated<JobCardData>;
    mine: Mine[];
    filters: { kind?: string; province?: string; remote?: string };
    options: { kinds: Record<string, string>; provinces: { value: string; label: string }[] };
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S6-B2 Jobs, internships and learnerships at ventures on the platform. */
export default function Jobs({ jobs, mine, filters, options }: Props) {
    const filter = (key: string, value: string) => {
        const next: Record<string, string> = { ...filters, [key]: value };
        if (!value) delete next[key];
        router.get('/jobs', next, { preserveState: true, preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Jobs', href: '/jobs' }]}>
            <Head title="Jobs and learnerships" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Talent"
                    title="Jobs, internships and learnerships"
                    description="Paid work at young ventures on the platform. Every post shows the pay."
                />
                {mine.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">Your applications</h2>
                        <ul className="divide-y rounded-xl border text-sm">
                            {mine.map((a) => (
                                <li key={a.id} className="flex flex-wrap items-center gap-3 p-3">
                                    <Link href={`/jobs/${a.slug}`} className="flex-1 hover:underline">
                                        {a.title} · {a.venture}
                                    </Link>
                                    <Badge variant={a.stage === 'hired' ? 'success' : a.stage === 'not_selected' ? 'neutral' : 'info'}>
                                        {a.stageLabel}
                                    </Badge>
                                    {a.needsConfirmation && (
                                        <Button size="sm" onClick={() => router.post(route('mentorship.jobs.confirm', a.id))}>
                                            Confirm I took the job
                                        </Button>
                                    )}
                                    {a.confirmed && <span className="text-xs text-emerald-700 dark:text-emerald-300">Confirmed</span>}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
                <div className="grid gap-3 sm:grid-cols-3">
                    <select className={selectClass} value={filters.kind ?? ''} onChange={(e) => filter('kind', e.target.value)} aria-label="Type">
                        <option value="">All types</option>
                        {Object.entries(options.kinds).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                    <select
                        className={selectClass}
                        value={filters.province ?? ''}
                        onChange={(e) => filter('province', e.target.value)}
                        aria-label="Province"
                    >
                        <option value="">Any province</option>
                        {options.provinces.map((p) => (
                            <option key={p.value} value={p.value}>
                                {p.label}
                            </option>
                        ))}
                    </select>
                    <Button variant={filters.remote ? 'default' : 'outline'} onClick={() => filter('remote', filters.remote ? '' : '1')}>
                        Remote only
                    </Button>
                </div>
                {jobs.data.length === 0 ? (
                    <EmptyState icon={Briefcase} title="No open posts match" description="New posts appear as ventures hire." />
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2">
                        {jobs.data.map((j) => (
                            <JobCard key={j.slug} job={j} />
                        ))}
                    </div>
                )}
                <Pager page={jobs} />
            </div>
        </AppLayout>
    );
}
