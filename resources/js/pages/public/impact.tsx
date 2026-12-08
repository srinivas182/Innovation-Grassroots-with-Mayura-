import { Head, router } from '@inertiajs/react';
import { Info } from 'lucide-react';

import { GoalBars, type GoalRow } from '@/components/ops/goal-bars';
import { formatCount, formatRand, type Impact } from '@/components/public/format';
import { Label } from '@/components/ui/label';
import { StatTile } from '@/components/ui/stat-tile';
import PublicLayout from '@/layouts/public-layout';

type Option = { value: string; label: string };

interface Props {
    impact: Impact;
    filters: { province: string; sector: string };
    provinces: Option[];
    sectors: string[];
    updatedEvery: number;
    goals: GoalRow[];
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';
const pretty = (s: string) => s.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());

export default function ImpactDashboard({ impact, filters, provinces, sectors, updatedEvery, goals }: Props) {
    const apply = (next: Partial<Props['filters']>) =>
        router.get('/impact', Object.fromEntries(Object.entries({ ...filters, ...next }).filter(([, v]) => v !== '')), {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });

    const filtered = filters.province !== '' || filters.sector !== '';

    return (
        <PublicLayout>
            <Head title="Impact dashboard" />
            <section className="bg-navy text-white">
                <div className="mx-auto max-w-6xl px-4 py-12 md:px-6">
                    <p className="text-amber text-xs font-semibold tracking-[0.18em] uppercase">Public impact dashboard</p>
                    <h1 className="font-display mt-2 text-4xl font-semibold">What the ecosystem has achieved</h1>
                    <p className="mt-3 max-w-2xl text-white/75">
                        Totals only, never names or personal details. Figures count verified results and refresh every {updatedEvery} minutes.
                    </p>
                </div>
            </section>
            <div className="mx-auto max-w-6xl space-y-10 px-4 py-10 md:px-6">
                <section aria-labelledby="ventures-heading" className="space-y-4">
                    <div className="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
                        <h2 id="ventures-heading" className="text-xl font-semibold">
                            Ventures and funding
                        </h2>
                        <div className="grid gap-3 sm:grid-cols-2 md:w-[28rem]">
                            <div className="grid gap-1.5">
                                <Label htmlFor="province">Province</Label>
                                <select
                                    id="province"
                                    className={selectClass}
                                    value={filters.province}
                                    onChange={(e) => apply({ province: e.target.value })}
                                >
                                    <option value="">All of South Africa</option>
                                    {provinces.map((p) => (
                                        <option key={p.value} value={p.value}>
                                            {p.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="sector">Sector</Label>
                                <select
                                    id="sector"
                                    className={selectClass}
                                    value={filters.sector}
                                    onChange={(e) => apply({ sector: e.target.value })}
                                >
                                    <option value="">All sectors</option>
                                    {sectors.map((s) => (
                                        <option key={s} value={s}>
                                            {pretty(s)}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>
                    </div>
                    <div className="grid grid-cols-2 gap-3 md:gap-4 lg:grid-cols-5">
                        <StatTile label="Ventures registered" value={formatCount(impact.venturesRegistered)} />
                        <StatTile label="Projects funded" value={formatCount(impact.projectsFunded)} />
                        <StatTile label="Investment raised" value={formatRand(impact.investmentRaised)} dark />
                        <StatTile label="Jobs created" value={formatCount(impact.jobsCreated)} />
                        <StatTile label="Exits" value={formatCount(impact.exits)} />
                    </div>
                    {filtered && <p className="text-muted-foreground text-xs">Filters apply to venture and funding figures.</p>}
                </section>

                {goals.length > 0 && (
                    <section aria-labelledby="goals-heading" className="space-y-4">
                        <h2 id="goals-heading" className="text-xl font-semibold">
                            Our goals
                        </h2>
                        <GoalBars goals={goals} />
                    </section>
                )}
                <section aria-labelledby="people-heading" className="space-y-4">
                    <h2 id="people-heading" className="text-xl font-semibold">
                        People
                    </h2>
                    <div className="grid grid-cols-2 gap-3 md:gap-4 lg:grid-cols-5">
                        <StatTile label="Learners" value={formatCount(impact.learners)} />
                        <StatTile label="Certificates earned" value={formatCount(impact.certificates)} />
                        <StatTile label="Mentors joined" value={formatCount(impact.mentorsJoined)} />
                        <StatTile label="Vetted mentors" value={formatCount(impact.vettedMentors)} />
                        <StatTile label="Teams being guided" value={formatCount(impact.teamsGuided)} />
                    </div>
                </section>

                <p className="bg-surface text-muted-foreground flex gap-3 rounded-xl border p-4 text-sm">
                    <Info className="text-primary size-5 shrink-0" aria-hidden />
                    We launched recently, so some figures start at zero. Funding, jobs and exits are counted only when a venture reports them and the
                    report is checked.
                </p>
            </div>
        </PublicLayout>
    );
}
