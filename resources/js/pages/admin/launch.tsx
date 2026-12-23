import { Head, Link, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Stage {
    key: string;
    label: string;
    checks: { label: string; ok: boolean }[];
}

/** S18.2 The staged launch: each stage's checks, the go-live date and the daily report's recipients. */
export default function Launch({
    stages,
    settings,
    hypercare,
    demoInbox,
}: {
    stages: Stage[];
    settings: { live_on: string | null; report_to: string[] };
    hypercare: { days: number; active: boolean; ends: string | null };
    demoInbox: boolean;
}) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ live_on: settings.live_on ?? '', report_to: settings.report_to.join(', ') });

    return (
        <AppLayout breadcrumbs={[{ title: 'Launch', href: '/admin/launch' }]}>
            <Head title="Launch" />
            <div className="space-y-6 p-4 text-sm md:p-6">
                <PageHeader
                    title="Launch"
                    description="Day one opens learning, mentoring, ventures and the apps. Investing is switched on in Admin → Deals only when its checks pass. The same checks run on the server with php artisan launch:check --stage=open or --stage=investing."
                />
                {demoInbox && (
                    <p className="rounded-lg border border-dashed p-3">
                        This is a demo or staging server with test messaging.{' '}
                        <Link href="/admin/demo-inbox" className="underline">
                            Open the demo inbox
                        </Link>{' '}
                        to see one-time codes.
                    </p>
                )}
                {stages.map((s) => {
                    const open = s.checks.filter((c) => !c.ok).length;
                    return (
                        <section key={s.key} className="space-y-2 rounded-xl border p-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="flex-1 font-semibold">{s.label}</h2>
                                <Badge variant={open === 0 ? 'success' : 'warning'}>{open === 0 ? 'Ready' : `${open} open`}</Badge>
                            </div>
                            {s.key === 'investing' && <p className="text-muted-foreground">These come on top of the day-one checks.</p>}
                            <ul className="divide-y">
                                {s.checks.map((c) => (
                                    <li key={c.label} className="flex items-center gap-2 py-2">
                                        <Badge variant={c.ok ? 'success' : 'warning'}>{c.ok ? 'Done' : 'Open'}</Badge>
                                        <span>{c.label}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    );
                })}
                <form
                    className="max-w-xl space-y-3 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((d) => ({
                            live_on: d.live_on || null,
                            report_to: d.report_to
                                .split(',')
                                .map((x) => x.trim())
                                .filter(Boolean),
                        }));
                        form.put(route('platform.admin.launch.save'), { preserveScroll: true });
                    }}
                >
                    <h2 className="font-semibold">Go-live and hypercare</h2>
                    <p className="text-muted-foreground">
                        For {hypercare.days} days from the go-live date, a launch report is emailed every morning at 07:30.
                        {hypercare.active && hypercare.ends && <> Hypercare runs until {hypercare.ends}.</>}
                    </p>
                    <label className="block space-y-1">
                        <span>Go-live date</span>
                        <DateInput value={form.data.live_on} onValue={(v) => form.setData('live_on', v)} />
                        <InputError message={form.errors.live_on} />
                    </label>
                    <label className="block space-y-1">
                        <span>Send the daily report to (emails, separated by commas; staff get it in the app too)</span>
                        <Input value={form.data.report_to} onChange={(e) => form.setData('report_to', e.target.value)} />
                        <InputError message={form.errors.report_to ?? Object.entries(form.errors).find(([k]) => k.startsWith('report_to.'))?.[1]} />
                    </label>
                    <Button type="submit" disabled={form.processing}>
                        Save
                    </Button>
                    {flash?.status === 'launch-saved' && <p className="text-green-700 dark:text-green-300">Saved.</p>}
                </form>
            </div>
        </AppLayout>
    );
}
