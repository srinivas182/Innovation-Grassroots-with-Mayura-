export interface GoalRow {
    id: number;
    metric: string;
    label: string;
    period: string;
    periodLabel: string;
    scope: string | null;
    target: number;
    actual: number;
    percent: number;
    public: boolean;
    onTrack: boolean;
}

const fmt = (n: number) => new Intl.NumberFormat('en-ZA').format(n);

/** S8-A1 Progress bars for platform goals. */
export function GoalBars({ goals }: { goals: GoalRow[] }) {
    return (
        <ul className="space-y-3 text-sm">
            {goals.map((g) => (
                <li key={g.id} className="space-y-1">
                    <div className="flex flex-wrap justify-between gap-2">
                        <span className="font-medium">
                            {g.label} · {g.periodLabel}
                            {g.scope && ` · ${g.scope}`}
                        </span>
                        <span className="text-muted-foreground">
                            {fmt(g.actual)} of {fmt(g.target)} ({g.percent}%){!g.onTrack && ' · behind pace'}
                        </span>
                    </div>
                    <div
                        className="bg-muted h-2 rounded-full"
                        role="progressbar"
                        aria-valuemin={0}
                        aria-valuemax={100}
                        aria-valuenow={Math.min(100, g.percent)}
                        aria-label={`${g.label} ${g.periodLabel}`}
                    >
                        <div
                            className={g.onTrack ? 'bg-primary h-2 rounded-full' : 'h-2 rounded-full bg-amber-500'}
                            style={{ width: `${Math.min(100, g.percent)}%` }}
                        />
                    </div>
                </li>
            ))}
        </ul>
    );
}
