import { BadgeCheck, PlayCircle } from 'lucide-react';

import { pretty } from '@/components/teams/team-fields';
import { Badge } from '@/components/ui/badge';
import { ProgressBar } from '@/components/ui/progress-bar';

export interface Listing {
    name: string;
    tagline: string | null;
    description: string | null;
    sector: string | null;
    stage: string;
    province: string | null;
    website: string | null;
    registered: boolean;
    sections: { key: string; label: string; text: string }[];
    deal: { type: string; amount: number | null; terms: Record<string, number>; useOfFunds: { label: string; amount: number }[] } | null;
    videos: string[];
    readiness: number;
    mentorship: {
        mentor: string | null;
        since: string | null;
        sessions: number;
        lastSession: string | null;
        messages: number;
        approvedToPitch?: boolean;
        approvalNote?: string | null;
    };
    dataRoom: { done: number; total: number };
    review: { grade: string | null; gradeLabel: string | null; thesis: string | null; date: string | null } | null;
    pilots?: PilotResult[];
    supplierReady?: boolean;
    recordings?: { title: string; url: string; date: string }[];
}

export interface PilotResult {
    title: string;
    organisation: string;
    outcome: string | null;
    outcomeLabel: string | null;
    summary: string | null;
    measures: { label: string; value: string }[];
    rating: number | null;
    comment: string | null;
    completedOn: string | null;
}

/** A finished pilot as the organisation recorded it. */
export function PilotResultCard({ pilot: p }: { pilot: PilotResult }) {
    return (
        <div className="bg-card space-y-2 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-baseline gap-2">
                <p className="flex-1 font-semibold">
                    {p.title} · {p.organisation}
                </p>
                <Badge variant={p.outcome === 'succeeded' ? 'success' : p.outcome === 'partly' ? 'warning' : 'neutral'}>{p.outcomeLabel}</Badge>
            </div>
            {p.summary && <p className="whitespace-pre-line">{p.summary}</p>}
            {p.measures.length > 0 && (
                <dl className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    {p.measures.map((m) => (
                        <div key={m.label} className="bg-surface rounded-lg p-2">
                            <dt className="text-muted-foreground text-xs">{m.label}</dt>
                            <dd className="font-semibold">{m.value}</dd>
                        </div>
                    ))}
                </dl>
            )}
            {p.rating !== null && (
                <p className="text-muted-foreground text-xs">
                    {p.organisation} rated the venture {p.rating} out of 5{p.comment ? `: “${p.comment}”` : ''} · {p.completedOn}
                </p>
            )}
        </div>
    );
}
const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

/** A pitch as investors see it. */
export function ListingCard({ listing: l }: { listing: Listing }) {
    return (
        <article className="space-y-6">
            <header className="space-y-2">
                <h1 className="font-display text-3xl font-semibold">{l.name}</h1>
                {l.tagline && <p className="text-lg">{l.tagline}</p>}
                <div className="flex flex-wrap gap-2">
                    <Badge variant="info">{pretty(l.stage)}</Badge>
                    {l.sector && <Badge variant="neutral">{pretty(l.sector)}</Badge>}
                    {l.province && <Badge variant="neutral">{pretty(l.province)}</Badge>}
                    {l.registered && <Badge variant="success">CIPC registered</Badge>}
                    {l.review?.grade && <Badge variant="success">Checked · risk grade {l.review.grade}</Badge>}
                    {l.supplierReady && <Badge variant="success">Supplier ready</Badge>}
                </div>
            </header>
            <div className="grid gap-4 md:grid-cols-3">
                <div className="bg-card space-y-2 rounded-xl border p-4">
                    <p className="text-muted-foreground text-xs">Readiness</p>
                    <p className="font-display text-2xl font-semibold">{l.readiness}</p>
                    <ProgressBar value={l.readiness} label="Readiness" />
                </div>
                <div className="bg-card space-y-1 rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground text-xs">Mentored</p>
                    {l.mentorship.mentor ? (
                        <>
                            <p className="flex items-center gap-1 font-semibold">
                                <BadgeCheck className="text-emerald size-4" /> {l.mentorship.mentor}
                            </p>
                            <p className="text-muted-foreground text-xs">
                                Since {l.mentorship.since} · {l.mentorship.sessions} sessions
                            </p>
                        </>
                    ) : (
                        <p>No mentor on record</p>
                    )}
                </div>
                <div className="bg-card space-y-1 rounded-xl border p-4 text-sm">
                    <p className="text-muted-foreground text-xs">Data room</p>
                    <p className="font-semibold">
                        {l.dataRoom.done} of {l.dataRoom.total} documents
                    </p>
                </div>
            </div>
            {l.deal && (
                <section className="bg-surface space-y-2 rounded-xl border p-4">
                    <h2 className="font-semibold">The deal</h2>
                    <p className="text-sm">
                        {l.deal.type}
                        {l.deal.amount !== null && ` · raising ${zar(l.deal.amount)}`}
                    </p>
                    {l.deal.useOfFunds.length > 0 && (
                        <ul className="text-muted-foreground text-sm">
                            {l.deal.useOfFunds.map((u) => (
                                <li key={u.label}>
                                    {u.label}: {zar(u.amount)}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            )}
            {l.mentorship.approvalNote && (
                <section className="bg-card space-y-1 rounded-xl border p-4">
                    <h2 className="flex items-center gap-1 font-semibold">
                        <BadgeCheck className="text-emerald size-4" /> Approved by their mentor, {l.mentorship.mentor}
                    </h2>
                    <p className="text-sm whitespace-pre-line">{l.mentorship.approvalNote}</p>
                </section>
            )}
            {l.review?.thesis && (
                <section className="space-y-2 rounded-xl border border-emerald-300 bg-emerald-50 p-4">
                    <h2 className="font-semibold">Why we listed it</h2>
                    <p className="text-sm whitespace-pre-line">{l.review.thesis}</p>
                    <p className="text-muted-foreground text-xs">
                        {l.review.gradeLabel} · checked {l.review.date}
                    </p>
                </section>
            )}
            {l.recordings && l.recordings.length > 0 && (
                <section className="space-y-2">
                    <h2 className="font-semibold">Demo-day recordings</h2>
                    <ul className="space-y-1 text-sm">
                        {l.recordings.map((r) => (
                            <li key={r.url}>
                                <a className="underline" href={r.url} target="_blank" rel="noopener noreferrer">
                                    {r.title}
                                </a>{' '}
                                <span className="text-muted-foreground">· {r.date}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            {l.pilots && l.pilots.length > 0 && (
                <section className="space-y-2">
                    <h2 className="font-semibold">Pilot results</h2>
                    {l.pilots.map((p) => (
                        <PilotResultCard key={`${p.title}-${p.completedOn}`} pilot={p} />
                    ))}
                </section>
            )}
            {l.sections.map((s) => (
                <section key={s.key} className="space-y-1">
                    <h2 className="font-semibold">{s.label}</h2>
                    <p className="text-sm leading-relaxed whitespace-pre-line">{s.text}</p>
                </section>
            ))}
            {l.videos.length > 0 && (
                <section className="space-y-1">
                    <h2 className="font-semibold">Videos</h2>
                    {l.videos.map((v) => (
                        <a key={v} href={v} target="_blank" rel="noopener noreferrer" className="flex items-center gap-2 text-sm underline">
                            <PlayCircle className="size-4" /> {v}
                        </a>
                    ))}
                </section>
            )}
        </article>
    );
}
