import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

interface Report {
    id: number;
    url: string | null;
    posters: { name: string; href: string | null }[];
    type: string;
    summary: string;
    reason: string;
    details: string | null;
    reporter: string | null;
    at: string | null;
    overdue: boolean;
    reports: number;
    note: string | null;
}

function Row({ r }: { r: Report }) {
    const [note, setNote] = useState('');
    const [sent, setSent] = useState(false);
    const errors = usePage().props.errors as Record<string, string | undefined>;
    return (
        <article className="bg-card space-y-2 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <Badge variant="info">{r.type}</Badge>
                <span className="flex-1 font-medium">{r.reason}</span>
                {r.reports > 1 && <Badge variant="warning">{r.reports} reports</Badge>}
                {r.overdue && <Badge variant="danger">Over target</Badge>}
                <span className="text-muted-foreground text-xs">{r.at}</span>
            </div>
            <p className="bg-surface rounded p-2 whitespace-pre-line">{r.summary}</p>
            {(r.url || r.posters.length > 0) && (
                <p className="flex flex-wrap gap-x-3 text-xs">
                    {r.url && (
                        <a className="text-primary underline" href={r.url} target="_blank" rel="noreferrer">
                            Open the {r.type.toLowerCase()}
                        </a>
                    )}
                    {r.posters.length > 0 && (
                        <span>
                            Posted by{' '}
                            {r.posters.map((p, i) => (
                                <span key={i}>
                                    {i > 0 && ', '}
                                    {p.href ? (
                                        <a className="text-primary underline" href={p.href}>
                                            {p.name}
                                        </a>
                                    ) : (
                                        p.name
                                    )}
                                </span>
                            ))}
                        </span>
                    )}
                </p>
            )}
            {r.details && <p className="text-muted-foreground">Reporter says: {r.details}</p>}
            {r.note && <p className="text-xs">Decision: {r.note}</p>}
            <div className="flex flex-wrap items-center gap-2">
                <Input
                    className="max-w-80"
                    placeholder="Reason (sent to the owner when removing)"
                    aria-label="Reason (sent to the owner when removing)"
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                />
                <Button
                    size="sm"
                    variant="destructive"
                    disabled={!note.trim()}
                    title={note.trim() ? undefined : 'Write the reason first; the owner is told.'}
                    onClick={() => {
                        setSent(true);
                        router.post(route('platform.admin.moderation.decide', r.id), { decision: 'remove', note }, { preserveScroll: true });
                    }}
                >
                    Remove
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() =>
                        router.post(route('platform.admin.moderation.decide', r.id), { decision: 'dismiss', note }, { preserveScroll: true })
                    }
                >
                    Keep it
                </Button>
            </div>
            {sent && <InputError message={errors.note} />}
        </article>
    );
}

/** S7-A1 Content moderation queue (PT-06). */
export default function Moderation({ status, reports, targetHours }: { status: string; reports: Report[]; targetHours: number }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Moderation', href: '/admin/moderation' }]}>
            <Head title="Moderation" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Content moderation"
                    description={`Reports are handled within ${targetHours} hours. Reported messages go to Cases instead.`}
                />
                <nav className="flex gap-1 border-b" aria-label="Report status">
                    {['open', 'removed', 'dismissed'].map((s) => (
                        <Link
                            key={s}
                            href={`/admin/moderation?status=${s}`}
                            className={cn(
                                'px-3 py-2 text-sm capitalize',
                                status === s ? 'border-emerald border-b-2 font-semibold' : 'text-muted-foreground',
                            )}
                        >
                            {s}
                        </Link>
                    ))}
                </nav>
                {reports.length === 0 && <p className="text-muted-foreground text-sm">Nothing here.</p>}
                {reports.map((r) =>
                    status === 'open' ? (
                        <Row key={r.id} r={r} />
                    ) : (
                        <article key={r.id} className="bg-card space-y-1 rounded-xl border p-4 text-sm">
                            <Badge variant="neutral">{r.type}</Badge> <span>{r.summary}</span>
                            {r.note && <p className="text-xs">Decision: {r.note}</p>}
                        </article>
                    ),
                )}
            </div>
        </AppLayout>
    );
}
