import { Head, Link, router, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

import { type CaseRow } from './index';

interface CaseDetail extends CaseRow {
    reporterEmail: string | null;
    otherParty: string | null;
    resolution: string | null;
    notes: { id: number; kind: string; body: string; by: string | null; at: string }[];
}

export default function CaseShow({ case: c }: { case: CaseDetail }) {
    const note = useForm({ body: '' });
    const close = useForm({ outcome: 'resolved', resolution: '' });
    const active = ['open', 'in_progress', 'escalated'].includes(c.status);
    const opts = { preserveScroll: true };
    const closeAs = (outcome: string) => {
        close.transform((d) => ({ ...d, outcome }));
        close.post(route('platform.admin.cases.close', c.id), opts);
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Cases', href: '/admin/cases' },
                { title: `#${c.id}`, href: `/admin/cases/${c.id}` },
            ]}
        >
            <Head title={`Case #${c.id}`} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow={c.kindLabel} title={`#${c.id} ${c.subject ?? c.reason}`} description={c.reason} />
                <div className="flex flex-wrap gap-2">
                    <Badge variant={active ? 'info' : 'neutral'}>{c.status.charAt(0).toUpperCase() + c.status.slice(1).replace('_', ' ')}</Badge>
                    {c.involvesMinor && <Badge variant="danger">Under-18</Badge>}
                    {c.overdue && <Badge variant="danger">Overdue</Badge>}
                    <Badge variant="neutral">{c.assignee ? `With ${c.assignee}` : 'Not assigned'}</Badge>
                </div>
                <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                    {c.reporter && (
                        <p>
                            From <span className="font-medium">{c.reporter}</span> {c.reporterEmail && `(${c.reporterEmail})`}
                        </p>
                    )}
                    {c.otherParty && <p>About: {c.otherParty}</p>}
                    {c.message && (
                        <blockquote className="bg-muted rounded-md p-3">
                            <span className="font-medium">{c.author}:</span> {c.message}
                        </blockquote>
                    )}
                    {c.details && <p className="whitespace-pre-line">{c.details}</p>}
                    {c.kind === 'popia' && active && (
                        <p className="rounded-md bg-amber-50 p-2 text-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                            {c.reason === 'Copy of my data'
                                ? 'Resolving this prepares a full copy of the person’s data for them to download.'
                                : 'Resolving this deletes the person’s details and closes their account. This cannot be undone.'}
                        </p>
                    )}
                    <div className="flex flex-wrap gap-2 pt-1">
                        {c.conversationId && (
                            <Button asChild size="sm" variant="outline">
                                <Link href={`/messages/${c.conversationId}`}>Open conversation</Link>
                            </Button>
                        )}
                        {active && (
                            <Button size="sm" variant="outline" onClick={() => router.post(route('platform.admin.cases.assign', c.id), {}, opts)}>
                                Take this case
                            </Button>
                        )}
                    </div>
                </section>
                {active ? (
                    <section className="space-y-3">
                        <form
                            className="space-y-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                note.post(route('platform.admin.cases.note', c.id), { ...opts, onSuccess: () => note.reset() });
                            }}
                        >
                            <Textarea
                                rows={2}
                                aria-label="Note"
                                placeholder="Add a note (staff only)"
                                value={note.data.body}
                                onChange={(e) => note.setData('body', e.target.value)}
                            />
                            <InputError message={note.errors.body} />
                            <div className="flex gap-2">
                                <Button size="sm" type="submit" variant="outline" disabled={!note.data.body}>
                                    Add note
                                </Button>
                                <Button
                                    size="sm"
                                    type="button"
                                    variant="destructive"
                                    disabled={!note.data.body}
                                    onClick={() =>
                                        note.post(route('platform.admin.cases.escalate', c.id), { ...opts, onSuccess: () => note.reset() })
                                    }
                                >
                                    Escalate to administrators
                                </Button>
                            </div>
                        </form>
                        <div className="bg-card space-y-2 rounded-xl border p-4">
                            <Textarea
                                rows={3}
                                aria-label="Outcome"
                                placeholder={c.kind === 'safeguarding' ? 'What was done' : 'Outcome (sent to the person)'}
                                value={close.data.resolution}
                                onChange={(e) => close.setData('resolution', e.target.value)}
                            />
                            <InputError message={close.errors.resolution} />
                            <div className="flex gap-2">
                                <Button size="sm" onClick={() => closeAs('resolved')} disabled={close.processing}>
                                    Resolve
                                </Button>
                                <Button size="sm" variant="outline" onClick={() => closeAs('dismissed')} disabled={close.processing}>
                                    Dismiss
                                </Button>
                            </div>
                        </div>
                    </section>
                ) : (
                    c.resolution && <p className="bg-muted rounded-md p-3 text-sm">Outcome: {c.resolution}</p>
                )}
                {c.notes.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">History</h2>
                        <ol className="space-y-2 text-sm">
                            {c.notes.map((n) => (
                                <li key={n.id} className="border-l-2 pl-3">
                                    <p className="text-muted-foreground text-xs">
                                        {n.at} · {n.by ?? 'System'} · {n.kind}
                                    </p>
                                    <p className="whitespace-pre-line">{n.body}</p>
                                </li>
                            ))}
                        </ol>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
