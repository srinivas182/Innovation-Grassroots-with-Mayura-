import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Step {
    key: string;
    text: string;
    url: string;
    result: 'pass' | 'fail' | null;
    note: string | null;
}

function StepRow({ role, step }: { role: string; step: Step }) {
    const [note, setNote] = useState(step.note ?? '');
    const save = (result: 'pass' | 'fail') => router.post(route('platform.uat.step', [role, step.key]), { result, note }, { preserveScroll: true });

    return (
        <li className="space-y-2 p-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <span className="flex-1">{step.text}</span>
                {step.result === 'pass' && <Badge variant="success">Passed</Badge>}
                {step.result === 'fail' && <Badge variant="danger">Failed</Badge>}
                <Link href={step.url} className="text-primary underline">
                    Open
                </Link>
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <Input
                    className="max-w-96"
                    aria-label={`Note for: ${step.text}`}
                    placeholder="Note (needed if it failed)"
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                />
                <Button size="sm" onClick={() => save('pass')}>
                    Passed
                </Button>
                <Button size="sm" variant="destructive" onClick={() => save('fail')}>
                    Failed
                </Button>
            </div>
        </li>
    );
}

/** S11.1 The client's test scripts: one per role, ticked step by step. */
export default function UatScripts({
    scripts,
    reports,
}: {
    scripts: { role: string; label: string; steps: Step[] }[];
    reports: { id: number; title: string; severity: string; status: string; note: string | null; created: string }[];
}) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Acceptance testing', href: '/uat' }]}>
            <Head title="Acceptance testing" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Testing site"
                    title="Acceptance testing"
                    description="Work through each step, then mark it passed or failed. A failed step opens a problem report for the team. Use “Report a problem” on any page for anything else."
                />
                {scripts.length === 0 && <p className="text-muted-foreground text-sm">There is no test script for your roles.</p>}
                {scripts.map((s) => (
                    <section key={s.role} className="space-y-2">
                        <h2 className="text-lg font-semibold">
                            {s.label}{' '}
                            <span className="text-muted-foreground text-sm font-normal">
                                {s.steps.filter((x) => x.result === 'pass').length} of {s.steps.length} passed
                            </span>
                        </h2>
                        <ol className="divide-y rounded-xl border">
                            {s.steps.map((step) => (
                                <StepRow key={step.key} role={s.role} step={step} />
                            ))}
                        </ol>
                    </section>
                ))}
                <section className="space-y-2">
                    <h2 className="text-lg font-semibold">Problems you reported</h2>
                    {reports.length === 0 && <p className="text-muted-foreground text-sm">None yet.</p>}
                    <ul className="divide-y rounded-xl border text-sm">
                        {reports.map((r) => (
                            <li key={r.id} className="flex flex-wrap items-center gap-2 p-3">
                                <span className="flex-1">
                                    {r.title}
                                    {r.note && <span className="text-muted-foreground block">Team: {r.note}</span>}
                                </span>
                                <Badge variant="neutral">{r.status}</Badge>
                                <span className="text-muted-foreground text-xs">{r.created}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </AppLayout>
    );
}
