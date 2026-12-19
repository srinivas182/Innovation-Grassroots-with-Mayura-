import { Link } from '@inertiajs/react';

import { cn } from '@/lib/utils';

export interface Rollup {
    green: number;
    amber: number;
    red: number;
    done: number;
    total: number;
    attention?: {
        id: number;
        title: string;
        team: string;
        teamSlug: string;
        light: string;
        progress: number;
        due: string | null;
        willMeet: boolean | null;
    }[];
}

export const LIGHT: Record<string, string> = { green: 'bg-green-600', amber: 'bg-amber', red: 'bg-red-600' };

/** Traffic-light counts for team goals, with the goals that need attention. */
export function GoalRollup({ rollup, title = 'Goals', linkToWorkspace = true }: { rollup: Rollup; title?: string; linkToWorkspace?: boolean }) {
    const cells = [
        ['On track', rollup.green, 'green'],
        ['At risk', rollup.amber, 'amber'],
        ['Overdue', rollup.red, 'red'],
        ['Done', rollup.done, 'done'],
    ] as const;
    return (
        <section className="space-y-3">
            <h2 className="font-semibold">{title}</h2>
            {rollup.total === 0 ? (
                <p className="text-muted-foreground text-sm">No team goals yet.</p>
            ) : (
                <>
                    <div className="grid grid-cols-4 gap-2 text-center text-sm">
                        {cells.map(([label, n, light]) => (
                            <div key={label} className="bg-card rounded-xl border p-3">
                                <span
                                    className={cn('mx-auto mb-1 block size-3 rounded-full', light === 'done' ? 'bg-navy' : LIGHT[light])}
                                    aria-hidden
                                />
                                <p className="font-display text-xl font-semibold">{n}</p>
                                <p className="text-muted-foreground text-xs">{label}</p>
                            </div>
                        ))}
                    </div>
                    {rollup.attention && rollup.attention.length > 0 && (
                        <ul className="divide-y rounded-xl border text-sm">
                            {rollup.attention.map((g) => (
                                <li key={g.id} className="flex flex-wrap items-center gap-2 p-3">
                                    <span
                                        role="img"
                                        className={cn('size-2.5 shrink-0 rounded-full', LIGHT[g.light])}
                                        aria-label={g.light === 'green' ? 'On track' : g.light === 'amber' ? 'At risk' : 'Overdue'}
                                    />
                                    <span className="flex-1">
                                        {linkToWorkspace ? (
                                            <Link href={`/teams/${g.teamSlug}/workspace`} className="font-medium hover:underline">
                                                {g.team}
                                            </Link>
                                        ) : (
                                            <span className="font-medium">{g.team}</span>
                                        )}
                                        : {g.title}
                                    </span>
                                    <span className="text-muted-foreground text-xs">
                                        {g.progress}%{g.due && ` · due ${g.due}`}
                                        {g.willMeet === false && ' · will miss at this pace'}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </>
            )}
        </section>
    );
}
