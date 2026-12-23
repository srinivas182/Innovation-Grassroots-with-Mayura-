import { Head, router, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/lib/money';
import { type SharedData } from '@/types';

interface Entry {
    id: number;
    category: string;
    amount: number;
    spentOn: string;
    description: string;
    hasReceipt: boolean;
    verified: boolean;
    mentor: string;
    team: string;
}

interface Rules {
    equity_cap: number;
    min_vesting_months: number;
    revenue_share_cap_percent: number;
}

/** S19.2 Staff check mentors' receipts; administrators set the fair-terms rules from the securities lawyer. */
type Problem = {
    id: number;
    team: string;
    teamSlug: string;
    mentor: string;
    amount: number;
    reference: string | null;
    paidOn: string | null;
    note: string | null;
    proofUrl: string | null;
};

export default function MentorInvestments({ entries, rules, problems = [] }: { entries: Entry[]; rules: Rules; problems?: Problem[] }) {
    const zar = useMoney();
    const { auth } = usePage<SharedData>().props;
    const isAdmin = (auth.roles ?? []).includes('admin');
    const terms = useForm({ ...rules });
    const save: FormEventHandler = (e) => {
        e.preventDefault();
        terms.put(route('mentorship.admin.terms'), { preserveScroll: true });
    };
    const errors = usePage().props.errors as Record<string, string>;

    return (
        <AppLayout breadcrumbs={[{ title: 'Mentor investment', href: '/admin/mentor-investments' }]}>
            <Head title="Mentor investment" />
            <div className="space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Mentor investment"
                    description="Mentors record what they put into teams. Open the receipt and mark it checked only when it matches the entry."
                />
                {problems.length > 0 && (
                    <section
                        aria-labelledby="problems-h"
                        className="space-y-2 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-950 dark:bg-amber-950/40 dark:text-amber-300"
                    >
                        <h2 id="problems-h" className="font-semibold text-amber-950 dark:text-amber-300">
                            Payments a team says it did not receive ({problems.length})
                        </h2>
                        <ul className="divide-y divide-amber-200 text-sm">
                            {problems.map((p) => (
                                <li key={p.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
                                    <span className="min-w-0 flex-1">
                                        <span className="font-medium">
                                            {p.mentor} → {p.team}: R{p.amount.toLocaleString('en-ZA')}
                                        </span>
                                        <span className="block text-xs text-amber-900 dark:text-amber-300">
                                            Paid {p.paidOn ?? '—'} · ref {p.reference ?? '—'} · “{p.note}”
                                        </span>
                                    </span>
                                    {p.proofUrl && (
                                        <a href={p.proofUrl} className="text-primary text-xs underline">
                                            Proof of payment
                                        </a>
                                    )}
                                    <a href={`/teams/${p.teamSlug}/mentor-investment`} className="text-primary text-xs underline">
                                        Open the team's mentor money
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
                {isAdmin && (
                    <form onSubmit={save} className="bg-card grid gap-3 rounded-xl border p-4 sm:grid-cols-4">
                        <h2 className="font-semibold sm:col-span-4">Fair terms for mentor offers</h2>
                        <div className="grid gap-1.5">
                            <Label htmlFor="cap">Most shares a mentor may ask (%)</Label>
                            <Input
                                id="cap"
                                type="number"
                                step="0.1"
                                value={terms.data.equity_cap}
                                onChange={(e) => terms.setData('equity_cap', Number(e.target.value))}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="vest">Shortest vesting (months)</Label>
                            <Input
                                id="vest"
                                type="number"
                                value={terms.data.min_vesting_months}
                                onChange={(e) => terms.setData('min_vesting_months', Number(e.target.value))}
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="rev">Largest revenue share (%)</Label>
                            <Input
                                id="rev"
                                type="number"
                                step="0.1"
                                value={terms.data.revenue_share_cap_percent}
                                onChange={(e) => terms.setData('revenue_share_cap_percent', Number(e.target.value))}
                            />
                        </div>
                        <div className="flex items-end">
                            <Button type="submit" disabled={terms.processing}>
                                Save
                            </Button>
                        </div>
                        <p className="text-muted-foreground text-xs sm:col-span-4">Working figures until the securities lawyer confirms them.</p>
                    </form>
                )}
                <InputError message={errors.verify} />
                <ul className="divide-y rounded-xl border">
                    {entries.length === 0 && <li className="text-muted-foreground p-4 text-sm">Nothing recorded yet.</li>}
                    {entries.map((e) => (
                        <li key={e.id} className="flex flex-wrap items-center gap-3 p-3 text-sm">
                            <div className="min-w-0 flex-1">
                                <p className="font-medium">
                                    {e.mentor} → {e.team}: {zar(e.amount)} · {e.category}{' '}
                                    <Badge variant={e.verified ? 'success' : 'neutral'}>{e.verified ? 'Checked' : 'Not checked'}</Badge>
                                </p>
                                <p className="text-muted-foreground">
                                    {e.description} · {e.spentOn}
                                </p>
                            </div>
                            {e.hasReceipt && (
                                <a href={route('mentorship.admin.investments.receipt', e.id)} className="text-primary underline">
                                    Receipt
                                </a>
                            )}
                            <Button
                                size="sm"
                                variant={e.verified ? 'outline' : 'default'}
                                onClick={() =>
                                    router.post(route('mentorship.admin.investments.verify', e.id), { verify: !e.verified }, { preserveScroll: true })
                                }
                            >
                                {e.verified ? 'Remove check' : 'Mark receipt checked'}
                            </Button>
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
