import { useState } from 'react';

import { useMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

export interface Periods {
    months: { label: string; amount: number }[];
    quarters: { label: string; amount: number }[];
}
export interface SupplierRow {
    supplier: string;
    team: string;
    amount: number;
    paidOn: string;
    purpose: string;
    confirmed: boolean;
}

/** S48 Money by month (last 12) or by quarter (last 4), as columns. */
export function PeriodChart({ periods }: { periods: Periods }) {
    const zar = useMoney();
    const [by, setBy] = useState<'months' | 'quarters'>('months');
    const rows = periods[by];
    const top = Math.max(1, ...rows.map((r) => r.amount));

    return (
        <section className="bg-card space-y-3 rounded-2xl border p-4" aria-labelledby="periods">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 id="periods" className="font-semibold">
                    Money over time
                </h2>
                <div className="bg-muted inline-flex rounded-lg p-1 text-sm" role="group" aria-label="Group by">
                    {(['months', 'quarters'] as const).map((k) => (
                        <button
                            key={k}
                            type="button"
                            aria-pressed={by === k}
                            onClick={() => setBy(k)}
                            className={cn('min-h-9 rounded-md px-3', by === k ? 'bg-background font-semibold shadow-sm' : 'text-muted-foreground')}
                        >
                            {k === 'months' ? 'Monthly' : 'Quarterly'}
                        </button>
                    ))}
                </div>
            </div>
            <ol className="flex h-40 items-end gap-1" aria-label={by === 'months' ? 'Money each month' : 'Money each quarter'}>
                {rows.map((r) => (
                    <li key={r.label} className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1">
                        <span className="sr-only">
                            {r.label}: {zar(r.amount)}
                        </span>
                        <div
                            className="w-full rounded-t bg-[#0b7f67]"
                            style={{ height: `${r.amount ? Math.max(3, (r.amount / top) * 100) : 0}%` }}
                            aria-hidden="true"
                        />
                        <span className="text-muted-foreground truncate text-[10px]" aria-hidden="true">
                            {by === 'months' ? r.label.slice(0, 3) : r.label}
                        </span>
                    </li>
                ))}
            </ol>
            <p className="text-muted-foreground text-xs">
                Total in this view: {zar(rows.reduce((t, r) => t + r.amount, 0))}. The highest {by === 'months' ? 'month' : 'quarter'}:{' '}
                {zar(top === 1 ? 0 : top)}.
            </p>
        </section>
    );
}

/** S48 Money paid straight to suppliers on teams' requests. No bank details. */
export function SupplierPayments({ rows }: { rows: SupplierRow[] }) {
    const zar = useMoney();

    return (
        <section className="space-y-2" aria-labelledby="suppliers">
            <h2 id="suppliers" className="font-semibold">
                Supplier payments
            </h2>
            {rows.length === 0 ? (
                <p className="text-muted-foreground bg-card rounded-2xl border p-4 text-sm">No payments to suppliers yet.</p>
            ) : (
                <ul className="bg-card divide-y rounded-2xl border text-sm">
                    {rows.map((r, i) => (
                        <li key={i} className="flex flex-wrap items-start gap-x-4 gap-y-1 px-4 py-2.5">
                            <span className="min-w-0 flex-1">
                                <span className="block font-medium">{r.supplier}</span>
                                <span className="text-muted-foreground block text-xs">
                                    {r.paidOn} · {r.team} · {r.purpose}
                                </span>
                            </span>
                            <span className="text-right">
                                <span className="block font-semibold tabular-nums">{zar(r.amount)}</span>
                                <span className="text-muted-foreground text-xs">
                                    {r.confirmed ? 'Team confirmed' : 'Waiting for the team to confirm'}
                                </span>
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

export interface StakeRow {
    team: string;
    mentor: string;
    stake: string;
    holder: string;
    when: string;
}

/** Story 27 Dec: what each team agreed to give, and whose name it is in. */
export function StakeList({ rows }: { rows: StakeRow[] }) {
    return (
        <section className="space-y-2" aria-labelledby="stakes">
            <h2 id="stakes" className="font-semibold">
                Stakes agreed
            </h2>
            {rows.length === 0 ? (
                <p className="text-muted-foreground bg-card rounded-2xl border p-4 text-sm">No teams yet.</p>
            ) : (
                <ul className="bg-card divide-y rounded-2xl border text-sm">
                    {rows.map((r, i) => (
                        <li key={i} className="grid gap-0.5 px-4 py-2.5">
                            <span className="flex flex-wrap items-baseline justify-between gap-x-3">
                                <span className="font-medium">{r.team}</span>
                                <span className="font-semibold">{r.stake}</span>
                            </span>
                            <span className="text-muted-foreground text-xs">
                                Mentor {r.mentor} · held by {r.holder} · {r.when}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
