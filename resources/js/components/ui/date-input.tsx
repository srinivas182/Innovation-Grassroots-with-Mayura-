import { useEffect, useState } from 'react';

import { Input } from '@/components/ui/input';

const toShown = (iso: string) => (/^\d{4}-\d{2}-\d{2}$/.test(iso) ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : '');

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
}) {
    const [text, setText] = useState(toShown(value));
    const [bad, setBad] = useState(false);
    useEffect(() => {
        if (toIso(text) !== value && value !== '') setText(toShown(value));
        // Only follow changes made outside the field.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [value]);

    return (
        <span className="block space-y-1">
            <Input
                id={id}
                inputMode="numeric"
                autoComplete={autoComplete ?? 'off'}
                placeholder="dd/mm/yyyy"
                disabled={disabled}
                className={className}
                aria-label={ariaLabel}
                value={text}
                aria-invalid={bad || invalid || undefined}
                aria-describedby={id ? `${id}-hint` : undefined}
                onChange={(e) => {
                    const next = e.target.value.replace(/[^\d/]/g, '').slice(0, 10);
                    setText(next);
                    const iso = toIso(next);
                    setBad(next !== '' && next.length >= 8 && iso === null);
                    onValue(next === '' ? '' : (iso ?? ''));
                }}
            />
            <span
                id={id ? `${id}-hint` : undefined}
                hidden={!showHint && !bad}
                className={bad ? 'text-destructive block text-xs' : 'text-muted-foreground block text-xs'}>
                {bad ? 'That is not a real date. Use day/month/year, e.g. 28/02/2027.' : 'Day/month/year, e.g. 28/02/2027'}
            </span>
        </span>
    );
}
