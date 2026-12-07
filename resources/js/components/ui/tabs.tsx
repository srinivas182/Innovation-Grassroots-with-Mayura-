import { cn } from '@/lib/utils';
import { useId, useRef, type KeyboardEvent, type ReactNode } from 'react';

export interface TabItem {
    value: string;
    label: string;
    content: ReactNode;
}

export interface TabsProps {
    items: TabItem[];
    value: string;
    onChange: (value: string) => void;
    label: string;
}

/** Accessible tabs (arrow keys move between tabs); the tab list scrolls on phones. */
export function Tabs({ items, value, onChange, label }: TabsProps) {
    const id = useId();
    const refs = useRef<Array<HTMLButtonElement | null>>([]);

    const onKeyDown = (e: KeyboardEvent<HTMLButtonElement>, index: number) => {
        if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
        const next = (index + (e.key === 'ArrowRight' ? 1 : items.length - 1)) % items.length;
        onChange(items[next].value);
        refs.current[next]?.focus();
    };

    return (
        <div>
            <div role="tablist" aria-label={label} className="flex gap-1 overflow-x-auto border-b">
                {items.map((item, i) => {
                    const selected = item.value === value;
                    return (
                        <button
                            key={item.value}
                            ref={(el) => {
                                refs.current[i] = el;
                            }}
                            role="tab"
                            id={`${id}-tab-${item.value}`}
                            aria-selected={selected}
                            aria-controls={`${id}-panel-${item.value}`}
                            tabIndex={selected ? 0 : -1}
                            onClick={() => onChange(item.value)}
                            onKeyDown={(e) => onKeyDown(e, i)}
                            className={cn(
                                'min-h-11 shrink-0 border-b-2 px-4 text-sm font-semibold whitespace-nowrap transition-colors',
                                selected ? 'border-primary text-foreground' : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {item.label}
                        </button>
                    );
                })}
            </div>
            {items.map((item) => (
                <div
                    key={item.value}
                    role="tabpanel"
                    id={`${id}-panel-${item.value}`}
                    aria-labelledby={`${id}-tab-${item.value}`}
                    hidden={item.value !== value}
                    className="pt-4"
                >
                    {item.content}
                </div>
            ))}
        </div>
    );
}
