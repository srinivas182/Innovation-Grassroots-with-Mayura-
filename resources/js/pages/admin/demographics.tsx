import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';

import { DemographicGroup, type DemographicGroupData } from '@/components/demographic-group';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

type Option = { value: string; label: string };

interface Props {
    report: Record<string, DemographicGroupData>;
    scope: { name: string; slug: string } | null;
    organisations: Option[];
    cohorts: Option[];
    filters: { organisation: string | null; cohort: string | null; from: string | null; to: string | null };
}

const selectClass = 'border-input bg-background h-11 rounded-md border px-3 text-sm';

/** S22.1 Demographics of innovators and mentors, totals only, small groups hidden. */
export default function DemographicsReport({ report, scope, organisations, cohorts, filters }: Props) {
    const [f, setF] = useState({
        organisation: filters.organisation ?? '',
        cohort: filters.cohort ?? '',
        from: filters.from ?? '',
        to: filters.to ?? '',
    });
    const base = scope ? `/organisations/${scope.slug}/demographics` : '/admin/reports/demographics';
    const clean = Object.fromEntries(Object.entries(f).filter(([, v]) => v !== ''));
    const exportQuery = new URLSearchParams({ ...clean, ...(scope ? { scope: scope.slug } : {}) }).toString();

    return (
        <AppLayout breadcrumbs={[{ title: 'Demographics', href: base }]}>
            <Head title="Demographics" />
            <div className="mx-auto w-full max-w-5xl space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow={scope ? scope.name : 'Reports'}
                    title="Demographics of innovators and mentors"
                    description="Totals only. Groups smaller than 5 people show as “under 5”. Answers are optional, so “Not given” is shown too."
                    actions={
                        <Button asChild variant="outline">
                            <a href={`/admin/reports/demographics.xlsx?${exportQuery}`}>
                                <Download className="size-4" /> Excel
                            </a>
                        </Button>
                    }
                />
                <div className="flex flex-wrap items-end gap-2 text-sm">
                    {!scope && (
                        <label className="space-y-1">
                            <span className="block">Organisation</span>
                            <select
                                className={selectClass}
                                value={f.organisation}
                                onChange={(e) => setF({ ...f, organisation: e.target.value, cohort: '' })}
                            >
                                <option value="">All organisations</option>
                                {organisations.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    {cohorts.length > 0 && (
                        <label className="space-y-1">
                            <span className="block">Cohort</span>
                            <select className={selectClass} value={f.cohort} onChange={(e) => setF({ ...f, cohort: e.target.value })}>
                                <option value="">All cohorts</option>
                                {cohorts.map((o) => (
                                    <option key={o.value} value={o.value}>
                                        {o.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    <label className="space-y-1">
                        <span className="block">Joined from</span>
                        <Input type="date" value={f.from} onChange={(e) => setF({ ...f, from: e.target.value })} />
                    </label>
                    <label className="space-y-1">
                        <span className="block">to</span>
                        <Input type="date" value={f.to} onChange={(e) => setF({ ...f, to: e.target.value })} />
                    </label>
                    <Button variant="outline" onClick={() => router.get(base, clean, { preserveScroll: true })}>
                        Apply
                    </Button>
                </div>
                {Object.entries(report).map(([key, g]) => (
                    <DemographicGroup key={key} group={g} />
                ))}
            </div>
        </AppLayout>
    );
}
