import { Check } from 'lucide-react';
import { type ReactNode, useEffect, useId, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export interface FormStep {
    title: string;
    /** The form fields on this step, so a server error opens the step it belongs to. */
    fields?: string[];
    /** False keeps Next disabled until the step's required answers are in. */
    ready?: boolean;
    content: ReactNode;
}

/**
 * S41c A long form, one short step at a time: a progress bar with the step names, Back and Next, and the form's own
 * submit button on the last step. Errors from the server open the first step that has one.
 */
export function FormSteps({
    steps,
    errors = {},
    submit,
    label,
    review,
}: {
    steps: FormStep[];
    errors?: Record<string, string | undefined>;
    /** The submit button(s), shown on the last step. */
    submit: ReactNode;
    label: string;
    /** Optional summary shown above the submit on the last step. */
    review?: ReactNode;
}) {
    const [current, setCurrent] = useState(0);
    const id = useId();
    const top = useRef<HTMLDivElement>(null);
    const errorKeys = Object.keys(errors).filter((k) => errors[k]);
    const errorSignature = errorKeys.join('|');

    useEffect(() => {
        if (errorSignature === '') return;
        const keys = errorSignature.split('|');
        const at = steps.findIndex((s) => (s.fields ?? []).some((f) => keys.some((k) => k === f || k.startsWith(`${f}.`))));
        if (at >= 0) setCurrent(at);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [errorSignature]);

    const go = (to: number) => {
        setCurrent(to);
        requestAnimationFrame(() => top.current?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }));
    };
    const step = steps[current];
    const last = current === steps.length - 1;

    return (
        <div className="space-y-4" ref={top} role="group" aria-labelledby={`${id}-title`}>
            <div className="space-y-2">
                <p id={`${id}-title`} className="text-sm">
                    <span className="text-muted-foreground">
                        {label} · step {current + 1} of {steps.length}:
                    </span>{' '}
                    <span className="font-semibold">{step.title}</span>
                </p>
                <ol className="flex gap-1" aria-label="Steps">
                    {steps.map((s, i) => {
                        const hasError = (s.fields ?? []).some((f) => errorKeys.some((k) => k === f || k.startsWith(`${f}.`)));
                        return (
                            <li key={s.title} className="flex-1">
                                <button
                                    type="button"
                                    disabled={i > current}
                                    onClick={() => go(i)}
                                    aria-current={i === current ? 'step' : undefined}
                                    aria-label={`${s.title}${i < current ? ' (done)' : ''}${hasError ? ' (has a problem)' : ''}`}
                                    className={cn(
                                        'block h-2 w-full rounded-full',
                                        hasError ? 'bg-red-600' : i < current ? 'bg-[#0b7f67]' : i === current ? 'bg-[#0b7f67]/60' : 'bg-muted',
                                    )}
                                />
                            </li>
                        );
                    })}
                </ol>
            </div>

            <div key={current} className="space-y-4">
                {step.content}
            </div>

            {last && review}

            <div className="flex flex-wrap items-center gap-2 border-t pt-4">
                {current > 0 && (
                    <Button type="button" variant="ghost" onClick={() => go(current - 1)}>
                        Back
                    </Button>
                )}
                <div className="ml-auto flex flex-wrap gap-2">
                    {/* S58 Issues 30 Dec: the Next button and the submit button are different elements (own keys). Reusing one
                        element let the click on "Next" land on the submit button that replaced it, which sent the form and
                        skipped the last step. */}
                    {last ? (
                        <span key="submit" className="contents">
                            {submit}
                        </span>
                    ) : (
                        <Button
                            key={`next-${current}`}
                            type="button"
                            disabled={step.ready === false}
                            onClick={(e) => {
                                e.preventDefault();
                                go(current + 1);
                            }}
                        >
                            Next: {steps[current + 1].title}
                        </Button>
                    )}
                </div>
            </div>
        </div>
    );
}

/** A short "check before you send" list for the last step. */
export function StepReview({ rows }: { rows: [string, ReactNode][] }) {
    return (
        <dl className="bg-muted/50 divide-y rounded-xl text-sm">
            {rows.map(([k, v]) => (
                <div key={k} className="grid grid-cols-[minmax(0,40%)_1fr] gap-3 px-3 py-2">
                    <dt className="text-muted-foreground">{k}</dt>
                    <dd className="min-w-0 break-words">{v || <span className="text-muted-foreground">Not given</span>}</dd>
                </div>
            ))}
            <div className="text-muted-foreground flex items-center gap-1.5 px-3 py-2 text-xs">
                <Check aria-hidden="true" className="size-3.5" /> Check these, then send.
            </div>
        </dl>
    );
}
