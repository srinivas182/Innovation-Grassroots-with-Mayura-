import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';

import { DemographicGroup, type DemographicGroupData } from '@/components/demographic-group';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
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

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S22.1 Demographics of innovators and mentors, totals only, small groups hidden. */
export default function DemographicsReport({ report, scope, organisations, cohorts, filters }: Props) {
    const [f, setF] = useState({
        organisation: filters.organisation ?? '',
        cohort: filters.cohort ?? '',
        from: filters.from ?? '',
        to: filters.to ?? '',
    });
    // S28 Which group to show; kept in the address so the view can be shared or bookmarked.
    const [group, setGroup] = useState(() => {
        const wanted = typeof window === 'undefined' ? '' : (new URLSearchParams(window.location.search).get('group') ?? '');
        return wanted in report ? wanted : '';
    });
    const chooseGroup = (value: string) => {
        setGroup(value);
        const url = new URL(window.location.href);
        if (value) url.searchParams.set('group', value);
        else url.searchParams.delete('group');
        window.history.replaceState(window.history.state, '', url);
    };
    const base = scope ? `/organisations/${scope.slug}/demographics` : '/admin/reports/demographics';
    const clean = Object.fromEntries(Object.entries(f).filter(([, v]) => v !== ''));
    const exportQuery = new URLSearchParams({ ...clean, ...(scope ? { scope: scope.slug } : {}), ...(group ? { group } : {}) }).toString();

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
                {/* S28 One even row of filters (labels on top, fields the same height), and a group filter: all groups, or one. */}
                <div className="bg-card grid items-end gap-3 rounded-xl border p-4 text-sm sm:grid-cols-2 lg:grid-cols-[repeat(auto-fit,minmax(9.5rem,1fr))]">
                    <label className="grid gap-1.5">
                        <span className="font-medium">Group</span>
                        <select className={selectClass} value={group} onChange={(e) => chooseGroup(e.target.value)}>
                            <option value="">All groups</option>
                            {Object.entries(report).map(([key, g]) => (
                                <option key={key} value={key}>
                                    {g.label}
                                </option>
                            ))}
                        </select>
                    </label>
                    {!scope && (
                        <label className="grid gap-1.5">
                            <span className="font-medium">Organisation</span>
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
                        <label className="grid gap-1.5">
                            <span className="font-medium">Cohort</span>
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
                    <label className="grid gap-1.5">
                        <span className="font-medium">Joined from</span>
                        <DateInput value={f.from} onValue={(v) => setF({ ...f, from: v })} showHint={false} className="h-11" />
                    </label>
                    <label className="grid gap-1.5">
                        <span className="font-medium">Joined to</span>
                        <DateInput value={f.to} onValue={(v) => setF({ ...f, to: v })} showHint={false} className="h-11" />
                    </label>
                    <Button className="h-11" onClick={() => router.get(base, { ...clean, ...(group ? { group } : {}) }, { preserveScroll: true })}>
                        Apply
                    </Button>
                </div>
                {Object.entries(report)
                    .filter(([key]) => group === '' || key === group)
                    .map(([key, g]) => (
                        <DemographicGroup key={key} group={g} />
                    ))}
            </div>
        </AppLayout>
    );
}
