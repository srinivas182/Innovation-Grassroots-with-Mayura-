export type DemographicRow = { label: string; count: number | string; percent: number | null };
export type DemographicGroupData = {
    label: string;
    total: number | string;
    answered: number | string;
    dimensions: Record<string, { label: string; rows: DemographicRow[] }>;
};

/** S22.1 / S23.2 Demographic totals for one group of people: counts under 5 arrive as "under 5" and have no bar. */
export function DemographicGroup({
    group,
    headingLevel = 2,
    unit = 'people',
    answeredLabel = 'answered the optional questions',
}: {
    group: DemographicGroupData;
    headingLevel?: 2 | 3;
    unit?: string;
    answeredLabel?: string;
}) {
    const Heading = headingLevel === 2 ? 'h2' : 'h3';
    const Sub = headingLevel === 2 ? 'h3' : 'h4';

    return (
        <section className="space-y-3">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <Heading className="text-lg font-semibold">{group.label}</Heading>
                <p className="text-muted-foreground text-sm">
                    {group.total} {unit} · {group.answered} {answeredLabel}
                </p>
            </div>
            <div className="grid gap-4 md:grid-cols-2">
                {Object.entries(group.dimensions).map(([dk, d]) => (
                    <div key={dk} className="rounded-xl border p-4">
                        <Sub className="mb-2 text-sm font-semibold">{d.label}</Sub>
                        <ul className="space-y-2 text-sm">
                            {d.rows.map((r) => (
                                <li key={r.label} className="space-y-1">
                                    <div className="flex justify-between gap-2">
                                        <span>{r.label}</span>
                                        <span className="font-medium tabular-nums">
                                            {r.count}
                                            {r.percent !== null && <span className="text-muted-foreground font-normal"> ({r.percent}%)</span>}
                                        </span>
                                    </div>
                                    {r.percent !== null && (
                                        <div className="bg-muted h-1.5 rounded-full" aria-hidden>
                                            <div className="bg-primary h-1.5 rounded-full" style={{ width: `${r.percent}%` }} />
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </div>
        </section>
    );
}
