import { useForm } from '@inertiajs/react';
import { Check, Lightbulb, Wrench } from 'lucide-react';
import { useState } from 'react';

import { categoryLook, IdeaCard } from '@/components/ideas/idea-card';
import { Button } from '@/components/ui/button';
import { label } from '@/lib/labels';
import { cn } from '@/lib/utils';

import { IdeaForm, type IdeaFields } from './form';

const STEPS = ['Category', 'Describe it', 'Check and save'];

/**
 * S55 Listing an idea in three short steps: pick the category and shelf, describe it, then check the buyer's view and save.
 * Registering, the ownership declaration and the listing fee follow on the idea's own page.
 */
export function IdeaWizard({ sectors, deals }: { sectors: string[]; deals: Record<string, string> }) {
    const [step, setStep] = useState(0);
    const form = useForm<IdeaFields>({
        title: '',
        teaser: '',
        problem: '',
        body: '',
        sector: '',
        deal: 'either',
        asking_price: '',
        readiness: 'idea',
    });
    const canNext =
        step === 0
            ? form.data.sector !== ''
            : step === 1
              ? form.data.title.length > 2 && form.data.teaser.length >= 40 && form.data.body.length >= 200
              : true;
    const preview = {
        slug: 'preview',
        title: form.data.title || 'Your title',
        teaser: form.data.teaser || 'Your teaser shows here.',
        sector: form.data.sector ? label(form.data.sector) : 'Category',
        sectorSlug: form.data.sector,
        deal: deals[form.data.deal] ?? form.data.deal,
        askingPrice: form.data.asking_price ? Number(form.data.asking_price) : null,
        registeredOn: null,
        kind: form.data.readiness,
        readiness: form.data.readiness === 'prototype' ? 'Prototype built' : 'Idea only',
        featured: false,
        prototypeChecked: false,
        certified: false,
    };

    return (
        <section className="bg-card space-y-4 rounded-2xl border p-4 md:p-5" aria-labelledby="new-idea">
            <h2 id="new-idea" className="text-lg font-semibold">
                Sell an idea or a prototype
            </h2>
            <ol className="flex gap-2 text-xs font-medium" aria-label="Steps">
                {STEPS.map((s, i) => (
                    <li
                        key={s}
                        aria-current={i === step ? 'step' : undefined}
                        className={cn(
                            'flex flex-1 items-center gap-1.5 rounded-full border px-3 py-1.5',
                            i === step
                                ? 'border-[#0b5f46] bg-[#0b5f46] text-white'
                                : i < step
                                  ? 'border-emerald-300 text-emerald-800 dark:text-emerald-200'
                                  : 'text-muted-foreground',
                        )}
                    >
                        {i < step ? <Check className="size-3.5" aria-hidden="true" /> : <span aria-hidden="true">{i + 1}</span>}
                        <span className="truncate">{s}</span>
                    </li>
                ))}
            </ol>

            {step === 0 && (
                <div className="space-y-4">
                    <fieldset className="grid gap-2 sm:grid-cols-2">
                        <legend className="mb-2 text-sm font-medium">What are you selling?</legend>
                        {[
                            ['idea', Lightbulb, 'An idea', 'Not built yet. You sell the idea and how it would work.'],
                            ['prototype', Wrench, 'A working prototype', 'Built and tested. You will add a photo, video or report.'],
                        ].map(([key, Icon, title, text]) => {
                            const I = Icon as typeof Lightbulb;
                            return (
                                <label
                                    key={key as string}
                                    className={cn(
                                        'flex cursor-pointer gap-3 rounded-xl border p-3 text-sm',
                                        form.data.readiness === key && 'border-[#0b5f46] ring-2 ring-[#0b5f46]/30',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="readiness"
                                        className="sr-only"
                                        checked={form.data.readiness === key}
                                        onChange={() => form.setData('readiness', key as string)}
                                    />
                                    <I className="mt-0.5 size-5 shrink-0 text-[#0b5f46]" aria-hidden="true" />
                                    <span>
                                        <span className="block font-semibold">{title as string}</span>
                                        <span className="text-muted-foreground">{text as string}</span>
                                    </span>
                                </label>
                            );
                        })}
                    </fieldset>
                    <fieldset>
                        <legend className="mb-2 text-sm font-medium">Category</legend>
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-4">
                            {sectors.map((s) => {
                                const [Icon, tone] = categoryLook(s);
                                const on = form.data.sector === s;
                                return (
                                    <button
                                        key={s}
                                        type="button"
                                        aria-pressed={on}
                                        onClick={() => form.setData('sector', s)}
                                        className={cn(
                                            'flex min-h-12 items-center gap-2 rounded-xl px-3 text-left text-sm',
                                            tone,
                                            on && 'ring-2 ring-[#0b5f46]',
                                        )}
                                    >
                                        <Icon className="size-4 shrink-0" aria-hidden="true" /> {label(s)}
                                    </button>
                                );
                            })}
                        </div>
                    </fieldset>
                </div>
            )}

            {step === 1 && (
                <IdeaForm data={form.data} setData={(k, v) => form.setData(k, v)} errors={form.errors} sectors={sectors} deals={deals} hideSector />
            )}

            {step === 2 && (
                <div className="grid gap-4 md:grid-cols-[1fr_1.2fr]">
                    {/* S64 Mohit 31 Dec, point 2: self-start so the card is not stretched over the buttons below. */}
                    <div className="self-start">
                        <p className="mb-2 text-sm font-medium">What buyers see</p>
                        <IdeaCard idea={preview} href="#" />
                    </div>
                    <div className="text-muted-foreground space-y-2 text-sm">
                        <p>Buyers see the card and the problem it solves. Your name and the full idea stay private until a buyer signs the NDA.</p>
                        <p>
                            Next, on the idea&apos;s page: confirm it is yours
                            {form.data.readiness === 'prototype' ? ', add proof of the prototype' : ''}, and list it. Once listed, the text is
                            time-stamped and fixed.
                        </p>
                        {Object.keys(form.errors).length > 0 && (
                            <p className="text-red-700 dark:text-red-300">Please go back and fix the fields marked in red.</p>
                        )}
                    </div>
                </div>
            )}

            <div className="flex flex-wrap gap-2">
                {step > 0 && (
                    <Button type="button" variant="outline" onClick={() => setStep(step - 1)}>
                        Back
                    </Button>
                )}
                {step < 2 ? (
                    <Button type="button" disabled={!canNext} onClick={() => setStep(step + 1)}>
                        Next
                    </Button>
                ) : (
                    <Button
                        type="button"
                        disabled={form.processing}
                        onClick={() => form.post(route('ventures.ideas.store'), { onError: () => setStep(1) })}
                    >
                        Save and continue
                    </Button>
                )}
            </div>
        </section>
    );
}
