import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

interface Incident {
    id: number;
    title: string;
    component: string;
    impact: string;
    body: string;
    started: string;
    resolved: string | null;
}

function IncidentRow({ i, impacts }: { i: Incident; impacts: Record<string, string> }) {
    const [body, setBody] = useState(i.body);
    const [impact, setImpact] = useState(i.impact);
    const save = (resolved: boolean) => router.put(route('platform.admin.status.update', i.id), { body, impact, resolved }, { preserveScroll: true });

    return (
        <li className="space-y-2 p-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <strong className="flex-1">{i.title}</strong>
                <span className="text-muted-foreground text-xs">
                    {i.component} · {i.started}
                </span>
                {i.resolved ? <Badge variant="success">Resolved {i.resolved}</Badge> : <Badge variant="warning">Open</Badge>}
            </div>
            <Textarea aria-label={`Update for ${i.title}`} value={body} onChange={(e) => setBody(e.target.value)} />
            <div className="flex flex-wrap items-center gap-2">
                <select aria-label="Impact" className={`${selectClass} max-w-64`} value={impact} onChange={(e) => setImpact(e.target.value)}>
                    {Object.entries(impacts).map(([k, v]) => (
                        <option key={k} value={k}>
                            {v}
                        </option>
                    ))}
                </select>
                <Button size="sm" variant="outline" onClick={() => save(Boolean(i.resolved))}>
                    Post update
                </Button>
                {!i.resolved && (
                    <Button size="sm" onClick={() => save(true)}>
                        Mark resolved
                    </Button>
                )}
            </div>
        </li>
    );
}

/** S11.3 Health checks for staff and the incidents shown on the public status page. */
export default function AdminStatus({
    status,
    checks,
    incidents,
    components,
    impacts,
}: {
    status: 'ok' | 'degraded' | 'down';
    checks: Record<string, { ok: boolean; detail: string }>;
    incidents: Incident[];
    components: Record<string, string>;
    impacts: Record<string, string>;
}) {
    const form = useForm({ title: '', component: 'website', impact: 'minor', body: '' });

    return (
        <AppLayout breadcrumbs={[{ title: 'System status', href: '/admin/status' }]}>
            <Head title="System status" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Launch"
                    title="System status"
                    description="The same checks uptime monitors call at /health. Incidents you post appear on the public page at /status."
                    actions={
                        <Button asChild variant="outline">
                            <a href="/status">Open the public page</a>
                        </Button>
                    }
                />
                <section className="space-y-2">
                    <h2 className="text-lg font-semibold">
                        Checks{' '}
                        <Badge variant={status === 'ok' ? 'success' : status === 'degraded' ? 'warning' : 'danger'}>
                            {status === 'ok' ? 'All passing' : status === 'degraded' ? 'Degraded' : 'Down'}
                        </Badge>
                    </h2>
                    <ul className="divide-y rounded-xl border text-sm">
                        {Object.entries(checks).map(([key, c]) => (
                            <li key={key} className="flex flex-wrap items-center gap-2 p-3">
                                <span className="w-28 font-medium capitalize">{key.replace(/_/g, ' ')}</span>
                                <span className="text-muted-foreground flex-1">{c.detail}</span>
                                <Badge variant={c.ok ? 'success' : 'danger'}>{c.ok ? 'Passing' : 'Failing'}</Badge>
                            </li>
                        ))}
                    </ul>
                </section>
                <section className="space-y-3 rounded-xl border p-4">
                    <h2 className="text-lg font-semibold">Post an incident</h2>
                    <form
                        className="grid items-start gap-3 sm:grid-cols-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(route('platform.admin.status.store'), { preserveScroll: true, onSuccess: () => form.reset() });
                        }}
                    >
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="incident-title">What people notice</Label>
                            <Input id="incident-title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                            <InputError message={form.errors.title} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="incident-component">Part of the platform</Label>
                            <select
                                id="incident-component"
                                className={selectClass}
                                value={form.data.component}
                                onChange={(e) => form.setData('component', e.target.value)}
                            >
                                {Object.entries(components).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="incident-impact">Impact</Label>
                            <select
                                id="incident-impact"
                                className={selectClass}
                                value={form.data.impact}
                                onChange={(e) => form.setData('impact', e.target.value)}
                            >
                                {Object.entries(impacts).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="incident-body">What we know and what people can do meanwhile</Label>
                            <Textarea id="incident-body" value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                            <InputError message={form.errors.body} />
                        </div>
                        <Button type="submit" disabled={form.processing} className="sm:w-fit">
                            Post on the status page
                        </Button>
                    </form>
                </section>
                <section className="space-y-2">
                    <h2 className="text-lg font-semibold">Incidents</h2>
                    {incidents.length === 0 && <p className="text-muted-foreground text-sm">None posted.</p>}
                    <ul className="divide-y rounded-xl border">
                        {incidents.map((i) => (
                            <IncidentRow key={i.id} i={i} impacts={impacts} />
                        ))}
                    </ul>
                </section>
            </div>
        </AppLayout>
    );
}
