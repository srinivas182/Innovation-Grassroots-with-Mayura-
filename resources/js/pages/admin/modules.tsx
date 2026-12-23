import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Pager, type Paginated } from '@/components/ui/pager';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Entry {
    id: number;
    action: string;
    actor: string;
    subject: string | null;
    at: string;
    ip: string | null;
    changes: string;
}

interface Props {
    modules: { key: string; label: string; on: boolean }[];
    audit: Paginated<Entry>;
    filters: { action?: string; actor?: string; from?: string; to?: string };
}

/** S7-A2 Module switches, template registers and the audit log (PT-14). */
export default function Modules({ modules, audit, filters }: Props) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<Record<string, boolean>>(Object.fromEntries(modules.map((m) => [m.key, m.on])));
    const search = useForm({ action: filters.action ?? '', actor: filters.actor ?? '', from: filters.from ?? '', to: filters.to ?? '' });
    const query = new URLSearchParams(Object.entries(search.data).filter(([, v]) => v) as [string, string][]).toString();

    return (
        <AppLayout breadcrumbs={[{ title: 'Modules and audit', href: '/admin/modules' }]}>
            <Head title="Modules and audit" />
            <div className="mx-auto w-full max-w-5xl space-y-8 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Modules and audit"
                    description="Switch parts of the platform on or off, and see every change made."
                />
                <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">Modules</h2>
                    <p className="text-muted-foreground">
                        A switched-off module is hidden from menus and its pages say it is not available. Staff pages stay on.
                    </p>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {modules.map((m) => (
                            <label key={m.key} className="flex min-h-11 items-center gap-3">
                                <Checkbox checked={form.data[m.key]} onCheckedChange={(v) => form.setData(m.key, v === true)} aria-label={m.label} />
                                {m.label}
                                {!form.data[m.key] && <Badge variant="warning">Off</Badge>}
                            </label>
                        ))}
                    </div>
                    <Button disabled={form.processing} onClick={() => form.put(route('platform.admin.modules.update'), { preserveScroll: true })}>
                        Save
                    </Button>
                    {flash?.status === 'modules-saved' && <p className="text-green-700 dark:text-green-300">Saved.</p>}
                </section>
                <section className="space-y-2 text-sm">
                    <h2 className="font-semibold">Templates</h2>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" size="sm">
                            <Link href="/admin/messaging?tab=templates">WhatsApp templates</Link>
                        </Button>
                        <Button asChild variant="outline" size="sm">
                            <Link href="/admin/deals?tab=templates">Legal templates</Link>
                        </Button>
                        <Button asChild variant="outline" size="sm">
                            <Link href="/admin/billing?tab=plans">Plans and prices</Link>
                        </Button>
                    </div>
                </section>
                <section className="space-y-3 text-sm">
                    <h2 className="font-semibold">Audit log</h2>
                    <p className="text-muted-foreground">Entries cannot be changed or deleted.</p>
                    <div className="grid gap-2 sm:grid-cols-5">
                        <Input
                            placeholder="Action starts with"
                            value={search.data.action}
                            onChange={(e) => search.setData('action', e.target.value)}
                        />
                        <Input placeholder="Person" value={search.data.actor} onChange={(e) => search.setData('actor', e.target.value)} />
                        <DateInput value={search.data.from} onValue={(v) => search.setData('from', v)} aria-label="From" />
                        <DateInput value={search.data.to} onValue={(v) => search.setData('to', v)} aria-label="To" />
                        <div className="flex gap-2">
                            <Button size="sm" onClick={() => router.get('/admin/modules', search.data, { preserveState: true })}>
                                Search
                            </Button>
                            <Button asChild size="sm" variant="outline">
                                <a href={`/admin/audit/export${query ? `?${query}` : ''}`}>CSV</a>
                            </Button>
                        </div>
                    </div>
                    <ul className="divide-y rounded-xl border">
                        {audit.data.map((e) => (
                            <li key={e.id} className="space-y-1 p-3">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-mono text-xs">{e.action}</span>
                                    <span>{e.actor}</span>
                                    {e.subject && <span className="text-muted-foreground text-xs">{e.subject}</span>}
                                    <span className="text-muted-foreground ml-auto text-xs">{e.at}</span>
                                </div>
                                <details>
                                    <summary className="text-muted-foreground cursor-pointer text-xs">Changes</summary>
                                    <pre className="bg-surface overflow-x-auto rounded p-2 text-xs whitespace-pre-wrap">{e.changes}</pre>
                                </details>
                            </li>
                        ))}
                        {audit.data.length === 0 && <li className="text-muted-foreground p-3">No entries.</li>}
                    </ul>
                    <Pager page={audit} />
                </section>
            </div>
        </AppLayout>
    );
}
