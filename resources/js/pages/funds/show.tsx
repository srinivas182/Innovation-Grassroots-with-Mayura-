import { Head, router, useForm } from '@inertiajs/react';
import { Check, ShieldAlert } from 'lucide-react';

import { askConfirm } from '@/components/app-feedback';
import { PeriodChart, type Periods, StakeList, type StakeRow, SupplierPayments, type SupplierRow } from '@/components/funding/periods';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Ring, StatTiles } from '@/components/ux/charts';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/lib/money';

interface Group {
    label: string;
    amount: number;
    count: number;
}
interface Props {
    fund: {
        id: number;
        name: string;
        funder: string;
        kind: string;
        status: string;
        pledged: number;
        spent: number;
        mentors: number;
        purpose: string;
    };
    report: {
        pledged: number;
        spent: number;
        left: number;
        checked: number;
        byTeam: Group[];
        byMentor: Group[];
        byPurpose: Group[];
        spends: { id: number; on: string; team: string; mentor: string; purpose: string; description: string; amount: number; checked: boolean }[];
    };
    mentors: { id: number; name: string; status: string; since: string | null; contribution: string }[];
    periods: Periods;
    suppliers: SupplierRow[];
    stakes: StakeRow[];
    canManage: boolean;
    legal: string;
    stakeRule: string;
}

/** S45 What a funder sees: who spent how much, on which team and for what. No bank, contact or personal details. */
export default function FundShow({ fund, report, mentors, canManage, legal, stakeRule, periods, suppliers, stakes }: Props) {
    const zar = useMoney();
    const invite = useForm({ email: '' });
    const used = report.pledged ? Math.round((report.spent / report.pledged) * 100) : 0;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Funds', href: '/funds' },
                { title: fund.name, href: `/funds/${fund.id}` },
            ]}
        >
            <Head title={fund.name} />
            <div className="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow={fund.funder} title={fund.name} description={fund.purpose} />
                <p className="flex gap-2 rounded-2xl bg-amber-50 p-3 text-sm text-amber-950 dark:bg-amber-950/40 dark:text-amber-100">
                    <ShieldAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0" /> {legal}
                </p>

                <section className="bg-card flex items-center gap-4 rounded-2xl border p-4">
                    <Ring percent={used} size={72} label="Share of the fund used" />
                    <div className="min-w-0 flex-1 text-sm">
                        <p className="font-semibold">
                            {zar(report.spent)} spent of {zar(report.pledged)}
                        </p>
                        <p className="text-muted-foreground">{stakeRule}</p>
                    </div>
                </section>
                <StatTiles
                    items={[
                        { label: 'Left', value: zar(report.left) },
                        { label: 'Receipts checked by HQ', value: zar(report.checked) },
                        { label: 'Mentors', value: String(mentors.filter((m) => m.status === 'active').length) },
                        { label: 'Teams', value: String(report.byTeam.length) },
                    ]}
                />

                <div className="grid gap-4 md:grid-cols-3">
                    {(
                        [
                            ['By team', report.byTeam],
                            ['By mentor', report.byMentor],
                            ['By purpose', report.byPurpose],
                        ] as const
                    ).map(([title, g]) => (
                        <section key={title} className="bg-card space-y-3 rounded-2xl border p-4" aria-label={title}>
                            <h2 className="font-semibold">{title}</h2>
                            {g.length === 0 ? <p className="text-muted-foreground text-sm">Nothing spent yet.</p> : <Bars rows={g} zar={zar} />}
                        </section>
                    ))}
                </div>

                <PeriodChart periods={periods} />
                <StakeList rows={stakes} />
                <SupplierPayments rows={suppliers} />

                <section className="space-y-2" aria-labelledby="spends">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="spends" className="font-semibold">
                            Every spend
                        </h2>
                        <a
                            className="inline-flex min-h-10 items-center gap-1 text-sm font-medium text-[#0b5f46] underline dark:text-emerald-200"
                            href={`/funds/${fund.id}/export.csv`}
                        >
                            Download (CSV)
                        </a>
                    </div>
                    {report.spends.length === 0 ? (
                        <p className="text-muted-foreground bg-card rounded-2xl border p-4 text-sm">
                            When a mentor in this fund pays for something a team needs, it shows here with the team, the purpose and whether HQ
                            checked the receipt.
                        </p>
                    ) : (
                        <ul className="bg-card divide-y rounded-2xl border">
                            {report.spends.map((s) => (
                                <li key={s.id} className="flex flex-wrap items-start gap-x-4 gap-y-1 px-4 py-3 text-sm">
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium">
                                            {s.team} · {s.purpose}
                                        </span>
                                        <span className="text-muted-foreground block text-xs">
                                            {s.on} · by {s.mentor} · {s.description}
                                        </span>
                                    </span>
                                    <span className="text-right">
                                        <span className="block font-semibold tabular-nums">{zar(s.amount)}</span>
                                        {s.checked && (
                                            <span className="inline-flex items-center gap-1 text-xs text-[#0b5f46] dark:text-emerald-200">
                                                <Check aria-hidden="true" className="size-3" /> Receipt checked
                                            </span>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="space-y-2" aria-labelledby="mentors">
                    <h2 id="mentors" className="font-semibold">
                        Mentors
                    </h2>
                    <ul className="bg-card divide-y rounded-2xl border text-sm">
                        {mentors.length === 0 && (
                            <li className="text-muted-foreground p-4">No mentors yet. Invite them by the email they use on the platform.</li>
                        )}
                        {mentors.map((m) => (
                            <li key={m.id} className="flex items-center gap-3 px-4 py-2.5">
                                <span className="min-w-0 flex-1">
                                    {m.status === 'active' || m.status === 'left' ? (
                                        <a href={m.contribution} className="font-medium hover:underline">
                                            {m.name}
                                        </a>
                                    ) : (
                                        m.name
                                    )}
                                </span>
                                <span className="text-muted-foreground text-xs">
                                    {m.status === 'active'
                                        ? `Since ${m.since}`
                                        : m.status === 'invited'
                                          ? 'Invited'
                                          : m.status === 'declined'
                                            ? 'Declined'
                                            : 'Left'}
                                </span>
                            </li>
                        ))}
                    </ul>
                    {canManage && fund.status === 'active' && (
                        <form
                            className="flex flex-wrap gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                invite.post(route('mentorship.funds.invite', fund.id), { preserveScroll: true, onSuccess: () => invite.reset() });
                            }}
                        >
                            <Input
                                className="min-w-0 flex-1"
                                type="email"
                                aria-label="Mentor's email"
                                placeholder="mentor@example.co.za"
                                value={invite.data.email}
                                onChange={(e) => invite.setData('email', e.target.value)}
                            />
                            <Button type="submit" disabled={!invite.data.email || invite.processing}>
                                Invite mentor
                            </Button>
                            <InputError className="w-full" message={invite.errors.email} />
                        </form>
                    )}
                </section>

                {canManage && fund.status === 'active' && (
                    <Button
                        variant="ghost"
                        onClick={async () =>
                            (await askConfirm('Close this fund? Mentors stop spending from it; the record stays.', { destructive: true })) &&
                            router.post(route('mentorship.funds.close', fund.id))
                        }
                    >
                        Close the fund
                    </Button>
                )}
            </div>
        </AppLayout>
    );
}

/** Label and amount on one line, the bar under it, so long names never squeeze the bar. */
function Bars({ rows, zar }: { rows: readonly Group[]; zar: (n: number) => string }) {
    const top = Math.max(1, ...rows.map((r) => r.amount));
    return (
        <ul className="space-y-3">
            {rows.map((r) => (
                <li key={r.label} className="space-y-1 text-sm">
                    <div className="flex items-baseline justify-between gap-2">
                        <span className="min-w-0 truncate">{r.label}</span>
                        <span className="font-semibold tabular-nums">{zar(r.amount)}</span>
                    </div>
                    <div className="bg-muted h-2 overflow-hidden rounded-full" aria-hidden="true">
                        <div className="h-full rounded-full bg-[#0b7f67]" style={{ width: `${Math.max(3, (r.amount / top) * 100)}%` }} />
                    </div>
                </li>
            ))}
        </ul>
    );
}
