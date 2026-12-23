import { Link, router, usePage } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';

export interface HomeMentor {
    id: number;
    name: string;
    headline: string | null;
    province: string | null;
    match: { score: number; reasons: string[] };
    accepting: boolean;
    status: string | null;
    canApply: boolean;
    quick: boolean;
}

export interface HomeMentorMatches {
    mentors: HomeMentor[];
    pitch: string;
    open: number;
    maxOpen: number;
}

const STATUS: Record<string, string> = {
    open: 'Applied',
    question: 'Mentor asked a question',
    waitlisted: 'On the waitlist',
    declined: 'Declined',
    withdrawn: 'Closed',
    expired: 'No reply in time',
    lapsed: 'No reply in time',
};

const initials = (name: string) =>
    name
        .split(' ')
        .map((p) => p[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();

/** QA 23 Dec: the three best-matching mentors on a student's home page, with one-click apply. */
export function HomeMentorMatchesCard({ data }: { data: HomeMentorMatches }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [busy, setBusy] = useState<number | null>(null);
    const full = data.open >= data.maxOpen;

    const apply = (m: HomeMentor) => {
        setBusy(m.id);
        router.post(route('mentorship.for-you.apply', m.id), { pitch: data.pitch }, { preserveScroll: true, onFinish: () => setBusy(null) });
    };

    return (
        <section aria-labelledby="home-mentors-h" className="bg-card rounded-2xl border p-4 md:p-5">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="home-mentors-h" className="text-lg font-semibold">
                    Mentors who match your idea
                </h2>
                <Link href="/mentors/for-you" className="text-primary text-sm font-medium underline">
                    See all mentors
                </Link>
            </div>
            <p className="text-muted-foreground mt-1 text-sm">
                Vetted by HQ. Apply to up to {data.maxOpen} at a time ({data.open} of {data.maxOpen} used).
            </p>
            {errors.apply && <p className="mt-2 text-sm text-red-700 dark:text-red-300">{errors.apply}</p>}

            {data.mentors.length === 0 ? (
                <p className="mt-4 rounded-lg bg-slate-50 p-4 text-sm text-slate-900 dark:bg-white/5 dark:text-slate-200">
                    No vetted mentor matches your idea yet. We will tell you as soon as one joins.
                </p>
            ) : (
                <ul className="mt-4 grid gap-3 md:grid-cols-3">
                    {data.mentors.map((m) => (
                        <li key={m.id} className="flex flex-col gap-3 rounded-xl border p-4">
                            <div className="flex items-start gap-3">
                                <span
                                    className="bg-primary/10 flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold text-[#0b5f46] dark:text-emerald-200"
                                    aria-hidden
                                >
                                    {initials(m.name)}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold">{m.name}</p>
                                    {m.headline && <p className="text-muted-foreground text-sm">{m.headline}</p>}
                                </div>
                                <span className="shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                                    {m.match.score}% match
                                </span>
                            </div>
                            {m.match.reasons.length > 0 && (
                                <ul className="space-y-1 text-sm">
                                    {m.match.reasons.slice(0, 2).map((r) => (
                                        <li key={r} className="flex items-center gap-2">
                                            <Sparkles className="text-primary size-3.5 shrink-0" aria-hidden /> {r}
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <div className="mt-auto">
                                {m.status === 'question' ? (
                                    <Button asChild className="w-full">
                                        <Link href="/mentors/for-you#your-applications">Answer the mentor's question</Link>
                                    </Button>
                                ) : m.status && STATUS[m.status] ? (
                                    <p className="text-sm font-medium">{STATUS[m.status]}</p>
                                ) : !m.accepting ? (
                                    <p className="text-muted-foreground text-sm">Not taking new teams right now</p>
                                ) : m.canApply && m.quick && !full ? (
                                    <Button className="w-full" onClick={() => apply(m)} disabled={busy !== null}>
                                        {busy === m.id ? 'Applying…' : 'Apply'}
                                    </Button>
                                ) : (
                                    <Button asChild variant="outline" className="w-full">
                                        <Link href="/mentors/for-you">{full ? 'See your applications' : 'Read terms and apply'}</Link>
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
