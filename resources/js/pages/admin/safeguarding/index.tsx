import { Head, Link, useForm } from '@inertiajs/react';
import { LifeBuoy } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

interface Case {
    id: number;
    source: string;
    reason: string;
    details: string | null;
    involvesMinor: boolean;
    reporter: string | null;
    author: string | null;
    message: string | null;
    conversationId: number | null;
    waiting: string;
    overdue: boolean;
}

function Resolve({ id }: { id: number }) {
    const form = useForm<{ outcome: string; resolution: string }>({ outcome: 'resolved', resolution: '' });
    const send = (outcome: string) => {
        form.transform((d) => ({ ...d, outcome }));
        form.post(route('platform.admin.safeguarding.resolve', id), { preserveScroll: true });
    };
    return (
        <div className="space-y-2">
            <Textarea
                rows={2}
                aria-label="What was done"
                placeholder="What was done"
                value={form.data.resolution}
                onChange={(e) => form.setData('resolution', e.target.value)}
            />
            <InputError message={form.errors.resolution} />
            <div className="flex flex-wrap gap-2">
                <Button size="sm" onClick={() => send('resolved')}>
                    Resolved
                </Button>
                <Button size="sm" variant="destructive" onClick={() => send('escalated')}>
                    Escalate
                </Button>
                <Button size="sm" variant="outline" onClick={() => send('dismissed')}>
                    Dismiss
                </Button>
            </div>
        </div>
    );
}

export default function Safeguarding({ cases }: { cases: Case[] }) {
    const [open, setOpen] = useState<number | null>(null);

    return (
        <AppLayout breadcrumbs={[{ title: 'Safeguarding', href: '/admin/safeguarding' }]}>
            <Head title="Safeguarding" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Safeguarding cases"
                    description="Cases involving under-18s first. Target: every case handled within 24 hours."
                />
                {cases.length === 0 ? (
                    <EmptyState icon={LifeBuoy} title="No open cases" description="Reports and automatically flagged messages appear here." />
                ) : (
                    <ul className="space-y-3">
                        {cases.map((c) => (
                            <li key={c.id} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-semibold">Case #{c.id}</span>
                                    {c.involvesMinor && <Badge variant="danger">Under-18</Badge>}
                                    <Badge variant="neutral">{c.reason.replace(/_/g, ' ')}</Badge>
                                    <Badge variant="info">{c.source}</Badge>
                                    <span className={c.overdue ? 'ml-auto font-medium text-red-700' : 'text-muted-foreground ml-auto'}>
                                        {c.waiting}
                                    </span>
                                </div>
                                {c.message && (
                                    <blockquote className="bg-muted rounded-md p-3">
                                        <span className="font-medium">{c.author}:</span> {c.message}
                                    </blockquote>
                                )}
                                {c.details && <p>Reporter note: {c.details}</p>}
                                {c.reporter && <p className="text-muted-foreground text-xs">Reported by {c.reporter}</p>}
                                <div className="flex gap-2">
                                    {c.conversationId && (
                                        <Button asChild size="sm" variant="outline">
                                            <Link href={`/messages/${c.conversationId}`}>Open conversation</Link>
                                        </Button>
                                    )}
                                    <Button size="sm" variant="ghost" onClick={() => setOpen(open === c.id ? null : c.id)}>
                                        {open === c.id ? 'Close' : 'Handle case'}
                                    </Button>
                                </div>
                                {open === c.id && <Resolve id={c.id} />}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
