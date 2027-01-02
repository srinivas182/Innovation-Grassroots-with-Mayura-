import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect } from 'react';

import { NdaGate } from '@/components/challenges/nda-gate';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { FormSteps, StepReview } from '@/components/ux/form-steps';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';

interface Entry {
    id: number;
    title: string;
    summary: string;
    details: string;
    link: string | null;
    myScores: number[] | null;
    myComment: string | null;
}
interface Props {
    challenge: {
        slug: string;
        title: string;
        phase: string;
        criteria: { name: string; weight: number }[];
        ndaRequired: boolean;
        ndaText: string | null;
        closes: string;
        closesAt?: string;
        organisation?: string;
    };
    ndaAccepted: boolean;
    submissions: Entry[];
}

function ScoreCard({ slug, entry, criteria, open }: { slug: string; entry: Entry; criteria: Props['challenge']['criteria']; open: boolean }) {
    const form = useForm({ scores: entry.myScores ?? criteria.map(() => 0), comment: entry.myComment ?? '' });
    const complete = form.data.scores.every((s) => s >= 1);
    return (
        <li className="bg-card space-y-3 rounded-xl border p-4 text-sm">
            <div className="flex items-center gap-2">
                <span className="flex-1 font-medium">{entry.title}</span>
                {entry.myScores && <Badge variant="success">Scored</Badge>}
            </div>
            <p>{entry.summary}</p>
            <details>
                <summary className="cursor-pointer underline">Full entry</summary>
                <p className="mt-2 whitespace-pre-line">{entry.details}</p>
                {entry.link && (
                    <a href={entry.link} target="_blank" rel="noopener noreferrer nofollow" className="underline">
                        {entry.link}
                    </a>
                )}
            </details>
            {open && (
                <form
                    className="space-y-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('ecosystem.judging.score', [slug, entry.id]), { preserveScroll: true });
                    }}
                >
                    <FormSteps
                        label={entry.title}
                        errors={form.errors as Record<string, string>}
                        steps={[
                            ...criteria.map((c, i) => ({
                                title: c.name,
                                fields: [`scores.${i}`],
                                ready: form.data.scores[i] >= 1,
                                content: (
                                    <fieldset className="space-y-2">
                                        <legend className="text-sm">
                                            Score <span className="font-semibold">{c.name}</span> from 1 (weak) to 10 (excellent)
                                            <span className="text-muted-foreground"> · counts {c.weight}%</span>
                                        </legend>
                                        <div className="grid grid-cols-5 gap-2 sm:grid-cols-10">
                                            {Array.from({ length: 10 }, (_, k) => k + 1).map((n) => (
                                                <button
                                                    key={n}
                                                    type="button"
                                                    aria-label={`${c.name}: ${n}`}
                                                    aria-pressed={form.data.scores[i] === n}
                                                    onClick={() =>
                                                        form.setData(
                                                            'scores',
                                                            form.data.scores.map((s, j) => (j === i ? n : s)),
                                                        )
                                                    }
                                                    className={cn(
                                                        'h-11 rounded-lg border text-sm font-medium',
                                                        form.data.scores[i] === n ? 'border-[#0b7f67] bg-[#0b7f67] text-white' : 'bg-background',
                                                    )}
                                                >
                                                    {n}
                                                </button>
                                            ))}
                                        </div>
                                    </fieldset>
                                ),
                            })),
                            {
                                title: 'Comment',
                                fields: ['comment'],
                                content: (
                                    <Textarea
                                        aria-label="Comment"
                                        rows={3}
                                        placeholder="Comment for the organisation (optional)"
                                        value={form.data.comment}
                                        onChange={(e) => form.setData('comment', e.target.value)}
                                    />
                                ),
                            },
                        ]}
                        review={<StepReview rows={criteria.map((c, i) => [c.name, form.data.scores[i] ? `${form.data.scores[i]} / 10` : ''])} />}
                        submit={
                            <Button type="submit" disabled={!complete || form.processing}>
                                {entry.myScores ? 'Update scores' : 'Save scores'}
                            </Button>
                        }
                    />
                    <InputError message={(form.errors as Record<string, string>).scores} />
                </form>
            )}
        </li>
    );
}

export default function JudgeChallenge({ challenge: c, ndaAccepted, submissions }: Props) {
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const open = c.phase === 'judging';
    // S69 Mohit 2 Jan: a judge who opened this page before entries closed sees scoring appear without reloading.
    useEffect(() => {
        if (c.phase !== 'open' && c.phase !== 'upcoming') return;
        const timer = window.setInterval(() => router.reload({ only: ['challenge', 'submissions'] }), 30000);
        return () => window.clearInterval(timer);
    }, [c.phase]);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Judging', href: '/judging' },
                { title: c.title, href: `/judging/${c.slug}` },
            ]}
        >
            <Head title={`Judge · ${c.title}`} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Judging"
                    title={c.title}
                    description={
                        open
                            ? 'Score every entry from 1 to 10 on each criterion. Other judges cannot see your scores.'
                            : c.phase === 'closed'
                              ? 'Judging is finished and the winners have been announced. Your scores are kept below.'
                              : `Scoring opens when entries close: ${c.closesAt ?? c.closes} (South African time), or earlier if ${c.organisation ?? 'the organiser'} closes entries and starts judging. You will get a notification when you can score. Until then you can read every entry below.`
                    }
                />
                <InputError message={errors.scores} />
                {!ndaAccepted ? (
                    <NdaGate slug={c.slug} text={c.ndaText} />
                ) : (
                    <ul className="space-y-3">
                        {submissions.map((s) => (
                            <ScoreCard key={s.id} slug={c.slug} entry={s} criteria={c.criteria} open={open} />
                        ))}
                        {submissions.length === 0 && <p className="text-muted-foreground text-sm">No entries yet.</p>}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
