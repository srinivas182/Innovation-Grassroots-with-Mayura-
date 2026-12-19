import { Head, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';

interface Props {
    categories: Record<string, string>;
    reasons: Record<string, string>;
    questions: { prompt: string; options: string[] }[];
    saved: { category: string | null; reasons: string[]; netWorth: number | null; passedOn: string | null; answers: number[] };
    limit: number | null;
    warnPercent: number;
    results: { correct: boolean; explanation: string }[] | null;
    back: string | null;
}

const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

/** S15.4 Before you invest: investor category, a short knowledge check and an optional net worth. */
export default function InvestorCheck({ categories, reasons, questions, saved, limit, warnPercent, results, back }: Props) {
    const form = useForm<{ category: string; reasons: string[]; net_worth: string; answers: (number | null)[]; back: string | null }>({
        category: saved.category ?? '',
        reasons: saved.reasons,
        net_worth: saved.netWorth === null ? '' : String(saved.netWorth),
        answers: questions.map((_, i) => saved.answers[i] ?? null),
        back,
    });
    const toggle = (key: string) =>
        form.setData('reasons', form.data.reasons.includes(key) ? form.data.reasons.filter((r) => r !== key) : [...form.data.reasons, key]);

    return (
        <AppLayout breadcrumbs={[{ title: 'Before you invest', href: '/investor/check' }]}>
            <Head title="Before you invest" />
            <form
                className="mx-auto w-full max-w-2xl space-y-6 p-4 text-sm md:p-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((d) => ({ ...d, net_worth: d.net_worth === '' ? null : Number(d.net_worth) }));
                    form.post(route('investing.check.store'), { preserveScroll: true });
                }}
            >
                <PageHeader
                    title="Before you invest"
                    description="Unlisted start-ups are high-risk. Tell us what kind of investor you are and answer four short questions; you do this once, before your first investment."
                />
                {saved.passedOn && (
                    <p className="rounded-lg border p-3">You passed the check on {saved.passedOn}. You can update your answers any time.</p>
                )}

                <fieldset className="space-y-2 rounded-xl border p-4">
                    <legend className="px-1 font-semibold">Your investor category</legend>
                    {Object.entries(categories).map(([key, label]) => (
                        <label key={key} className="flex items-start gap-2">
                            <input type="radio" name="category" checked={form.data.category === key} onChange={() => form.setData('category', key)} />
                            {label}
                        </label>
                    ))}
                    <ul className="space-y-1 pl-6">
                        {Object.entries(reasons).map(([key, label]) => (
                            <li key={key}>
                                <label className="flex items-start gap-2">
                                    <input
                                        type="checkbox"
                                        disabled={form.data.category !== 'sophisticated'}
                                        checked={form.data.reasons.includes(key)}
                                        onChange={() => toggle(key)}
                                    />
                                    {label}
                                </label>
                            </li>
                        ))}
                    </ul>
                    <InputError message={form.errors.category ?? form.errors.reasons} />
                </fieldset>

                <fieldset className="space-y-2 rounded-xl border p-4">
                    <legend className="px-1 font-semibold">Your net worth (optional)</legend>
                    <p className="text-muted-foreground">
                        What you own less what you owe, not counting your home. We only use it to warn you when one investment is more than{' '}
                        {warnPercent}% of it. We never block you, and we do not share it.
                    </p>
                    <Input
                        type="number"
                        aria-label="Net worth in rand"
                        className="max-w-56"
                        value={form.data.net_worth}
                        onChange={(e) => form.setData('net_worth', e.target.value)}
                    />
                    {limit !== null && <p className="text-muted-foreground">You will be warned above {zar(limit)} per investment.</p>}
                    <InputError message={form.errors.net_worth} />
                </fieldset>

                <fieldset className="space-y-4 rounded-xl border p-4">
                    <legend className="px-1 font-semibold">Four questions</legend>
                    {questions.map((q, i) => (
                        <div key={i} className="space-y-1">
                            <p className="font-medium">
                                {i + 1}. {q.prompt}
                            </p>
                            {q.options.map((o, j) => (
                                <label key={j} className="flex items-start gap-2">
                                    <input
                                        type="radio"
                                        name={`q${i}`}
                                        checked={form.data.answers[i] === j}
                                        onChange={() =>
                                            form.setData(
                                                'answers',
                                                form.data.answers.map((a, k) => (k === i ? j : a)),
                                            )
                                        }
                                    />
                                    {o}
                                </label>
                            ))}
                            {results?.[i] && (
                                <p className={results[i].correct ? 'text-muted-foreground' : 'text-destructive'}>
                                    {results[i].correct ? 'Right. ' : 'Not quite. '}
                                    {results[i].explanation}
                                </p>
                            )}
                        </div>
                    ))}
                    <InputError message={form.errors.answers} />
                </fieldset>

                <Button type="submit" disabled={form.processing}>
                    {back ? 'Save and go back to the investment' : 'Save'}
                </Button>
            </form>
        </AppLayout>
    );
}
