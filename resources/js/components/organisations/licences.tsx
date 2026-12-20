import { Check } from 'lucide-react';

import { cn } from '@/lib/utils';

export type Option = { value: string; label: string };
export type Licence = {
    label: string;
    price: number | null;
    programmes: number | null;
    participants: number | null;
    features: string[];
    plan?: string | null;
};
export const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';
export const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

export function LicencePicker({ licences, value, onChange }: { licences: Record<string, Licence>; value: string; onChange: (v: string) => void }) {
    return (
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" role="radiogroup" aria-label="Licence">
            {Object.entries(licences).map(([key, l]) => (
                <button
                    key={key}
                    type="button"
                    role="radio"
                    aria-checked={value === key}
                    onClick={() => onChange(key)}
                    className={cn('rounded-xl border p-4 text-left text-sm', value === key ? 'border-emerald ring-emerald ring-2' : 'bg-card')}
                >
                    <span className="font-semibold">{l.label}</span>
                    <span className="font-display mt-1 block text-xl font-semibold">{l.price === null ? 'On quote' : `${zar(l.price)}/year`}</span>
                    <ul className="text-muted-foreground mt-2 space-y-1 text-xs">
                        {l.features.map((f) => (
                            <li key={f} className="flex gap-1">
                                <Check className="text-emerald size-3.5 shrink-0" /> {f}
                            </li>
                        ))}
                    </ul>
                </button>
            ))}
        </div>
    );
}
