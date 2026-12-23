import { Head, router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { GoalBars, type GoalRow } from '@/components/ops/goal-bars';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';
import { type SharedData } from '@/types';

interface Props {
    goals: GoalRow[];
    metrics: Record<string, { label: string; byVenture: boolean }>;
    provinces: { value: string; label: string }[];
    sectors: string[];
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S8-A1 Platform targets by year or quarter, province and sector, and which show on the public dashboard. */
export default function PlatformGoals({ goals, metrics, provinces, sectors }: Props) {
    const { flash } = usePage<SharedData>().props;
    const year = new Date().getFullYear();
    const form = useForm<{ metric: string; period: string; province: string; sector: string; target: string; public: boolean }>({
        metric: 'venturesRegistered',
        period: String(year),
        province: '',
        sector: '',
        target: '',
        public: false,
    });
    const byVenture = metrics[form.data.metric]?.byVenture ?? false;

    return (
        <AppLayout breadcrumbs={[{ title: 'Platform goals', href: '/admin/goals/platform' }]}>
            <Head title="Platform goals" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Staff"
                    title="Platform goals"
                    description="Targets counted inside their year or quarter. Tick “Public” to show a goal on the impact dashboard."
                />
                {goals.length > 0 && <GoalBars goals={goals} />}
                {goals.length > 0 && (
                    <ul className="divide-y rounded-xl border text-sm">
                        {goals.map((g) => (
                            <li key={g.id} className="flex flex-wrap items-center gap-3 p-3">
                                <span className="flex-1">
                                    {g.label} · {g.periodLabel}
                                    {g.scope && ` · ${g.scope}`}
                                </span>
                                <label className="flex items-center gap-2">
                                    <Checkbox
                                        checked={g.public}
                                        onCheckedChange={(v) =>
                                            router.put(
                                                route('ecosystem.admin.platform-goals.update', g.id),
                                                { public: v === true },
                                                { preserveScroll: true },
                                            )
                                        }
                                        aria-label={`Show ${g.label} ${g.periodLabel} publicly`}
                                    />
                                    Public
                                </label>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => router.delete(route('ecosystem.admin.platform-goals.destroy', g.id), { preserveScroll: true })}
                                >
                                    Remove
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
                <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">New goal</h2>
                    {flash?.status === 'goal-saved' && <p className="text-green-700 dark:text-green-300">Saved.</p>}
                    <div className="grid gap-3 sm:grid-cols-3">
                        <label className="space-y-1">
                            <span>Figure</span>
                            <select className={selectClass} value={form.data.metric} onChange={(e) => form.setData('metric', e.target.value)}>
                                {Object.entries(metrics).map(([k, m]) => (
                                    <option key={k} value={k}>
                                        {m.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.metric} />
                        </label>
                        <label className="space-y-1">
                            <span>Year (2027) or quarter (2027-q1)</span>
                            <Input value={form.data.period} onChange={(e) => form.setData('period', e.target.value)} />
                            <InputError message={form.errors.period} />
                        </label>
                        <label className="space-y-1">
                            <span>Target</span>
                            <Input type="number" min={1} value={form.data.target} onChange={(e) => form.setData('target', e.target.value)} />
                            <InputError message={form.errors.target} />
                        </label>
                    </div>
                    {byVenture && (
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label className="space-y-1">
                                <span>Province (optional)</span>
                                <select className={selectClass} value={form.data.province} onChange={(e) => form.setData('province', e.target.value)}>
                                    <option value="">All</option>
                                    {provinces.map((p) => (
                                        <option key={p.value} value={p.value}>
                                            {p.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.province} />
                            </label>
                            <label className="space-y-1">
                                <span>Sector (optional)</span>
                                <select className={selectClass} value={form.data.sector} onChange={(e) => form.setData('sector', e.target.value)}>
                                    <option value="">All</option>
                                    {sectors.map((s) => (
                                        <option key={s} value={s}>
                                            {label(s)}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </div>
                    )}
                    <label className="flex items-center gap-2">
                        <Checkbox checked={form.data.public} onCheckedChange={(v) => form.setData('public', v === true)} aria-label="Show publicly" />
                        Show on the public impact dashboard
                    </label>
                    <Button
                        disabled={form.processing}
                        onClick={() => {
                            form.transform((d) => ({
                                ...d,
                                province: byVenture ? d.province || null : null,
                                sector: byVenture ? d.sector || null : null,
                            }));
                            form.post(route('ecosystem.admin.platform-goals.store'), { preserveScroll: true, onSuccess: () => form.reset('target') });
                        }}
                    >
                        Add the goal
                    </Button>
                </section>
            </div>
        </AppLayout>
    );
}
