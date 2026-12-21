import { Check, ChevronDown, Search } from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState } from 'react';

import { cn } from '@/lib/utils';

export interface SearchOption {
    value: string;
    label: string;
    /** Small grey text on the right, for example "TVET". */
    hint?: string;
    /** Shown but cannot be chosen, with the hint saying why. */
    disabled?: boolean;
    /** Extra words that find this option, for example a short name. */
    keywords?: string;
}

interface Props {
    id?: string;
    options: SearchOption[];
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    disabled?: boolean;
    invalid?: boolean;
    /** Shown when nothing matches the search. */
    empty?: string;
    /** How many matches to list at once (long lists stay quick on phones). */
    limit?: number;
}

/**
 * S27 A dropdown you can type into: tap it, type a few letters, choose. Works with the keyboard (arrows, Enter, Escape)
 * and screen readers (combobox pattern), and stays inside the page on phones rather than opening a full-screen picker.
 */
export function SearchSelect({
    id,
    options,
    value,
    onChange,
    placeholder = 'Choose…',
    disabled,
    invalid,
    empty = 'Nothing matches.',
    limit = 60,
}: Props) {
    const listId = useId();
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [active, setActive] = useState(0);
    const box = useRef<HTMLDivElement>(null);
    const input = useRef<HTMLInputElement>(null);
    const chosen = options.find((o) => o.value === value) ?? null;

    const shown = useMemo(() => {
        const words = query.toLowerCase().split(/\s+/).filter(Boolean);
        return options.filter((o) => words.every((w) => `${o.label} ${o.keywords ?? ''}`.toLowerCase().includes(w))).slice(0, limit);
    }, [options, query, limit]);

    useEffect(() => setActive(0), [query]);
    useEffect(() => {
        if (!open) return;
        const close = (e: PointerEvent) => !box.current?.contains(e.target as Node) && setOpen(false);
        document.addEventListener('pointerdown', close);
        return () => document.removeEventListener('pointerdown', close);
    }, [open]);

    const choose = (o: SearchOption | undefined) => {
        if (!o || o.disabled) return;
        onChange(o.value);
        setQuery('');
        setOpen(false);
    };

    return (
        <div ref={box} className="relative">
            <div
                className={cn(
                    'border-input bg-background focus-within:ring-ring focus-within:ring-offset-background flex h-11 items-center rounded-md border focus-within:ring-2 focus-within:ring-offset-2',
                    invalid && 'border-destructive',
                    disabled && 'cursor-not-allowed opacity-60',
                )}
            >
                <Search className="text-muted-foreground ml-3 size-4 shrink-0" aria-hidden />
                <input
                    ref={input}
                    id={id}
                    role="combobox"
                    aria-expanded={open}
                    aria-controls={listId}
                    aria-autocomplete="list"
                    aria-invalid={invalid}
                    autoComplete="off"
                    disabled={disabled}
                    placeholder={chosen ? chosen.label : placeholder}
                    value={open ? query : (chosen?.label ?? '')}
                    onFocus={() => setOpen(true)}
                    onChange={(e) => {
                        setQuery(e.target.value);
                        setOpen(true);
                    }}
                    onKeyDown={(e) => {
                        if (e.key === 'ArrowDown') {
                            e.preventDefault();
                            setOpen(true);
                            setActive((a) => Math.min(a + 1, shown.length - 1));
                        } else if (e.key === 'ArrowUp') {
                            e.preventDefault();
                            setActive((a) => Math.max(a - 1, 0));
                        } else if (e.key === 'Enter' && open) {
                            e.preventDefault();
                            choose(shown[active]);
                        } else if (e.key === 'Escape') {
                            setOpen(false);
                        }
                    }}
                    className="placeholder:text-muted-foreground h-full min-w-0 flex-1 bg-transparent px-2 text-base outline-none md:text-sm"
                />
                <button
                    type="button"
                    tabIndex={-1}
                    aria-label={open ? 'Close list' : 'Open list'}
                    disabled={disabled}
                    onClick={() => {
                        setOpen((o) => !o);
                        input.current?.focus();
                    }}
                    className="text-muted-foreground flex h-full items-center px-3"
                >
                    <ChevronDown className={cn('size-4 transition-transform', open && 'rotate-180')} aria-hidden />
                </button>
            </div>
            {open && !disabled && (
                <ul
                    id={listId}
                    role="listbox"
                    className="bg-popover absolute z-30 mt-1 max-h-64 w-full overflow-y-auto rounded-md border py-1 shadow-lg"
                >
                    {shown.map((o, i) => (
                        <li
                            key={o.value}
                            role="option"
                            aria-selected={o.value === value}
                            aria-disabled={o.disabled}
                            onPointerDown={(e) => e.preventDefault()}
                            onClick={() => choose(o)}
                            onMouseEnter={() => setActive(i)}
                            className={cn(
                                'flex cursor-pointer items-center justify-between gap-3 px-3 py-2.5 text-sm',
                                i === active && !o.disabled && 'bg-muted',
                                o.disabled && 'text-muted-foreground cursor-not-allowed',
                            )}
                        >
                            <span className="min-w-0">{o.label}</span>
                            <span className="flex shrink-0 items-center gap-1 text-xs">
                                {o.hint && <span className="text-muted-foreground">{o.hint}</span>}
                                {o.value === value && <Check className="text-primary size-4" aria-hidden />}
                            </span>
                        </li>
                    ))}
                    {shown.length === 0 && <li className="text-muted-foreground px-3 py-2.5 text-sm">{empty}</li>}
                </ul>
            )}
        </div>
    );
}
