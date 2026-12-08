import { Head, router, useForm, usePage } from '@inertiajs/react';

import { rand } from '@/components/investing/update-list';
import { GroupBars, type Group } from '@/components/report/group-bars';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Props {
    quarter: string;
    quarters: string[];
    preview: {
        label: string;
        totals: Record<string, number | null>;
        byProvince: Group[];
        bySector: Group[];
        byStage: Group[];
        minGroup: number;
    };
    editions: { quarter: string; label: string; publishedOn: string }[];
    commentary: string | null;
    verifiedRounds: number;
    onSaleAfter: number;
}

/** S7-D2 Staff build and publish a quarter of the SA Startup Funding Report. */
export default function AdminFundingReport({ quarter, quarters, preview, editions, commentary, verifiedRounds, onSaleAfter }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ quarter, commentary: commentary ?? '' });

    return (
        <AppLayout breadcrumbs={[{ title: 'Funding report', href: '/admin/funding-report' }]}>
            <Head title="Funding report" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Back office"
                    title="SA Startup Funding Report"
                    description={`Built from checked rounds. ${verifiedRounds} rounds checked so far; the premium edition goes on sale at ${onSaleAfter}.`}
                />
                <label className="flex items-center gap-2 text-sm">
                    Quarter
                    <select
                        className="border-input bg-background h-11 rounded-md border px-3"
                        value={quarter}
                        onChange={(e) => router.get('/admin/funding-report', { quarter: e.target.value }, { preserveScroll: true })}
                    >
                        {Array.from(new Set([quarter, ...quarters])).map((q) => (
                            <option key={q} value={q}>
                                {q.toUpperCase()}
                            </option>
                        ))}
                    </select>
                </label>
                <section className="space-y-4">
                    <h2 className="font-semibold">Preview: {preview.label}</h2>
                    <dl className="grid grid-cols-2 gap-3 text-sm md:grid-cols-4">
                        {Object.entries(preview.totals).map(([k, v]) => (
                            <div key={k} className="bg-card rounded-xl border p-3">
                                <dt className="text-muted-foreground text-xs">{k}</dt>
                                <dd className="font-semibold">{v === null ? 'Withheld' : k === 'raised' || k === 'averageRound' ? rand(v) : v}</dd>
                            </div>
                        ))}
                    </dl>
                    <GroupBars title="By province" groups={preview.byProvince} minGroup={preview.minGroup} />
                    <GroupBars title="By sector" groups={preview.bySector} minGroup={preview.minGroup} />
                    <GroupBars title="By stage" groups={preview.byStage} minGroup={preview.minGroup} />
                </section>
                <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">Publish this quarter</h2>
                    <Textarea
                        rows={4}
                        placeholder="Commentary (optional)"
                        value={form.data.commentary}
                        onChange={(e) => form.setData('commentary', e.target.value)}
                    />
                    {flash?.status === 'report-published' && <p className="text-green-700">Published. The figures are frozen in the edition.</p>}
                    <Button disabled={form.processing} onClick={() => form.post(route('ecosystem.admin.report.publish'), { preserveScroll: true })}>
                        {editions.some((e) => e.quarter === quarter) ? 'Publish again with today’s figures' : 'Publish'}
                    </Button>
                </section>
                {editions.length > 0 && (
                    <section className="space-y-1 text-sm">
                        <h2 className="font-semibold">Published editions</h2>
                        {editions.map((e) => (
                            <p key={e.quarter}>
                                <a className="underline" href={`/funding-report/${e.quarter}`}>
                                    {e.label}
                                </a>{' '}
                                <span className="text-muted-foreground">published {e.publishedOn}</span>
                            </p>
                        ))}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
