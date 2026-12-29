import { CalendarDays } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { Input } from '@/components/ui/input';

const toShown = (iso: string) => (/^\d{4}-\d{2}-\d{2}$/.test(iso) ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : '');

/**
 * Issues 24 Dec: slashes appear by themselves as the date is typed (22 → 22/, 2212 → 22/12/).
 * A slash typed after one digit pads it (1/ → 01/). Deleting is left alone so backspace works normally.
 */
export function maskDate(raw: string): string {
    let out = '';
    let buf = '';
    let seg = 0;
    for (const ch of raw) {
        if (/\d/.test(ch)) {
            if (seg === 2 && buf.length === 4) break;
            buf += ch;
            if (seg < 2 && buf.length === 2) {
                out += `${buf}/`;
                buf = '';
                seg++;
            }
        } else if (ch === '/' && seg < 2 && buf.length === 1) {
            out += `0${buf}/`;
            buf = '';
            seg++;
        }
    }

    return (out + buf).slice(0, 10);
}

/** dd/mm/yyyy to yyyy-mm-dd, or null when it is not a real date. */
function toIso(text: string): string | null {
    const m = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(text.trim());
    if (!m) return null;
    const [d, mo, y] = [Number(m[1]), Number(m[2]), Number(m[3])];
    const date = new Date(Date.UTC(y, mo - 1, d));
    if (date.getUTCFullYear() !== y || date.getUTCMonth() !== mo - 1 || date.getUTCDate() !== d) return null;

    return `${y}-${String(mo).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
}

/**
 * QA GE-025 A date typed the South African way, dd/mm/yyyy, whatever language the browser is set to
 * (a native date picker follows the device and shows mm/dd/yyyy on many). The form still receives yyyy-mm-dd.
 */
export function DateInput({
    id,
    value,
    onValue,
    invalid,
    disabled,
    className,
    'aria-label': ariaLabel,
    autoComplete,
    showHint = true,
    min,
    max,
}: {
    id?: string;
    value: string;
    onValue: (iso: string) => void;
    invalid?: boolean;
    disabled?: boolean;
    className?: string;
    'aria-label'?: string;
    autoComplete?: string;
    /** Hide the line under the field in compact rows, so it lines up with its neighbours (QA E2E-43). Errors still show. */
    showHint?: boolean;
    /** S57 Earliest and latest dates allowed (yyyy-mm-dd), for the calendar and typed dates, e.g. no birthdays in the future. */
    min?: string;
    max?: string;
}) {
    const outOfRange = (iso: string | null) => iso !== null && ((max !== undefined && iso > max) || (min !== undefined && iso < min));
    const [text, setText] = useState(toShown(value));
    const [bad, setBad] = useState(false);
    const picker = useRef<HTMLInputElement>(null);
    useEffect(() => {
        if (toIso(text) !== value && value !== '') setText(toShown(value));
        // Only follow changes made outside the field.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [value]);

    return (
        <span className="block space-y-1">
            {/* S46 Type the date, or pick it from a calendar (minutes 23 Dec, point 2). */}
            {/* Issues 24 Dec: width classes go on the wrapper too, so the calendar button sits inside the field. */}
            <span className={`relative block ${className ?? ''}`}>
                <Input
                    id={id}
                    inputMode="numeric"
                    autoComplete={autoComplete ?? 'off'}
                    placeholder="dd/mm/yyyy"
                    disabled={disabled}
                    className={`w-full pr-11 ${className ?? ''}`}
                    aria-label={ariaLabel}
                    value={text}
                    aria-invalid={bad || invalid || undefined}
                    aria-describedby={id ? `${id}-hint` : undefined}
                    onChange={(e) => {
                        const raw = e.target.value;
                        const next = raw.length < text.length ? raw.replace(/[^\d/]/g, '').slice(0, 10) : maskDate(raw);
                        setText(next);
                        const iso = toIso(next);
                        setBad(next !== '' && next.length >= 8 && (iso === null || outOfRange(iso)));
                        onValue(next === '' ? '' : outOfRange(iso) ? '' : (iso ?? ''));
                    }}
                />
                <button
                    type="button"
                    disabled={disabled}
                    aria-label="Pick the date from a calendar"
                    className="text-muted-foreground hover:text-foreground absolute inset-y-0 right-0 flex w-11 items-center justify-center"
                    onClick={() => {
                        const el = picker.current;
                        if (!el) return;
                        try {
                            el.showPicker();
                        } catch {
                            el.focus();
                            el.click();
                        }
                    }}
                >
                    <CalendarDays aria-hidden="true" className="size-4" />
                </button>
                <input
                    ref={picker}
                    type="date"
                    min={min}
                    max={max}
                    tabIndex={-1}
                    aria-hidden="true"
                    className="pointer-events-none absolute right-0 bottom-0 h-0 w-0 opacity-0"
                    value={/^\d{4}-\d{2}-\d{2}$/.test(value) ? value : ''}
                    onChange={(e) => {
                        const iso = e.target.value;
                        setText(toShown(iso));
                        setBad(false);
                        onValue(iso);
                    }}
                />
            </span>
            <span
                id={id ? `${id}-hint` : undefined}
                hidden={!showHint && !bad}
                className={bad ? 'text-destructive block text-xs' : 'text-muted-foreground block text-xs'}>
                {bad
                    ? max !== undefined && toIso(text) !== null && (toIso(text) as string) > max
                        ? `The date cannot be after ${toShown(max)}.`
                        : min !== undefined && toIso(text) !== null && (toIso(text) as string) < min
                          ? `The date cannot be before ${toShown(min)}.`
                          : 'That is not a real date. Use day/month/year, e.g. 28/02/2027.'
                    : 'Day/month/year, e.g. 28/02/2027'}
            </span>
        </span>
    );
}
