import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { MoneyRequests, type MoneyRequestRow } from '@/components/money-requests';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import { WorkspaceShell, type WorkspaceFrame } from '@/components/workspace/workspace-shell';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/lib/money';

interface Entry {
    id: number;
    category: string;
    amount: number;
    spentOn: string;
    description: string;
    hasReceipt: boolean;
    verified: boolean;
    mentor: string;
    mine: boolean;
}

interface Props {
    team: { slug: string; name: string; shared: boolean };
    isMentor: boolean;
    isLead: boolean;
    entries: Entry[];
    total: number;
    verified: number;
    categories: Record<string, string>;
    requests: MoneyRequestRow[];
    canRequest: boolean;
    payees: Record<string, string>;
    /** S41b Shown as the workspace's Money tab. */
    workspace: WorkspaceFrame | null;
    fund: { name: string; funder: string } | null;
    stake: string | null;
}

/** S19.2 What the team's mentors put in. The team sees every entry; the lead decides whether investors see the total. */
export default function Ledger({
    team,
    isMentor,
    isLead,
    entries,
    total,
    verified,
    categories,
    requests,
    canRequest,
    payees,
    workspace,
    fund,
    stake,
}: Props) {
    const zar = useMoney();
    const form = useForm<{ category: string; amount: string; spent_on: string; description: string; receipt: File | null; own_money: boolean }>({
        category: 'prototype',
        amount: '',
        spent_on: '',
        description: '',
        receipt: null,
        own_money: false,
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('mentorship.ledger.record', team.slug), { preserveScroll: true, forceFormData: true, onSuccess: () => form.reset() });
    };

    const body = (
        <>
            {(stake || fund) && (
                <p className="rounded-2xl bg-sky-50 p-3 text-sm text-sky-950 dark:bg-sky-950/40 dark:text-sky-100">
                    {fund && (
                        <>
                            Your spending counts against “{fund.name}”, funded by {fund.funder}.{' '}
                        </>
                    )}
                    {stake}
                </p>
            )}
            <div className="grid gap-3 sm:grid-cols-2">
                <div className="bg-card rounded-xl border p-4">
                    <p className="text-muted-foreground text-xs">Total put in</p>
                    <p className="font-display text-2xl font-semibold">{zar(total)}</p>
                </div>
                <div className="bg-card rounded-xl border p-4">
                    <p className="text-muted-foreground text-xs">Checked against receipts</p>
                    <p className="font-display text-2xl font-semibold">{zar(verified)}</p>
                </div>
            </div>
            <MoneyRequests
                fund={fund}
                teamSlug={team.slug}
                requests={requests}
                canRequest={canRequest}
                isMentor={isMentor}
                categories={categories}
                payees={payees}
            />
            <h2 className="font-semibold">Recorded investment</h2>
            {isLead && (
                <label className="bg-card flex items-start gap-3 rounded-xl border p-4 text-sm">
                    <Checkbox
                        checked={team.shared}
                        onCheckedChange={(v) =>
                            router.post(route('mentorship.ledger.share', team.slug), { share: v === true }, { preserveScroll: true })
                        }
                        aria-label="Show investors the total"
                    />
                    <span>
                        Show investors the total on our venture passport. It shows that capital is already in the venture. You can change this any
                        time.
                    </span>
                </label>
            )}
            <ul className="divide-y rounded-xl border">
                {entries.length === 0 && <li className="text-muted-foreground p-4 text-sm">Nothing recorded yet.</li>}
                {entries.map((e) => (
                    <li key={e.id} className="flex items-start gap-3 p-3 text-sm">
                        <div className="min-w-0 flex-1">
                            <p className="font-medium">
                                {zar(e.amount)} · {e.category}{' '}
                                <Badge variant={e.verified ? 'success' : 'neutral'}>
                                    {e.verified ? 'Receipt checked' : e.hasReceipt ? 'Receipt added' : 'Self-declared'}
                                </Badge>
                            </p>
                            <p>{e.description}</p>
                            <p className="text-muted-foreground text-xs">
                                {e.mentor} · {e.spentOn}
                            </p>
                        </div>
                        {e.mine && !e.verified && (
                            <Button
                                size="icon"
                                variant="ghost"
                                aria-label="Remove this entry"
                                onClick={() => router.delete(route('mentorship.ledger.forget', [team.slug, e.id]), { preserveScroll: true })}
                            >
                                <Trash2 />
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
            {isMentor && (
                <form onSubmit={submit} className="bg-card grid gap-3 rounded-xl border p-4 sm:grid-cols-2">
                    <h2 className="font-semibold sm:col-span-2">Record what you put in</h2>
                    <div className="grid gap-1.5">
                        <Label htmlFor="cat">What for</Label>
                        <select
                            id="cat"
                            className="border-input bg-background h-10 rounded-md border px-3 text-sm"
                            value={form.data.category}
                            onChange={(e) => form.setData('category', e.target.value)}
                        >
                            {Object.entries(categories).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="amount">Amount (R)</Label>
                        <Input id="amount" type="number" min={1} value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
                        <InputError message={form.errors.amount} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="spent">Date</Label>
                        <DateInput id="spent" value={form.data.spent_on} onValue={(v) => form.setData('spent_on', v)} />
                        <InputError message={form.errors.spent_on} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="receipt">Receipt (PDF or photo, optional)</Label>
                        <Input
                            id="receipt"
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png"
                            onChange={(e) => form.setData('receipt', e.target.files?.[0] ?? null)}
                        />
                        <InputError message={form.errors.receipt} />
                    </div>
                    <div className="grid gap-1.5 sm:col-span-2">
                        <Label htmlFor="desc">Description</Label>
                        <Input id="desc" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                        <InputError message={form.errors.description} />
                    </div>
                    {fund && (
                        <label className="flex items-start gap-2 text-sm sm:col-span-2">
                            <input
                                type="checkbox"
                                className="mt-1 size-4"
                                checked={form.data.own_money}
                                onChange={(e) => form.setData('own_money', e.target.checked)}
                            />
                            <span>My own money, not from “{fund.name}”</span>
                        </label>
                    )}
                    <div className="sm:col-span-2">
                        <Button type="submit" disabled={form.processing}>
                            Add
                        </Button>
                    </div>
                </form>
            )}
        </>
    );

    if (workspace) {
        return (
            <WorkspaceShell frame={workspace} title="Money">
                {body}
            </WorkspaceShell>
        );
    }

    return (
        <AppLayout
            breadcrumbs={[
                { title: team.name, href: `/teams/${team.slug}` },
                { title: 'Mentor investment', href: '#' },
            ]}
        >
            <Head title={`Mentor investment · ${team.name}`} />
            <div className="mx-auto max-w-4xl space-y-6 p-4 md:p-6">
                <PageHeader
                    title="Mentor money"
                    description={`Ask your mentor for money, and see what the mentors have put into ${team.name}. Entries with a receipt HQ has checked are marked.`}
                />
                {body}
            </div>
        </AppLayout>
    );
}
