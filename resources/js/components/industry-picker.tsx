import { Check, Search, X } from 'lucide-react';
import { useId, useMemo, useState } from 'react';

import { label as labelOf } from '@/lib/labels';
import { cn } from '@/lib/utils';

interface Props {
    /** The slugs people may choose from, in HQ's order. */
    options: string[];
    value: string[];
    onChange: (value: string[]) => void;
    /** Read out to screen readers and shown above the box. */
    name: string;
    /** Optional names for options that are not industries (for example the help-wanted list). */
    labels?: Record<string, string>;
    max?: number;
    invalid?: boolean;
    placeholder?: string;
}

/**
 * S25 Part A Searchable multi-select for long lists (industries, kinds of help). Type to narrow, tap to tick, chips to
 * remove. Works with a keyboard: arrows move, Enter ticks, Backspace removes the last chip.
 */
export function IndustryPicker({ options, value, onChange, name, labels, max = 10, invalid, placeholder = 'Type to search' }: Props) {
    const id = useId();
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);
    const nameOf = (slug: string) => labels?.[slug] ?? labelOf(slug);

    const shown = useMemo(() => {
        const q = query.trim().toLowerCase();
        return q === '' ? options : options.filter((o) => nameOf(o).toLowerCase().includes(q) || o.includes(q.replace(/\s+/g, '_')));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [query, options, labels]);

    const full = value.length >= max;
    const toggle = (slug: string) => {
        if (value.includes(slug)) onChange(value.filter((v) => v !== slug));
        else if (!full) onChange([...value, slug]);
    };

    return (
        <div className={cn('bg-background rounded-xl border', invalid && 'border-destructive')}>
            {value.length > 0 && (
                <ul className="flex flex-wrap gap-1.5 border-b p-2" aria-label={`${name}: chosen`}>
                    {value.map((v) => (
                        <li key={v}>
                            <button
                                type="button"
                                onClick={() => toggle(v)}
                                className="bg-primary text-primary-foreground inline-flex min-h-9 items-center gap-1 rounded-full px-3 text-sm"
                                aria-label={`Remove ${nameOf(v)}`}
                            >
                                {nameOf(v)} <X className="size-3.5" aria-hidden />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <div className="flex items-center gap-2 px-3">
                <Search className="text-muted-foreground size-4 shrink-0" aria-hidden />
                <input
                    id={id}
                    type="search"
                    role="combobox"
                    aria-expanded
                    aria-controls={`${id}-list`}
                    aria-label={name}
                    aria-activedescendant={shown[active] ? `${id}-${shown[active]}` : undefined}
                    value={query}
                    placeholder={full ? `Up to ${max}: remove one to change` : placeholder}
                    onChange={(e) => {
                        setQuery(e.target.value);
                        setActive(0);
                    }}
                    onKeyDown={(e) => {
                        if (e.key === 'ArrowDown') {
                            e.preventDefault();
                            setActive((a) => Math.min(a + 1, shown.length - 1));
                        } else if (e.key === 'ArrowUp') {
                            e.preventDefault();
                            setActive((a) => Math.max(a - 1, 0));
                        } else if (e.key === 'Enter') {
                            e.preventDefault();
                            if (shown[active]) toggle(shown[active]);
                        } else if (e.key === 'Backspace' && query === '' && value.length > 0) {
                            onChange(value.slice(0, -1));
                        }
                    }}
                    className="placeholder:text-muted-foreground min-h-11 min-w-0 flex-1 bg-transparent text-base outline-hidden md:text-sm"
                />
            </div>
            <ul id={`${id}-list`} role="listbox" aria-multiselectable aria-label={name} className="max-h-56 overflow-y-auto border-t p-1">
                {shown.length === 0 && (
                    <li className="text-muted-foreground px-3 py-2 text-sm">Nothing matches. Try another word, or choose Other.</li>
                )}
                {shown.map((o, i) => {
                    const on = value.includes(o);
                    return (
                        <li
                            key={o}
                            id={`${id}-${o}`}
                            role="option"
                            aria-selected={on}
                            onMouseDown={(e) => e.preventDefault()}
                            onClick={() => toggle(o)}
                            className={cn(
                                'flex min-h-10 cursor-pointer items-center gap-2 rounded-lg px-3 text-sm',
                                i === active && 'bg-muted',
                                !on && full && 'opacity-50',
                            )}
                        >
                            <span
                                className={cn(
                                    'flex size-4 shrink-0 items-center justify-center rounded border',
                                    on ? 'border-primary bg-primary text-white' : 'border-muted-foreground/40',
                                )}
                                aria-hidden
                            >
                                {on && <Check className="size-3" strokeWidth={3} />}
                            </span>
                            {nameOf(o)}
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}
