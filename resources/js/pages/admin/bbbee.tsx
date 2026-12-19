import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';

import { DemographicGroup, type DemographicGroupData } from '@/components/demographic-group';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

type Option = { value: string; label: string };

interface Props {
    report: { total: number | string; given: number | string; dimensions: DemographicGroupData['dimensions'] };
    organisations: Option[];
    cohorts: Option[];
    filters: { organisation: string | null; cohort: string | null };
}

const selectClass = 'border-input bg-background h-11 rounded-md border px-3 text-sm';

/** S23.4 B-BBEE profile of ventures: level and ownership bands, totals only, small groups hidden. */
export default function BbbeeReport({ report, organisations, cohorts, filters }: Props) {
    const [f, setF] = useState({ organisation: filters.organisation ?? '', cohort: filters.cohort ?? '' });
    const clean = Object.fromEntries(Object.entries(f).filter(([, v]) => v !== ''));

    return (
        <AppLayout breadcrumbs={[{ title: 'B-BBEE of ventures', href: '/admin/reports/bbbee' }]}>
            <Head title="B-BBEE of ventures" />
            <div className="mx-auto w-full max-w-5xl space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow="Reports"
                    title="B-BBEE profile of ventures"
                    description="From what ventures chose to give on their company details; for reporting only and never shown publicly. Groups smaller than 5 show as “under 5”."
                    actions={
                        <Button asChild variant="outline">
                            <a href={`/admin/reports/bbbee.xlsx?${new URLSearchParams(clean).toString()}`}>
                                <Download className="size-4" /> Excel
                            </a>
                        </Button>
                    }
                />
                <div className="flex flex-wrap items-end gap-2 text-sm">
                    <label className="space-y-1">
                        <span className="block">Organisation</span>
                        <select className={selectClass} value={f.organisation} onChange={(e) => setF({ organisation: e.target.value, cohort: '' })}>
                            <option value="">All organisations</option>
                            {organisations.map((o) => (
                                <option key={o.value} value={o.value}>
                                    {o.label}
                                </option>
                            ))}
                        </select>
                    </label>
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
                    <Button variant="outline" onClick={() => router.get('/admin/reports/bbbee', clean, { preserveScroll: true })}>
                        Apply
                    </Button>
                </div>
                <DemographicGroup
                    group={{ label: 'Ventures', total: report.total, answered: report.given, dimensions: report.dimensions }}
                    answeredLabel="gave a B-BBEE level"
                    unit="ventures"
                />
            </div>
        </AppLayout>
    );
}
