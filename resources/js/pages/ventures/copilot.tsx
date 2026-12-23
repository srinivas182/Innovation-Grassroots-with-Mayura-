import { Head, useForm, usePage } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { VentureTabs } from '@/components/ventures/venture-tabs';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Draft {
    id: number;
    kind: string;
    purpose: string;
    status: string;
    text: string;
    numbers: string | null;
    at: string | null;
}
type DraftForm = { kind: string; notes: string; price: string; customers: string; growth: string; fixed_costs: string; cost_per_customer: string };
const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

function DraftCard({ slug, draft }: { slug: string; draft: Draft }) {
    const form = useForm({ decision: 'accept', text: draft.text });
    const send = (decision: string) => {
        form.transform((d) => ({ ...d, decision }));
        form.post(route('ventures.copilot.decide', [slug, draft.id]), { preserveScroll: true });
    };
    const isSection = draft.purpose.startsWith('copilot.section.');

    return (
        <li className="bg-card space-y-2 rounded-xl border p-4">
            <div className="flex flex-wrap items-center gap-2">
                <span className="flex-1 font-medium">{draft.kind}</span>
                <Badge variant={draft.status === 'draft' ? 'warning' : draft.status === 'approved' ? 'success' : 'neutral'}>
                    {draft.status === 'draft' ? 'Needs your check' : draft.status === 'approved' ? 'Accepted' : 'Discarded'}
                </Badge>
                <span className="text-muted-foreground text-xs">{draft.at}</span>
            </div>
            {draft.numbers && <pre className="bg-muted overflow-x-auto rounded-md p-2 text-xs">{draft.numbers}</pre>}
            {draft.status === 'draft' ? (
                <>
                    <Textarea
                        aria-label={`Edit ${draft.kind}`}
                        rows={8}
                        value={form.data.text}
                        onChange={(e) => form.setData('text', e.target.value)}
                    />
                    <p className="text-muted-foreground text-xs">Check every fact and replace anything in [add: ...] before you accept.</p>
                    <div className="flex gap-2">
                        <Button size="sm" onClick={() => send('accept')} disabled={form.processing}>
                            {isSection ? 'Accept and put in my pitch' : 'Accept'}
                        </Button>
                        <Button size="sm" variant="outline" onClick={() => send('discard')}>
                            Discard
                        </Button>
                    </div>
                </>
            ) : (
                draft.status === 'approved' && <p className="text-sm whitespace-pre-line">{draft.text}</p>
            )}
        </li>
    );
}

export default function Copilot({
    venture,
    sections,
    drafts,
}: {
    venture: { slug: string; name: string };
    sections: { key: string; label: string }[];
    drafts: Draft[];
}) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm<DraftForm>({
        kind: `section.${sections[0]?.key ?? 'problem'}`,
        notes: '',
        price: '',
        customers: '',
        growth: '10',
        fixed_costs: '',
        cost_per_customer: '',
    });
    const forecast = form.data.kind === 'forecast';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Ventures', href: '/ventures' },
                { title: venture.name, href: `/ventures/${venture.slug}/copilot` },
            ]}
        >
            <Head title={`AI copilot · ${venture.name}`} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="AI copilot"
                    title={venture.name}
                    description="A first draft to start from. You check, edit and accept it. Nothing is shared until you do."
                />
                <VentureTabs slug={venture.slug} current="copilot" />
                {flash?.status === 'section-updated' && (
                    <p className="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">
                        Added to your pitch.
                    </p>
                )}
                <form
                    className="bg-card space-y-3 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('ventures.copilot.draft', venture.slug), { preserveScroll: true, onSuccess: () => form.reset('notes') });
                    }}
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="kind">What should we draft?</Label>
                        <select id="kind" className={selectClass} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                            {sections.map((s) => (
                                <option key={s.key} value={`section.${s.key}`}>
                                    Pitch section: {s.label}
                                </option>
                            ))}
                            <option value="plan">One-page business plan</option>
                            <option value="forecast">12-month forecast</option>
                        </select>
                    </div>
                    {forecast && (
                        <div className="grid gap-3 sm:grid-cols-2">
                            {(
                                [
                                    ['price', 'Price per customer per month (R)'],
                                    ['customers', 'Customers in month 1'],
                                    ['growth', 'Growth per month (%)'],
                                    ['fixed_costs', 'Fixed costs per month (R)'],
                                    ['cost_per_customer', 'Cost per customer per month (R)'],
                                ] as const
                            ).map(([k, label]) => (
                                <div key={k} className="grid gap-1.5">
                                    <Label htmlFor={k}>{label}</Label>
                                    <Input
                                        id={k}
                                        type="number"
                                        inputMode="decimal"
                                        value={form.data[k]}
                                        onChange={(e) => form.setData(k, e.target.value)}
                                    />
                                    <InputError message={form.errors[k]} />
                                </div>
                            ))}
                            <p className="text-muted-foreground text-xs sm:col-span-2">We calculate the numbers. The AI only explains them.</p>
                        </div>
                    )}
                    <div className="grid gap-1.5">
                        <Label htmlFor="notes">Anything to include? (optional)</Label>
                        <Textarea id="notes" rows={3} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                    </div>
                    <InputError message={form.errors.kind} />
                    <Button type="submit" disabled={form.processing}>
                        <Sparkles className="size-4" /> {form.processing ? 'Drafting…' : 'Draft it'}
                    </Button>
                </form>
                <section className="space-y-3">
                    <h2 className="font-semibold">Drafts</h2>
                    {drafts.length === 0 && <p className="text-muted-foreground text-sm">No drafts yet.</p>}
                    <ul className="space-y-3">
                        {drafts.map((d) => (
                            <DraftCard key={d.id} slug={venture.slug} draft={d} />
                        ))}
                    </ul>
                </section>
            </div>
        </AppLayout>
    );
}
