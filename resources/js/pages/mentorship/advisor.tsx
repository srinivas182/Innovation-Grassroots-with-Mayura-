import { Head, Link, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { plural } from '@/lib/labels';

interface Props {
    venture: { slug: string; name: string };
    isMentor: boolean;
    agreements: {
        id: number;
        mentor: string;
        equity: number;
        hours: number;
        months: number;
        status: string;
        document: number | null;
        conflict: boolean;
    }[];
}

/** S7-B2 Optional advisor agreement (ME-16). */
export default function Advisor({ venture, isMentor, agreements }: Props) {
    const form = useForm({ equity_percent: '0', hours_per_month: '4', term_months: '12' });
    const open = agreements.some((a) => a.status !== 'ended');

    return (
        <AppLayout breadcrumbs={[{ title: `${venture.name}: advisor agreement`, href: `/ventures/${venture.slug}/advisor` }]}>
            <Head title="Advisor agreement" />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Optional"
                    title="Advisor agreement"
                    description="For a mentor who takes a longer advisory role. If the mentor receives advisory shares, a conflict of interest is declared and they cannot approve the venture's pitch."
                />
                {agreements.map((a) => (
                    <article key={a.id} className="bg-card space-y-1 rounded-xl border p-4 text-sm">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="flex-1 font-medium">{a.mentor}</span>
                            <Badge variant={a.status === 'signed' ? 'success' : 'warning'}>
                                {a.status === 'signed' ? 'Signed' : 'Waiting for signatures'}
                            </Badge>
                            {a.conflict && <Badge variant="danger">Conflict declared</Badge>}
                        </div>
                        <p>
                            {plural(a.hours, 'hour')} a month for {plural(a.months, 'month')} ·{' '}
                            {a.equity > 0 ? `${a.equity}% advisory shares` : 'no shares'}
                        </p>
                        {a.document && <Link href={`/documents/legal/${a.document}`}>Open the agreement</Link>}
                    </article>
                ))}
                {isMentor && !open && (
                    <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                        <div className="grid gap-3 sm:grid-cols-3">
                            <label className="space-y-1">
                                <span>Advisory shares (%)</span>
                                <Input
                                    type="number"
                                    step="0.1"
                                    min={0}
                                    max={5}
                                    value={form.data.equity_percent}
                                    onChange={(e) => form.setData('equity_percent', e.target.value)}
                                />
                                <InputError message={form.errors.equity_percent} />
                            </label>
                            <label className="space-y-1">
                                <span>Hours a month</span>
                                <Input
                                    type="number"
                                    value={form.data.hours_per_month}
                                    onChange={(e) => form.setData('hours_per_month', e.target.value)}
                                />
                                <InputError message={form.errors.hours_per_month} />
                            </label>
                            <label className="space-y-1">
                                <span>For how many months</span>
                                <Input type="number" value={form.data.term_months} onChange={(e) => form.setData('term_months', e.target.value)} />
                                <InputError message={form.errors.term_months} />
                            </label>
                        </div>
                        {Number(form.data.equity_percent) > 0 && (
                            <p className="rounded bg-amber-50 p-2 text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                                With shares you will have a declared conflict and will not approve this venture&apos;s pitch.
                            </p>
                        )}
                        <Button disabled={form.processing} onClick={() => form.post(route('mentorship.advisor.propose', venture.slug))}>
                            Prepare the agreement
                        </Button>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
