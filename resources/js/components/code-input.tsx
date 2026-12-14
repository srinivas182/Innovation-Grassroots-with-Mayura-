import { useEffect, useRef } from 'react';

import { cn } from '@/lib/utils';

interface CodeInputProps {
    value: string;
    onChange: (value: string) => void;
    /** Called once all six digits are in, for example to submit straight away. */
    onComplete?: (value: string) => void;
    disabled?: boolean;
    autoFocus?: boolean;
    invalid?: boolean;
}

const LENGTH = 6;

/**
 * Six-digit one-time code as six boxes: moves on as you type, goes back on Backspace, fills from paste and from the
 * phone's SMS autofill, and can submit itself on the last digit.
 */
export function CodeInput({ value, onChange, onComplete, disabled, autoFocus = true, invalid = false }: CodeInputProps) {
    const refs = useRef<(HTMLInputElement | null)[]>([]);
    const digits = Array.from({ length: LENGTH }, (_, i) => value[i] ?? '');

    useEffect(() => {
        if (autoFocus) refs.current[Math.min(value.length, LENGTH - 1)]?.focus();
        // Only on first render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const update = (next: string, focusIndex: number) => {
        const clean = next.replace(/\D/g, '').slice(0, LENGTH);
        onChange(clean);
        refs.current[Math.min(focusIndex, LENGTH - 1)]?.focus();
        if (clean.length === LENGTH && value.length !== LENGTH) onComplete?.(clean);
    };

    return (
        <div className="flex justify-center gap-2 sm:gap-3" role="group" aria-label="Six-digit code">
            {digits.map((digit, i) => (
                <input
                    key={i}
                    ref={(el) => {
                        refs.current[i] = el;
                    }}
                    id={i === 0 ? 'code' : undefined}
                    name={i === 0 ? 'code' : undefined}
                    inputMode="numeric"
                    autoComplete={i === 0 ? 'one-time-code' : 'off'}
                    pattern="[0-9]*"
                    maxLength={i === 0 ? LENGTH : 1}
                    disabled={disabled}
                    value={digit}
                    aria-label={`Digit ${i + 1}`}
                    aria-invalid={invalid || undefined}
                    onFocus={(e) => e.target.select()}
                    onChange={(e) => {
                        const typed = e.target.value.replace(/\D/g, '');
                        if (typed.length > 1) {
                            // Paste or SMS autofill into one box: spread the digits from here.
                            update(value.slice(0, i) + typed, i + typed.length);
                            return;
                        }
                        const chars = digits.slice();
                        chars[i] = typed;
                        update(chars.join(''), typed ? i + 1 : i);
                    }}
                    onKeyDown={(e) => {
                        if (e.key === 'Backspace' && !digits[i] && i > 0) {
                            e.preventDefault();
                            const chars = digits.slice();
                            chars[i - 1] = '';
                            update(chars.join(''), i - 1);
                        } else if (e.key === 'ArrowLeft' && i > 0) {
                            refs.current[i - 1]?.focus();
                        } else if (e.key === 'ArrowRight' && i < LENGTH - 1) {
                            refs.current[i + 1]?.focus();
                        }
                    }}
                    onPaste={(e) => {
                        e.preventDefault();
                        const pasted = e.clipboardData.getData('text').replace(/\D/g, '');
                        if (pasted) update(pasted, pasted.length);
                    }}
                    className={cn(
                        'bg-background font-display size-12 rounded-xl border-2 text-center text-2xl font-semibold shadow-xs transition-all sm:size-14',
                        'focus:border-primary focus:ring-primary/15 focus:ring-4 focus:outline-hidden',
                        digit ? 'border-primary/50' : 'border-input',
                        invalid && 'border-destructive focus:border-destructive focus:ring-destructive/15',
                        disabled && 'opacity-60',
                    )}
                />
            ))}
        </div>
    );
}
