import { rand } from '@/components/investing/update-list';

export interface Group {
    label: string;
    ventures: number;
    rounds: number;
    raised: number;
}

/** S7-D2 A horizontal bar per group. Groups under five ventures are already merged into "Other" on the server. */
export function GroupBars({ title, groups, minGroup }: { title: string; groups: Group[]; minGroup: number }) {
    const max = Math.max(1, ...groups.map((g) => g.raised));

    return (
        <section className="space-y-2">
            <h3 className="font-semibold">{title}</h3>
            {groups.length === 0 ? (
                <p className="text-muted-foreground text-sm">Fewer than {minGroup} funded ventures this quarter, so this breakdown is not shown.</p>
            ) : (
                <ul className="space-y-2 text-sm" aria-label={title}>
                    {groups.map((g) => (
                        <li key={g.label} className="space-y-1">
                            <div className="flex flex-wrap justify-between gap-2">
                                <span className="font-medium">{g.label}</span>
                                <span className="text-muted-foreground">
                                    {rand(g.raised)} · {g.ventures} ventures · {g.rounds} rounds
                                </span>
                            </div>
                            <div className="bg-muted h-2 rounded-full" aria-hidden>
                                <div className="bg-primary h-2 rounded-full" style={{ width: `${Math.round((g.raised / max) * 100)}%` }} />
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
