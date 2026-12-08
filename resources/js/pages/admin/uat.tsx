import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

const selectClass = 'border-input bg-background h-9 rounded-md border px-2 text-sm';

interface Progress {
    role: string;
    label: string;
    steps: number;
    passed: number;
    failed: number;
    blocking: number;
    open: number;
    canSignOff: boolean;
    signoff: { by: string; at: string; notes: string | null } | null;
}

interface Report {
    id: number;
    title: string;
    details: string | null;
    page: string;
    role: string | null;
    severity: string;
    status: string;
    note: string | null;
    browser: string | null;
    screenshot: boolean;
    by: string;
    created: string;
}

function SignOff({ p }: { p: Progress }) {
    const form = useForm({ signed_by: '', notes: '' });
    if (p.signoff) {
        return (
            <Badge variant="success">
                Signed off by {p.signoff.by}, {p.signoff.at}
            </Badge>
        );
    }
    if (!p.canSignOff) {
        return <Badge variant="neutral">Not ready</Badge>;
    }
    return (
        <form
            className="flex flex-wrap items-center gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('platform.admin.uat.signoff', p.role), { preserveScroll: true });
            }}
        >
            <Input
                className="h-9 max-w-56"
                aria-label={`Client name signing off ${p.label}`}
                placeholder="Client's name"
                value={form.data.signed_by}
                onChange={(e) => form.setData('signed_by', e.target.value)}
            />
            <Button size="sm" type="submit" disabled={form.processing}>
                Sign off
            </Button>
            <InputError message={form.errors.signed_by} />
        </form>
    );
}

function ReportRow({ r, severities, statuses }: { r: Report; severities: Record<string, string>; statuses: Record<string, string> }) {
    const [severity, setSeverity] = useState(r.severity);
    const [status, setStatus] = useState(r.status);
    const [note, setNote] = useState(r.note ?? '');
    const tone = r.severity === 'blocker' ? 'danger' : r.severity === 'major' ? 'warning' : 'neutral';

    return (
        <li className="space-y-2 p-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <Badge variant={tone}>{severities[r.severity]?.split(':')[0]}</Badge>
                <strong className="flex-1">
                    #{r.id} {r.title}
                </strong>
                <span className="text-muted-foreground text-xs">
                    {r.by} · {r.role ?? 'no role'} · {r.created}
                </span>
            </div>
            {r.details && <p className="whitespace-pre-line">{r.details}</p>}
            <p className="text-muted-foreground text-xs break-all">
                Page {r.page}
                {r.browser && <> · {r.browser}</>}
                {r.screenshot && (
                    <>
                        {' · '}
                        <a className="text-primary underline" href={route('platform.admin.uat.screenshot', r.id)} target="_blank" rel="noreferrer">
                            Screenshot
                        </a>
                    </>
                )}
            </p>
            <div className="flex flex-wrap items-center gap-2">
                <select aria-label="Severity" className={selectClass} value={severity} onChange={(e) => setSeverity(e.target.value)}>
                    {Object.entries(severities).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v.split(':')[0]}
                        </option>
                    ))}
                </select>
                <select aria-label="Status" className={selectClass} value={status} onChange={(e) => setStatus(e.target.value)}>
                    {Object.entries(statuses).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
                <Input
                    className="h-9 max-w-80"
                    aria-label="Note to the tester"
                    placeholder="Note to the tester"
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                />
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() => router.put(route('platform.admin.uat.update', r.id), { severity, status, note }, { preserveScroll: true })}
                >
                    Save
                </Button>
            </div>
        </li>
    );
}

/** S11.1 Testing progress per role, problem triage and the client's sign-off sheet. */
export default function AdminUat({
    enabled,
    progress,
    reports,
    filters,
    severities,
    statuses,
    roles,
}: {
    enabled: boolean;
    progress: Progress[];
    reports: Report[];
    filters: { role?: string; status?: string };
    severities: Record<string, string>;
    statuses: Record<string, string>;
    roles: Record<string, string>;
}) {
    const filter = (key: string, value: string) =>
        router.get(route('platform.admin.uat'), { ...filters, [key]: value || undefined }, { preserveState: true });

    return (
        <AppLayout breadcrumbs={[{ title: 'Acceptance testing', href: '/admin/uat' }]}>
            <Head title="Acceptance testing" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Launch"
                    title="Acceptance testing"
                    description="A role can be signed off when every step has passed and no blocker or major problem is open."
                    actions={
                        <Button asChild variant="outline">
                            <a href={route('platform.admin.uat.export')}>Export to Excel</a>
                        </Button>
                    }
                />
                {!enabled && (
                    <p className="rounded-lg border p-3 text-sm">
                        Testing is switched off here. Set <code>UAT_ENABLED=true</code> on the staging server to show the scripts and the “Report a
                        problem” button.
                    </p>
                )}
                <div tabIndex={0} role="region" aria-label="Sign-off sheet" className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-surface text-left">
                            <tr>
                                <th className="p-2">Role</th>
                                <th className="p-2">Steps passed</th>
                                <th className="p-2">Open problems</th>
                                <th className="p-2">Sign-off</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {progress.map((p) => (
                                <tr key={p.role}>
                                    <td className="p-2 font-medium">{p.label}</td>
                                    <td className="p-2">
                                        {p.passed} of {p.steps}
                                        {p.failed > 0 && <span className="text-destructive"> · {p.failed} failed</span>}
                                    </td>
                                    <td className="p-2">
                                        {p.open}
                                        {p.blocking > 0 && <span className="text-destructive"> ({p.blocking} blocker or major)</span>}
                                    </td>
                                    <td className="p-2">
                                        <SignOff p={p} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <section className="space-y-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="flex-1 text-lg font-semibold">Problems</h2>
                        <select
                            aria-label="Filter by role"
                            className={selectClass}
                            value={filters.role ?? ''}
                            onChange={(e) => filter('role', e.target.value)}
                        >
                            <option value="">Every role</option>
                            {Object.entries(roles).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Filter by status"
                            className={selectClass}
                            value={filters.status ?? ''}
                            onChange={(e) => filter('status', e.target.value)}
                        >
                            <option value="">Every status</option>
                            {Object.entries(statuses).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </div>
                    {reports.length === 0 && <p className="text-muted-foreground text-sm">No problems reported.</p>}
                    <ul className="divide-y rounded-xl border">
                        {reports.map((r) => (
                            <ReportRow key={r.id} r={r} severities={severities} statuses={statuses} />
                        ))}
                    </ul>
                </section>
            </div>
        </AppLayout>
    );
}
