import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Pager, type Paginated } from '@/components/ui/pager';
import { StatTile } from '@/components/ui/stat-tile';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

interface Template {
    id: number;
    name: string;
    category: string;
    language: string;
    body: string;
    params: string[];
    status: string;
    metaId: string | null;
    note: string | null;
}

interface LogRow {
    id: number;
    channel: string;
    to: string;
    template: string | null;
    body: string;
    status: string;
    reason: string | null;
    at: string;
}

interface Props {
    tab: 'templates' | 'log' | 'opt-outs';
    filters: Partial<Record<'channel' | 'status' | 'q', string>>;
    driver: string;
    requiresApproval: boolean;
    templates: Template[];
    statuses: Record<string, string>;
    categories: Record<string, string>;
    log: Paginated<LogRow> | null;
    counts: Record<string, number>;
    optOuts: Paginated<{ id: number; channel: string; address: string; source: string; at: string }> | null;
}

const TABS = [
    ['templates', 'WhatsApp templates'],
    ['log', 'Delivery log'],
    ['opt-outs', 'Opt-outs'],
] as const;

const selectClass = 'border-input bg-background h-11 rounded-md border px-3 text-sm';
const statusVariant = (s: string) =>
    s === 'approved' || s === 'delivered' || s === 'read'
        ? 'success'
        : s === 'rejected' || s === 'failed'
          ? 'danger'
          : s === 'blocked'
            ? 'warning'
            : 'neutral';

function TemplateCard({
    template: t,
    statuses,
    categories,
}: {
    template: Template;
    statuses: Record<string, string>;
    categories: Record<string, string>;
}) {
    const form = useForm({
        body: t.body,
        category: t.category,
        language: t.language,
        status: t.status,
        meta_id: t.metaId ?? '',
        status_note: t.note ?? '',
    });

    return (
        <article className="bg-card space-y-3 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <h2 className="flex-1 font-mono font-semibold">{t.name}</h2>
                <Badge variant={statusVariant(t.status)}>{statuses[t.status]}</Badge>
            </div>
            <label className="block space-y-1">
                <span>Text (keep {t.params.map((p, i) => `{{${i + 1}}} = ${p}`).join(', ')})</span>
                <Textarea rows={3} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
                <InputError message={form.errors.body} />
            </label>
            <div className="grid gap-3 sm:grid-cols-4">
                <label className="space-y-1">
                    <span>Meta category</span>
                    <select
                        className={cn(selectClass, 'w-full')}
                        value={form.data.category}
                        onChange={(e) => form.setData('category', e.target.value)}
                    >
                        {Object.entries(categories).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="space-y-1">
                    <span>Language</span>
                    <Input value={form.data.language} onChange={(e) => form.setData('language', e.target.value)} />
                </label>
                <label className="space-y-1">
                    <span>Status</span>
                    <select className={cn(selectClass, 'w-full')} value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                        {Object.entries(statuses).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="space-y-1">
                    <span>Meta template ID</span>
                    <Input value={form.data.meta_id} onChange={(e) => form.setData('meta_id', e.target.value)} />
                </label>
            </div>
            <label className="block space-y-1">
                <span>Note (for example Meta's reason for a rejection)</span>
                <Input value={form.data.status_note} onChange={(e) => form.setData('status_note', e.target.value)} />
            </label>
            <Button
                size="sm"
                disabled={form.processing}
                onClick={() => form.put(route('platform.admin.messaging.template', t.id), { preserveScroll: true })}
            >
                Save
            </Button>
        </article>
    );
}

/** S6-A2 WhatsApp templates, the delivery log and opt-outs. */
export default function Messaging(props: Props) {
    const { flash } = usePage<SharedData>().props;
    const filter = (key: string, value: string) => {
        const next: Record<string, string> = { ...props.filters, tab: props.tab, [key]: value };
        if (!value) delete next[key];
        router.get('/admin/messaging', next, { preserveState: true, preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Messaging', href: '/admin/messaging' }]}>
            <Head title="Messaging" />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Messaging"
                    description={`WhatsApp driver: ${props.driver}. ${
                        props.requiresApproval
                            ? 'Messages we start use templates Meta approved; others go by SMS.'
                            : 'Test mode: templates are not checked against Meta.'
                    }`}
                />
                <div className="grid gap-3 sm:grid-cols-4">
                    {['sent', 'delivered', 'failed', 'blocked'].map((s) => (
                        <StatTile key={s} label={`${s[0].toUpperCase()}${s.slice(1)} (7 days)`} value={String(props.counts[s] ?? 0)} />
                    ))}
                </div>
                <nav className="-mx-1 flex gap-1 overflow-x-auto border-b" aria-label="Messaging sections">
                    {TABS.map(([k, label]) => (
                        <Link
                            key={k}
                            href={`/admin/messaging?tab=${k}`}
                            className={cn(
                                'shrink-0 px-3 py-2 text-sm whitespace-nowrap',
                                props.tab === k ? 'border-emerald border-b-2 font-semibold' : 'text-muted-foreground',
                            )}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>
                {flash?.status === 'template-saved' && <p className="text-sm text-green-700 dark:text-green-300">Saved.</p>}

                {props.tab === 'templates' && (
                    <div className="space-y-4">
                        <p className="text-muted-foreground text-sm">
                            Create each template with the same name and text in Meta's WhatsApp Manager, then record its status here. Changing the
                            text of an approved template sets it back to draft, because Meta must approve it again.
                        </p>
                        {props.templates.map((t) => (
                            <TemplateCard key={t.id} template={t} statuses={props.statuses} categories={props.categories} />
                        ))}
                    </div>
                )}

                {props.tab === 'log' && props.log && (
                    <div className="space-y-3">
                        <div className="flex flex-wrap gap-2">
                            <select
                                className={selectClass}
                                value={props.filters.channel ?? ''}
                                onChange={(e) => filter('channel', e.target.value)}
                                aria-label="Channel"
                            >
                                <option value="">All channels</option>
                                <option value="whatsapp">WhatsApp</option>
                                <option value="sms">SMS</option>
                            </select>
                            <select
                                className={selectClass}
                                value={props.filters.status ?? ''}
                                onChange={(e) => filter('status', e.target.value)}
                                aria-label="Status"
                            >
                                <option value="">All statuses</option>
                                {['sent', 'delivered', 'read', 'failed', 'blocked'].map((s) => (
                                    <option key={s} value={s}>
                                        {s}
                                    </option>
                                ))}
                            </select>
                            <Input
                                className="max-w-48"
                                placeholder="Number, then Enter"
                                defaultValue={props.filters.q ?? ''}
                                onKeyDown={(e) => e.key === 'Enter' && filter('q', e.currentTarget.value)}
                            />
                        </div>
                        <ul className="divide-y rounded-xl border text-sm">
                            {props.log.data.map((m) => (
                                <li key={m.id} className="space-y-1 p-3">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-mono text-xs">{m.to}</span>
                                        <Badge variant="neutral">{m.channel}</Badge>
                                        {m.template && <span className="text-muted-foreground font-mono text-xs">{m.template}</span>}
                                        <Badge variant={statusVariant(m.status)}>{m.status}</Badge>
                                        <span className="text-muted-foreground ml-auto text-xs">{m.at}</span>
                                    </div>
                                    <p className="text-muted-foreground">{m.body}</p>
                                    {m.reason && <p className="text-xs text-amber-800 dark:text-amber-300">{m.reason}</p>}
                                </li>
                            ))}
                            {props.log.data.length === 0 && <li className="text-muted-foreground p-3">No messages.</li>}
                        </ul>
                        <Pager page={props.log} />
                    </div>
                )}

                {props.tab === 'opt-outs' && props.optOuts && (
                    <div className="space-y-3">
                        <select
                            className={selectClass}
                            value={props.filters.channel ?? ''}
                            onChange={(e) => filter('channel', e.target.value)}
                            aria-label="Channel"
                        >
                            <option value="">All channels</option>
                            <option value="whatsapp">WhatsApp</option>
                            <option value="sms">SMS</option>
                            <option value="email">Email</option>
                        </select>
                        <ul className="divide-y rounded-xl border text-sm">
                            {props.optOuts.data.map((o) => (
                                <li key={o.id} className="flex flex-wrap items-center gap-3 p-3">
                                    <span className="font-mono text-xs">{o.address}</span>
                                    <Badge variant="neutral">{o.channel}</Badge>
                                    <span className="text-muted-foreground text-xs">
                                        by {o.source === 'reply' ? 'replying STOP' : o.source === 'link' ? 'email link' : 'settings'}
                                    </span>
                                    <span className="text-muted-foreground ml-auto text-xs">{o.at}</span>
                                </li>
                            ))}
                            {props.optOuts.data.length === 0 && <li className="text-muted-foreground p-3">Nobody has opted out.</li>}
                        </ul>
                        <Pager page={props.optOuts} />
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
