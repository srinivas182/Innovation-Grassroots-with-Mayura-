import { Input } from '@/components/ui/input';

interface CodeInputProps {
    value: string;
    onChange: (value: string) => void;
    disabled?: boolean;
    autoFocus?: boolean;
}

/** Six-digit one-time code field: numeric keypad on phones, autofill from SMS. */
export function CodeInput({ value, onChange, disabled, autoFocus = true }: CodeInputProps) {
    return (
        <Input
            id="code"
            name="code"
            inputMode="numeric"
            autoComplete="one-time-code"
            pattern="[0-9]*"
            maxLength={6}
            autoFocus={autoFocus}
            disabled={disabled}
            value={value}
            onChange={(e) => onChange(e.target.value.replace(/\D/g, '').slice(0, 6))}
            placeholder="••••••"
            aria-label="Six-digit code"
            className="h-14 text-center font-mono text-2xl tracking-[0.5em]"
        />
    );
}
