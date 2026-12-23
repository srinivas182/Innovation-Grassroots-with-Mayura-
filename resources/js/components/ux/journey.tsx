import { Check } from 'lucide-react';
import { useId } from 'react';

import { cn } from '@/lib/utils';

/**
 * S36 Journey tracker: the steps of a role's journey, done ones ticked, the current one ringed. Labels wrap under each
 * step, so seven steps fit a phone. `current` is the index of the step the person is on (steps.length when all done).
 */
export function Journey({ title, steps, current }: { title: string; steps: string[]; current: number }) {
    const done = Math.min(current, steps.length);
    const id = useId();

    return (
        <section aria-labelledby={id} className="bg-card rounded-2xl border p-4 md:px-6">
            <div className="flex items-baseline justify-between gap-2">
                <h2 id={id} className="font-semibold">
                    {title}
                </h2>
                <span className="text-muted-foreground text-sm">{done >= steps.length ? 'All done' : `Step ${done + 1} of ${steps.length}`}</span>
            </div>
            <ol className="mt-3 grid" style={{ gridTemplateColumns: `repeat(${steps.length}, minmax(0, 1fr))` }}>
                {steps.map((s, i) => {
                    const isDone = i < done;
                    const isNow = i === done;
                    return (
                        <li key={s} className="relative flex flex-col items-center gap-1.5" aria-current={isNow ? 'step' : undefined}>
                            {i < steps.length - 1 && (
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'absolute top-[13px] right-[calc(-50%+16px)] left-[calc(50%+16px)] h-0.5',
                                        isDone ? 'bg-primary' : 'bg-border',
                                    )}
                                />
                            )}
                            <span
                                className={cn(
                                    'relative grid size-7 place-items-center rounded-full border-2 text-xs font-bold',
                                    isDone && 'border-primary bg-primary text-primary-foreground',
                                    isNow && 'border-primary bg-background text-primary',
                                    !isDone && !isNow && 'bg-muted text-muted-foreground border-border',
                                )}
                            >
                                {isDone ? <Check className="size-3.5" aria-label="Done" /> : i + 1}
                            </span>
                            <span
                                className={cn(
                                    'text-center text-[11px] leading-tight [overflow-wrap:anywhere] hyphens-auto md:text-[13px]',
                                    isNow ? 'text-foreground font-semibold' : 'text-muted-foreground',
                                )}
                            >
                                {s}
                            </span>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}
