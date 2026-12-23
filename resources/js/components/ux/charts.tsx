import { cn } from '@/lib/utils';

const TONES: Record<string, string> = {
    green: 'bg-primary',
    amber: 'bg-[#E8A33D]',
    blue: 'bg-[#3446A0]',
    grey: 'bg-muted-foreground/40',
};

export interface BarRow {
    label: string;
    value: number;
    /** What is printed at the end of the bar; defaults to the value. */
    shown?: string;
    tone?: keyof typeof TONES;
}

/** S36 Horizontal bars: one row per label, scaled to the largest value. A table in disguise, so screen readers get a list. */
export function BarList({ rows, max }: { rows: BarRow[]; max?: number }) {
    const top = max ?? Math.max(1, ...rows.map((r) => r.value));

    return (
        <ul className="space-y-2.5">
            {rows.map((r) => (
                <li key={r.label} className="grid grid-cols-[minmax(84px,auto)_minmax(0,1fr)_auto] items-center gap-3 text-sm">
                    <span className="text-muted-foreground">{r.label}</span>
                    <span className="bg-muted h-2.5 overflow-hidden rounded-full" aria-hidden="true">
                        <span
                            className={cn('block h-full rounded-full', TONES[r.tone ?? 'green'])}
                            style={{ width: `${Math.max(2, (r.value / top) * 100)}%` }}
                        />
                    </span>
                    <span className="text-right font-semibold tabular-nums">{r.shown ?? r.value.toLocaleString('en-ZA')}</span>
                </li>
            ))}
        </ul>
    );
}

/** S36 A progress ring with the percentage in the middle. */
export function Ring({ percent, size = 64, label }: { percent: number; size?: number; label: string }) {
    const p = Math.max(0, Math.min(100, Math.round(percent)));
    const c = 2 * Math.PI * 23;

    return (
        <svg width={size} height={size} viewBox="0 0 56 56" role="img" aria-label={`${label}: ${p}%`} className="shrink-0">
            <circle cx="28" cy="28" r="23" fill="none" className="stroke-muted" strokeWidth="7" />
            <circle
                cx="28"
                cy="28"
                r="23"
                fill="none"
                className="stroke-primary"
                strokeWidth="7"
                strokeLinecap="round"
                strokeDasharray={`${(p / 100) * c} ${c}`}
                transform="rotate(-90 28 28)"
            />
            <text x="28" y="33" textAnchor="middle" className="fill-foreground text-[13px] font-bold">
                {p}%
            </text>
        </svg>
    );
}

/** S36 Two to four big numbers in tiles. */
export function StatTiles({ items }: { items: { label: string; value: string }[] }) {
    return (
        <dl
            className={cn(
                'grid gap-2',
                items.length >= 4
                    ? 'grid-cols-2 md:grid-cols-4'
                    : items.length === 3
                      ? 'grid-cols-3'
                      : items.length === 2
                        ? 'grid-cols-2'
                        : 'grid-cols-1',
            )}
        >
            {items.map((s) => (
                <div key={s.label} className="bg-muted/60 rounded-xl px-3 py-2.5">
                    <dd className="text-xl font-bold tabular-nums md:text-2xl">{s.value}</dd>
                    <dt className="text-muted-foreground text-xs md:text-[13px]">{s.label}</dt>
                </div>
            ))}
        </dl>
    );
}
