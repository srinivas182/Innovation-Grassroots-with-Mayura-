import { useMoney } from '@/lib/money';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { AcademyBadge, type Academy } from '@/components/investing/academy-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { StatTile } from '@/components/ui/stat-tile';
import AppLayout from '@/layouts/app-layout';
import { label } from '@/lib/labels';
import { type SharedData } from '@/types';

interface Props {
    holdings: {
        venture: string;
        slug: string;
        sector: string | null;
        amount: number;
        percent: number | null;
        via?: string | null;
        nomineeReference?: string | null;
        closedOn: string;
        exit: string | null;
        shares?: number | null;
        estimate?: { value: number; price: number; roundOn: string } | null;
    }[];
    goals: { investments: number | null; amount: number | null; sectors: string[]; madeThisYear: number; investedThisYear: number; inFocus: number };
    settings: { public: boolean; amounts: boolean; stakes: boolean; url: string };
    sectors: string[];
    academy: Academy;
}

const pct = (part: number, whole: number | null) => (whole ? Math.min(100, Math.round((part / whole) * 100)) : 0);

/** S7-C2 The investor's portfolio, goals with progress, and public-page privacy. */
export default function MyPortfolio({ holdings, goals, settings, sectors, academy }: Props) {
    const rand = useMoney();
    const { flash } = usePage<SharedData>().props;
    const form = useForm<{ goal_investments: string; goal_amount: string; goal_sectors: string[] }>({
        goal_investments: goals.investments === null ? '' : String(goals.investments),
        goal_amount: goals.amount === null ? '' : String(goals.amount),
        goal_sectors: goals.sectors,
    });
    const save = (patch: Partial<{ portfolio_public: boolean; portfolio_amounts: boolean; portfolio_stakes: boolean }>) =>
        router.put(
            route('investing.portfolio.update'),
            { portfolio_public: settings.public, portfolio_amounts: settings.amounts, portfolio_stakes: settings.stakes, ...patch },
            { preserveScroll: true },
        );

    return (
        <AppLayout breadcrumbs={[{ title: 'My portfolio', href: '/investor/portfolio' }]}>
            <Head title="My portfolio" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow="Investing"
                    title="My portfolio"
                    description="Investments in rounds our team has checked, your goals for the year, and what your public page shows."
                />
                <AcademyBadge academy={academy} />
                <div className="grid gap-3 sm:grid-cols-3">
                    <StatTile
                        label="Investments this year"
                        value={`${goals.madeThisYear}${goals.investments ? ` of ${goals.investments}` : ''}`}
                        hint={goals.investments ? `${pct(goals.madeThisYear, goals.investments)}% of your goal` : 'Set a goal below'}
                    />
                    <StatTile
                        label="Invested this year"
                        value={rand(goals.investedThisYear)}
                        hint={goals.amount ? `${pct(goals.investedThisYear, goals.amount)}% of ${rand(goals.amount)}` : 'Set a goal below'}
                    />
                    <StatTile label="In your focus sectors" value={`${goals.inFocus} of ${holdings.length}`} />
                </div>
                <section className="space-y-2">
                    <h2 className="font-semibold">Investments</h2>
                    {holdings.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Investments show here once a round you committed to is closed and checked.</p>
                    ) : (
                        <ul className="divide-y rounded-xl border text-sm">
                            {holdings.map((h) => (
                                <li key={`${h.slug}-${h.closedOn}`} className="flex flex-wrap items-center gap-3 p-3">
                                    <Link className="flex-1 font-medium underline" href={`/investor/portfolio/${h.slug}`}>
                                        {h.venture}
                                    </Link>
                                    {h.exit && <Badge variant="success">{h.exit}</Badge>}
                                    <span>{rand(h.amount)}</span>
                                    {h.percent !== null && <span>{h.percent}%</span>}
                                    {h.via && (
                                        <span className="text-muted-foreground w-full text-xs">
                                            Through {h.via}
                                            {h.nomineeReference && <> · nominee reference {h.nomineeReference}</>}
                                        </span>
                                    )}
                                    <span className="text-muted-foreground text-xs">Closed {h.closedOn}</span>
                                    {h.estimate ? (
                                        <span className="w-full text-xs">
                                            Estimated value {rand(h.estimate.value)}: your shares at the {h.estimate.roundOn} round price (R
                                            {h.estimate.price}). An estimate, not a price you could sell at.
                                        </span>
                                    ) : (
                                        !h.exit && (
                                            <span className="text-muted-foreground w-full text-xs">
                                                No verified round in the last 3 years, so no estimate.
                                            </span>
                                        )
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {holdings.some((h) => h.estimate) && (
                        <p className="text-muted-foreground text-xs">
                            Estimated portfolio value {rand(holdings.reduce((t, h) => t + (h.estimate?.value ?? 0), 0))}. Estimates use each venture's
                            latest verified round in the last 3 years. Unlisted shares are hard to sell and may be worth much less, or nothing.
                        </p>
                    )}
                </section>
                <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">Goals for the year</h2>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <label className="space-y-1">
                            <span>Number of investments</span>
                            <Input
                                type="number"
                                min={1}
                                value={form.data.goal_investments}
                                onChange={(e) => form.setData('goal_investments', e.target.value)}
                            />
                            <InputError message={form.errors.goal_investments} />
                        </label>
                        <label className="space-y-1">
                            <span>Amount (R)</span>
                            <Input
                                type="number"
                                min={1000}
                                value={form.data.goal_amount}
                                onChange={(e) => form.setData('goal_amount', e.target.value)}
                            />
                            <InputError message={form.errors.goal_amount} />
                        </label>
                    </div>
                    <fieldset className="flex flex-wrap gap-3">
                        <legend className="mb-1">Focus sectors</legend>
                        {sectors.map((s) => (
                            <label key={s} className="flex items-center gap-1.5">
                                <Checkbox
                                    checked={form.data.goal_sectors.includes(s)}
                                    onCheckedChange={(v) =>
                                        form.setData(
                                            'goal_sectors',
                                            v === true ? [...form.data.goal_sectors, s] : form.data.goal_sectors.filter((x) => x !== s),
                                        )
                                    }
                                    aria-label={label(s)}
                                />
                                {label(s)}
                            </label>
                        ))}
                    </fieldset>
                    {flash?.status === 'goals-saved' && <p className="text-green-700 dark:text-green-300">Goals saved.</p>}
                    <Button
                        variant="outline"
                        onClick={() => {
                            form.transform((d) => ({ ...d, goal_investments: d.goal_investments || null, goal_amount: d.goal_amount || null }));
                            form.put(route('investing.goals.update'), { preserveScroll: true });
                        }}
                    >
                        Save goals
                    </Button>
                </section>
                <section className="space-y-2 text-sm">
                    <h2 className="font-semibold">Your public page</h2>
                    <p className="text-muted-foreground">
                        If you make it public, the ventures you backed are listed. Amounts and stake sizes stay private unless you choose to show
                        them.
                    </p>
                    <div className="flex flex-wrap gap-4">
                        {(
                            [
                                ['public', 'portfolio_public', 'Show my portfolio publicly'],
                                ['amounts', 'portfolio_amounts', 'Show amounts'],
                                ['stakes', 'portfolio_stakes', 'Show stake sizes'],
                            ] as const
                        ).map(([key, field, label]) => (
                            <label key={key} className="flex items-center gap-2">
                                <Checkbox
                                    checked={settings[key]}
                                    disabled={key !== 'public' && !settings.public}
                                    onCheckedChange={(v) => save({ [field]: v === true })}
                                    aria-label={label}
                                />
                                {label}
                            </label>
                        ))}
                        {settings.public && (
                            <Link className="underline" href={settings.url}>
                                View public page
                            </Link>
                        )}
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
