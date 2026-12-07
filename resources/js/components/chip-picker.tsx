import { cn } from '@/lib/utils';

interface ChipPickerProps {
    options: string[];
    value: string[];
    onChange: (value: string[]) => void;
    labelFor?: (option: string) => string;
    name: string;
}

/** Multi-select as tappable chips (44px tall), easier than a select list on phones. */
export function ChipPicker({ options, value, onChange, labelFor = (o) => o, name }: ChipPickerProps) {
    const toggle = (o: string) => onChange(value.includes(o) ? value.filter((v) => v !== o) : [...value, o]);

    return (
        <div className="flex flex-wrap gap-2" role="group" aria-label={name}>
            {options.map((o) => {
                const on = value.includes(o);
                return (
                    <button
                        type="button"
                        key={o}
                        aria-pressed={on}
                        onClick={() => toggle(o)}
                        className={cn(
                            'min-h-11 rounded-full border px-4 text-sm transition-colors',
                            on ? 'border-primary bg-primary text-primary-foreground' : 'bg-background hover:bg-muted',
                        )}
                    >
                        {labelFor(o)}
                    </button>
                );
            })}
        </div>
    );
}

/** Free-text tags: type and press Enter or comma. */
export function TagInput({
    value,
    onChange,
    placeholder,
    id,
}: {
    value: string[];
    onChange: (v: string[]) => void;
    placeholder?: string;
    id: string;
}) {
    return (
        <div className="flex min-h-11 flex-wrap items-center gap-2 rounded-md border px-2 py-1">
            {value.map((t) => (
                <span key={t} className="bg-muted inline-flex items-center gap-1 rounded-full px-3 py-1 text-sm">
                    {t}
                    <button
                        type="button"
                        aria-label={`Remove ${t}`}
                        className="text-muted-foreground hover:text-foreground"
                        onClick={() => onChange(value.filter((v) => v !== t))}
                    >
                        ×
                    </button>
                </span>
            ))}
            <input
                id={id}
                className="min-w-32 flex-1 bg-transparent py-1 text-sm outline-none"
                placeholder={value.length === 0 ? placeholder : ''}
                onKeyDown={(e) => {
                    const input = e.currentTarget;
                    if ((e.key === 'Enter' || e.key === ',') && input.value.trim() !== '') {
                        e.preventDefault();
                        const tag = input.value.trim().slice(0, 40);
                        if (!value.includes(tag) && value.length < 10) onChange([...value, tag]);
                        input.value = '';
                    }
                }}
            />
        </div>
    );
}
