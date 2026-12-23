import { Badge } from '@/components/ui/badge';
import { useMoney } from '@/lib/money';

export interface UpdateRow {
    period: string;
    revenue: number;
    customers: number;
    jobs: number;
    cash: number;
    highlights: string;
    asks: string | null;
    onTime: boolean;
}

export interface PlanRow {
    period: string;
    label: string;
    metric: string;
    target: number;
    actual: number | null;
    gapPercent: number | null;
    behind: boolean;
}

export const rand = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;
const num = (n: number) => new Intl.NumberFormat('en-ZA').format(n);

/** S7-C1 Monthly updates, newest first. */
export function UpdateList({ updates }: { updates: UpdateRow[] }) {
    const money = useMoney();
    if (updates.length === 0) {
        return <p className="text-muted-foreground text-sm">No updates yet.</p>;
    }

    return (
        <ul className="space-y-3">
            {updates.map((u) => (
                <li key={u.period} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="flex-1 font-semibold">{u.period}</h3>
                        <Badge variant={u.onTime ? 'success' : 'warning'}>{u.onTime ? 'On time' : 'Late'}</Badge>
                    </div>
                    <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        {(
                            [
                                ['Revenue', money(u.revenue)],
                                ['Customers', num(u.customers)],
                                ['Jobs', num(u.jobs)],
                                ['Cash', money(u.cash)],
                            ] as const
                        ).map(([k, v]) => (
                            <div key={k}>
                                <dt className="text-muted-foreground text-xs">{k}</dt>
                                <dd className="font-medium">{v}</dd>
                            </div>
                        ))}
                    </dl>
                    <p className="whitespace-pre-line">{u.highlights}</p>
                    {u.asks && <p className="rounded bg-sky-50 p-2 text-sky-900 dark:bg-sky-950/40 dark:text-sky-300">Asks: {u.asks}</p>}
                </li>
            ))}
        </ul>
    );
}

/** S7-C1 Plan against actual; more than 25% behind is flagged (decision 4). */
export function PlanVsActual({ rows, metrics }: { rows: PlanRow[]; metrics: Record<string, string> }) {
    if (rows.length === 0) {
        return <p className="text-muted-foreground text-sm">No plan yet.</p>;
    }

    return (
        <div tabIndex={0} role="region" aria-label="Scrollable content" className="overflow-x-auto rounded-xl border">
            <table className="w-full text-left text-sm">
                <thead className="bg-surface text-muted-foreground text-xs">
                    <tr>
                        {['Month', 'Metric', 'Plan', 'Actual', ''].map((h) => (
                            <th key={h} className="p-2">
                                {h}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((r) => (
                        <tr key={`${r.period}-${r.metric}`} className="border-t">
                            <td className="p-2">{r.label}</td>
                            <td className="p-2">{metrics[r.metric] ?? r.metric}</td>
                            <td className="p-2">{num(r.target)}</td>
                            <td className="p-2">{r.actual === null ? '–' : num(r.actual)}</td>
                            <td className="p-2">
                                {r.behind ? (
                                    <Badge variant="danger">{r.gapPercent}% behind</Badge>
                                ) : r.actual !== null ? (
                                    <Badge variant="success">On track</Badge>
                                ) : null}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export const METRIC_LABELS: Record<string, string> = { revenue: 'Revenue (R)', customers: 'Customers', jobs: 'Jobs' };
