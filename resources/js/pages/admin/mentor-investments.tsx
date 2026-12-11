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
export default function MentorInvestments({ entries, rules }: { entries: Entry[]; rules: Rules }) {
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
