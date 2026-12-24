import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Download, Megaphone, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { askConfirm } from '@/components/app-feedback';
import { NdaGate } from '@/components/challenges/nda-gate';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { plural } from '@/lib/labels';
import { type SharedData } from '@/types';

interface Entry {
    id: number;
    title: string;
    summary: string;
    details: string;
    link: string | null;
    by: string;
    team: string | null;
    submitted: string;
    fingerprint: string;
    status: string;
    pathway: string | null;
    average: number | null;
    judges: number;
    comments: string[];
}
interface Props {
    challenge: {
        slug: string;
        title: string;
        phase: string;
        criteria: { name: string; weight: number }[];
        pathways: string[];
        ndaRequired: boolean;
        ndaText: string | null;
        organisation: { slug: string; name: string };
    };
    ndaAccepted: boolean;
    submissions: Entry[];
    count: number;
    judges: { id: number; name: string; email: string }[];
    pathwayLabels: Record<string, string>;
}
const STATUS: Record<string, ['neutral' | 'info' | 'success' | 'danger', string]> = {
    submitted: ['neutral', 'Entered'],
    shortlisted: ['info', 'Shortlisted'],
    winner: ['success', 'Winner'],
    not_selected: ['danger', 'Not selected'],
};

function Decide({ slug, entry, pathways, labels }: { slug: string; entry: Entry; pathways: string[]; labels: Record<string, string> }) {
    const [pathway, setPathway] = useState(entry.pathway ?? pathways[0] ?? '');
    const [note, setNote] = useState('');
    const send = (status: string) =>
        router.post(
            route('ecosystem.challenges.decide', [slug, entry.id]),
            { status, pathway: status === 'winner' ? pathway : null, pathway_note: note },
            { preserveScroll: true },
        );
    return (
        <div className="space-y-2">
            <div className="flex flex-wrap gap-2">
                <Button size="sm" variant="outline" onClick={() => send('shortlisted')}>
                    Shortlist
                </Button>
                <select
                    aria-label="Pathway"
                    className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                    value={pathway}
                    onChange={(e) => setPathway(e.target.value)}
                >
                    {pathways.map((p) => (
                        <option key={p} value={p}>
                            Next: {labels[p]}
                        </option>
                    ))}
                </select>
                <Button size="sm" onClick={() => send('winner')}>
                    Winner
                </Button>
                <Button size="sm" variant="ghost" onClick={() => send('not_selected')}>
                    Not selected
                </Button>
            </div>
            <Textarea
                aria-label="Note to the winner"
                rows={1}
                placeholder="Note to the winner about the next step (optional)"
                value={note}
                onChange={(e) => setNote(e.target.value)}
            />
        </div>
    );
}

export default function ManageChallenge({ challenge: c, ndaAccepted, submissions, count, judges, pathwayLabels }: Props) {
    const { errors, flash } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const judge = useForm({ email: '' });
    const [open, setOpen] = useState<number | null>(null);

    return (
        <AppLayout
            breadcrumbs={[
                { title: c.organisation.name, href: `/organisations/${c.organisation.slug}/challenges` },
                { title: c.title, href: `/challenges/${c.slug}/manage` },
            ]}
        >
            <Head title={`Entries · ${c.title}`} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Entries and judging"
                    title={c.title}
                    description={`${plural(count, 'entry', 'entries')} · ${c.phase}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href={`/challenges/${c.slug}/edit`}>Edit brief</Link>
                            </Button>
                            {ndaAccepted && (
                                <Button asChild variant="outline">
                                    <a href={route('ecosystem.challenges.export', c.slug)}>
                                        <Download className="size-4" /> Results (CSV)
                                    </a>
                                </Button>
                            )}
                        </div>
                    }
                />
                {flash?.status === 'challenge-closed' && (
                    <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        Entries are closed. Judges have been told they can score now.
                    </p>
                )}
                {c.phase === 'open' && (
                    <section className="bg-card flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4">
                        <div>
                            <h2 className="font-semibold">Close entries early</h2>
                            <p className="text-muted-foreground text-sm">
                                Stop new entries now and start judging. Entrants keep what they sent; this cannot be undone.
                            </p>
                            <InputError message={errors.close} />
                        </div>
                        <Button
                            variant="outline"
                            onClick={async () =>
                                (await askConfirm('Close entries now and start judging?', { destructive: true })) &&
                                router.post(route('ecosystem.challenges.close', c.slug), {}, { preserveScroll: true })
                            }
                        >
                            Close entries and start judging
                        </Button>
                    </section>
                )}
                {flash?.status === 'winners-announced' && (
                    <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        Winners announced. Every entrant has been told.
                    </p>
                )}
                <section className="bg-card space-y-2 rounded-xl border p-4">
                    <h2 className="font-semibold">Judging panel</h2>
                    <p className="text-muted-foreground text-xs">
                        Judges score each criterion from 1 to 10 after entries close. They don't see each other's scores; you see the average.
                    </p>
                    <ul className="text-sm">
                        {judges.map((j) => (
                            <li key={j.id} className="flex items-center gap-2 py-1">
                                <span className="flex-1">
                                    {j.name} <span className="text-muted-foreground">{j.email}</span>
                                </span>
                                <Button
                                    size="icon"
                                    variant="ghost"
                                    aria-label={`Remove ${j.name}`}
                                    onClick={() =>
                                        router.delete(route('ecosystem.challenges.judges.remove', [c.slug, j.id]), { preserveScroll: true })
                                    }
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </li>
                        ))}
                    </ul>
                    <form
                        className="flex flex-wrap gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            judge.post(route('ecosystem.challenges.judges', c.slug), { preserveScroll: true, onSuccess: () => judge.reset() });
                        }}
                    >
                        <Input
                            aria-label="Judge email"
                            type="email"
                            className="max-w-xs"
                            placeholder="Judge's email"
                            value={judge.data.email}
                            onChange={(e) => judge.setData('email', e.target.value)}
                        />
                        <Button type="submit" variant="outline" disabled={!judge.data.email}>
                            Add judge
                        </Button>
                    </form>
                    <InputError message={judge.errors.email} />
                </section>
                {!ndaAccepted ? (
                    <NdaGate slug={c.slug} text={c.ndaText} />
                ) : (
                    <section className="space-y-3">
                        <h2 className="font-semibold">Entries, highest average first</h2>
                        {submissions.length === 0 && <p className="text-muted-foreground text-sm">No entries yet.</p>}
                        {submissions.map((s) => {
                            const [variant, label] = STATUS[s.status] ?? STATUS.submitted;
                            return (
                                <div key={s.id} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="flex-1 font-medium">{s.title}</span>
                                        <span className="font-display text-lg font-semibold">{s.average ?? '–'}</span>
                                        <span className="text-muted-foreground text-xs">/10 from {s.judges} judges</span>
                                        <Badge variant={variant}>
                                            {label}
                                            {s.pathway && ` · ${pathwayLabels[s.pathway]}`}
                                        </Badge>
                                    </div>
                                    <p className="text-muted-foreground text-xs">
                                        {s.by}
                                        {s.team && ` · ${s.team}`} · {s.submitted}
                                    </p>
                                    <p>{s.summary}</p>
                                    <Button size="sm" variant="ghost" onClick={() => setOpen(open === s.id ? null : s.id)}>
                                        {open === s.id ? 'Hide details' : 'Details and decision'}
                                    </Button>
                                    {open === s.id && (
                                        <div className="space-y-3">
                                            <p className="whitespace-pre-line">{s.details}</p>
                                            {s.link && (
                                                <a href={s.link} target="_blank" rel="noopener noreferrer nofollow" className="underline">
                                                    {s.link}
                                                </a>
                                            )}
                                            {s.comments.length > 0 && (
                                                <ul className="bg-muted space-y-1 rounded-md p-2">
                                                    {s.comments.map((cm, i) => (
                                                        <li key={i}>“{cm}”</li>
                                                    ))}
                                                </ul>
                                            )}
                                            <p className="text-muted-foreground font-mono text-xs break-all">Fingerprint {s.fingerprint}</p>
                                            {c.phase === 'judging' && <Decide slug={c.slug} entry={s} pathways={c.pathways} labels={pathwayLabels} />}
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                        {c.phase === 'judging' && (
                            <div className="space-y-1">
                                <Button onClick={() => router.post(route('ecosystem.challenges.announce', c.slug), {}, { preserveScroll: true })}>
                                    <Megaphone className="size-4" /> Announce winners
                                </Button>
                                <InputError message={errors.announce} />
                            </div>
                        )}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
