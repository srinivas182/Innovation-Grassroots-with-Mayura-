import { Link } from '@inertiajs/react';
import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

export interface HistoryRow {
    id: number;
    label: string;
    minutes: number;
    href: string;
    team?: string;
    outcome: 'completed' | 'cancelled' | 'not_marked' | 'upcoming' | string;
    hasLog: boolean | null;
    cancelledBy: string | null;
    cancelledAt: string | null;
    cancelReason: string | null;
}

const FILTERS = [
    ['all', 'All'],
    ['completed', 'Completed'],
    ['cancelled', 'Cancelled'],
    ['not_marked', 'Not marked done'],
] as const;

const BADGE: Record<string, ['success' | 'neutral' | 'warning', string]> = {
    completed: ['success', 'Completed'],
    cancelled: ['neutral', 'Cancelled'],
    not_marked: ['warning', 'Not marked done'],
};

/**
 * S53 Minutes 28 Dec: every past session, with filters for completed, cancelled and not marked done.
 * A cancelled session says who cancelled, when, and why.
 */
export function SessionHistory({ rows, title = 'Session history' }: { rows: HistoryRow[]; title?: string }) {
    const [filter, setFilter] = useState<(typeof FILTERS)[number][0]>('all');
    const count = (f: string) => (f === 'all' ? rows.length : rows.filter((r) => r.outcome === f).length);
    const shown = filter === 'all' ? rows : rows.filter((r) => r.outcome === filter);

    return (
        <section className="space-y-2" aria-labelledby="history">
            <h2 id="history" className="font-semibold">
                {title}
            </h2>
            <div className="flex flex-wrap gap-1.5" role="tablist" aria-label="Show sessions">
                {FILTERS.map(([key, label]) => (
                    <button
                        key={key}
                        type="button"
                        role="tab"
                        aria-selected={filter === key}
                        onClick={() => setFilter(key)}
                        className={cn(
                            'min-h-9 rounded-full border px-3 text-xs font-medium',
                            filter === key ? 'border-[#0b5f46] bg-[#0b5f46] text-white' : 'bg-background text-foreground',
                        )}
                    >
                        {label} ({count(key)})
                    </button>
                ))}
            </div>
            {shown.length === 0 ? (
                <p className="text-muted-foreground text-sm">
                    {rows.length === 0 ? 'Finished and cancelled sessions show here.' : 'No sessions of this kind yet.'}
                </p>
            ) : (
                <ul className="divide-y rounded-xl border text-sm">
                    {shown.map((m) => {
                        const [tone, text] = BADGE[m.outcome] ?? ['neutral', m.outcome];
                        return (
                            <li key={m.id} className="space-y-1 p-3">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Link href={m.href} className="flex-1 hover:underline">
                                        <span className="font-medium">{m.label}</span>
                                        {m.team && <> · {m.team}</>} · {m.minutes} min
                                    </Link>
                                    <Badge variant={tone}>{text}</Badge>
                                    {m.hasLog && <Badge variant="info">Summary</Badge>}
                                </div>
                                {m.outcome === 'cancelled' && (m.cancelledBy || m.cancelReason) && (
                                    <p className="text-muted-foreground text-xs">
                                        Cancelled{m.cancelledBy && ` by ${m.cancelledBy}`}
                                        {m.cancelledAt && ` on ${m.cancelledAt}`}.{m.cancelReason && ` Reason: ${m.cancelReason}`}
                                    </p>
                                )}
                                {m.outcome === 'not_marked' && (
                                    <p className="text-muted-foreground text-xs">
                                        The time has passed. The mentor can open it to add notes and mark it done.
                                    </p>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}
