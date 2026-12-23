import { router, useForm } from '@inertiajs/react';
import { FileText, Plus } from 'lucide-react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

export interface MoneyRequestRow {
    id: number;
    amount: number;
    category: string;
    purpose: string;
    payee: 'supplier' | 'student';
    payeeLabel: string;
    bank: { bank: string; holder: string; account: string; branch: string } | null;
    status: 'requested' | 'approved' | 'declined' | 'paid' | 'received' | 'problem' | 'cancelled';
    statusLabel: string;
    requestedBy: string;
    requestedAt: string | null;
    note: string | null;
    problem: string | null;
    paidOn: string | null;
    reference: string | null;
    invoiceUrl: string | null;
    proofUrl: string | null;
}

interface Props {
    teamSlug: string;
    requests: MoneyRequestRow[];
    canRequest: boolean;
    isMentor: boolean;
    categories: Record<string, string>;
    payees: Record<string, string>;
    /** S44 The fund this mentor spends from, if any. */
    fund?: { name: string; funder: string } | null;
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';
const TONE: Record<string, 'neutral' | 'info' | 'warning' | 'success' | 'danger'> = {
    requested: 'info',
    approved: 'warning',
    paid: 'warning',
    received: 'success',
    declined: 'neutral',
    cancelled: 'neutral',
    problem: 'danger',
};

/**
 * S30 Money from the mentor: the team asks with the invoice, the mentor approves and pays outside the platform with
 * proof of payment, the team confirms it arrived. Steps are shown on each request, so everyone knows who acts next.
 */
export function MoneyRequests({ teamSlug, requests, canRequest, isMentor, categories, payees, fund = null }: Props) {
    const zar = useMoney();
    const [asking, setAsking] = useState(false);
    const ask = useForm({
        category: 'prototype',
        amount: '',
        purpose: '',
        payee: 'supplier',
        supplier_name: '',
        invoice: null as File | null,
        bank: '',
        holder: '',
        account: '',
        branch: '',
    });

    return (
        <section aria-labelledby="money-h" className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 id="money-h" className="font-semibold">
                    Money requests
                </h2>
                {canRequest && !asking && (
                    <Button size="sm" onClick={() => setAsking(true)}>
                        <Plus className="size-4" /> Ask your mentor for money
                    </Button>
                )}
            </div>
            <p className="text-muted-foreground text-sm">
                The team asks with the invoice or quote. The mentor approves and pays the supplier or the team lead directly from their own bank, then
                uploads the proof of payment. The team confirms it arrived, and it is added below for HQ to check. Grassroots Enterprise never holds
                the money.
            </p>

            {asking && (
                <form
                    className="bg-card grid items-start gap-3 rounded-xl border p-4 sm:grid-cols-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        ask.post(route('mentorship.money.store', teamSlug), {
                            forceFormData: true,
                            preserveScroll: true,
                            onSuccess: () => {
                                ask.reset();
                                setAsking(false);
                            },
                        });
                    }}
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="m-amount">Amount (R)</Label>
                        <Input
                            id="m-amount"
                            inputMode="numeric"
                            value={ask.data.amount}
                            onChange={(e) => ask.setData('amount', e.target.value.replace(/\D/g, '').slice(0, 8))}
                        />
                        <InputError message={ask.errors.amount} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="m-cat">What for</Label>
                        <select
                            id="m-cat"
                            className={selectClass}
                            value={ask.data.category}
                            onChange={(e) => ask.setData('category', e.target.value)}
                        >
                            {Object.entries(categories).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1.5 sm:col-span-2">
                        <Label htmlFor="m-purpose">Explain what the money is for</Label>
                        <Input
                            id="m-purpose"
                            placeholder="For example: solar panels and a compressor for the first fridge prototype"
                            value={ask.data.purpose}
                            onChange={(e) => ask.setData('purpose', e.target.value)}
                        />
                        <InputError message={ask.errors.purpose} />
                    </div>
                    <div className="grid gap-1.5 sm:col-span-2">
                        <Label htmlFor="m-invoice">Invoice or quote (PDF or photo)</Label>
                        <Input
                            id="m-invoice"
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png"
                            onChange={(e) => ask.setData('invoice', e.target.files?.[0] ?? null)}
                        />
                        <InputError message={ask.errors.invoice} />
                    </div>
                    <fieldset className="grid gap-2 sm:col-span-2">
                        <legend className="mb-1 text-sm font-medium">Who should the mentor pay?</legend>
                        <div className="grid gap-2 sm:grid-cols-2" role="radiogroup">
                            {Object.entries(payees).map(([k, v]) => (
                                <button
                                    key={k}
                                    type="button"
                                    role="radio"
                                    aria-checked={ask.data.payee === k}
                                    onClick={() => ask.setData('payee', k)}
                                    className={cn(
                                        'min-h-11 rounded-md border px-3 py-2 text-left text-sm',
                                        ask.data.payee === k ? 'border-primary bg-primary/5 ring-primary font-medium ring-1' : 'hover:bg-muted',
                                    )}
                                >
                                    {v}
                                </button>
                            ))}
                        </div>
                    </fieldset>
                    {ask.data.payee === 'supplier' ? (
                        <div className="grid gap-1.5 sm:col-span-2">
                            <Label htmlFor="m-supplier">Supplier's name (as on the invoice; their bank details are on it)</Label>
                            <Input id="m-supplier" value={ask.data.supplier_name} onChange={(e) => ask.setData('supplier_name', e.target.value)} />
                            <InputError message={ask.errors.supplier_name} />
                        </div>
                    ) : (
                        <>
                            <div className="grid gap-1.5">
                                <Label htmlFor="m-bank">Bank</Label>
                                <Input
                                    id="m-bank"
                                    placeholder="For example Capitec"
                                    value={ask.data.bank}
                                    onChange={(e) => ask.setData('bank', e.target.value)}
                                />
                                <InputError message={ask.errors.bank} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="m-holder">Account holder</Label>
                                <Input id="m-holder" value={ask.data.holder} onChange={(e) => ask.setData('holder', e.target.value)} />
                                <InputError message={ask.errors.holder} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="m-account">Account number</Label>
                                <Input
                                    id="m-account"
                                    inputMode="numeric"
                                    value={ask.data.account}
                                    onChange={(e) => ask.setData('account', e.target.value.replace(/\D/g, '').slice(0, 16))}
                                />
                                <InputError message={ask.errors.account} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="m-branch">Branch code</Label>
                                <Input
                                    id="m-branch"
                                    inputMode="numeric"
                                    value={ask.data.branch}
                                    onChange={(e) => ask.setData('branch', e.target.value.replace(/\D/g, '').slice(0, 6))}
                                />
                                <InputError message={ask.errors.branch} />
                            </div>
                            <p className="text-muted-foreground text-xs sm:col-span-2">
                                Kept encrypted. Only your mentor sees the full account number, and only to pay this request.
                            </p>
                        </>
                    )}
                    <div className="flex gap-2 sm:col-span-2">
                        <Button type="submit" disabled={ask.processing}>
                            Send request
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => setAsking(false)}>
                            Cancel
                        </Button>
                    </div>
                </form>
            )}

            <ul className="space-y-3">
                {requests.length === 0 && !asking && <li className="text-muted-foreground rounded-xl border p-4 text-sm">No money requests yet.</li>}
                {requests.map((r) => (
                    <RequestCard key={r.id} r={r} teamSlug={teamSlug} isMentor={isMentor} zar={zar} fund={fund} />
                ))}
            </ul>
        </section>
    );
}

function RequestCard({
    r,
    teamSlug,
    isMentor,
    zar,
    fund,
}: {
    r: MoneyRequestRow;
    teamSlug: string;
    isMentor: boolean;
    zar: (n: number) => string;
    fund: Props['fund'];
}) {
    const decide = useForm({ decision: '', note: '' });
    const pay = useForm({ paid_on: '', payment_reference: '', proof: null as File | null, own_money: false as boolean });
    const confirm = useForm({ received: true as boolean, note: '' });
    const [notReceived, setNotReceived] = useState(false);
    const url = (action: string) => route(`mentorship.money.${action}`, [teamSlug, r.id]);

    return (
        <li className="bg-card space-y-3 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="font-display text-lg font-semibold">{zar(r.amount)}</p>
                    <p className="text-muted-foreground text-xs">
                        {r.category} · asked by {r.requestedBy} on {r.requestedAt} · pay {r.payeeLabel}
                    </p>
                </div>
                <Badge variant={TONE[r.status] ?? 'neutral'}>{r.statusLabel}</Badge>
            </div>
            <p>{r.purpose}</p>
            <div className="flex flex-wrap gap-3 text-xs">
                {r.invoiceUrl && (
                    <a href={r.invoiceUrl} className="text-primary inline-flex items-center gap-1 underline">
                        <FileText className="size-3.5" aria-hidden /> Invoice or quote
                    </a>
                )}
                {r.proofUrl && (
                    <a href={r.proofUrl} className="text-primary inline-flex items-center gap-1 underline">
                        <FileText className="size-3.5" aria-hidden /> Proof of payment
                    </a>
                )}
                {r.paidOn && (
                    <span className="text-muted-foreground">
                        Paid {r.paidOn} · ref {r.reference}
                    </span>
                )}
            </div>
            {r.bank && (
                <p className="bg-muted/50 rounded-md p-2 text-xs">
                    Pay to {r.bank.holder}, {r.bank.bank}, account {r.bank.account}, branch {r.bank.branch}
                </p>
            )}
            {r.note && <p className="text-muted-foreground text-xs">Mentor's note: {r.note}</p>}
            {r.problem && <p className="text-xs text-red-700 dark:text-red-300">Team says: {r.problem}</p>}

            {/* Mentor: approve or decline. */}
            {isMentor && r.status === 'requested' && (
                <div className="grid gap-2 border-t pt-3">
                    <Input
                        aria-label="Note to the team (needed to decline)"
                        placeholder="Note to the team (needed to decline)"
                        value={decide.data.note}
                        onChange={(e) => decide.setData('note', e.target.value)}
                    />
                    <InputError message={decide.errors.note} />
                    <div className="flex flex-wrap gap-2">
                        <Button
                            size="sm"
                            disabled={decide.processing}
                            onClick={() => {
                                decide.transform((d) => ({ ...d, decision: 'approve' }));
                                decide.post(url('decide'), { preserveScroll: true });
                            }}
                        >
                            Approve
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={decide.processing}
                            onClick={() => {
                                decide.transform((d) => ({ ...d, decision: 'decline' }));
                                decide.post(url('decide'), { preserveScroll: true });
                            }}
                        >
                            Decline
                        </Button>
                    </div>
                </div>
            )}

            {/* Mentor: paid, with proof. */}
            {isMentor && (r.status === 'approved' || r.status === 'problem') && (
                <form
                    className="grid items-start gap-2 border-t pt-3 sm:grid-cols-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        pay.post(url('paid'), { forceFormData: true, preserveScroll: true });
                    }}
                >
                    <p className="font-medium sm:col-span-3">Pay from your bank, then record it here</p>
                    <div className="grid gap-1">
                        <Label htmlFor={`paid-${r.id}`}>Date paid</Label>
                        <DateInput id={`paid-${r.id}`} value={pay.data.paid_on} onValue={(v) => pay.setData('paid_on', v)} showHint={false} />
                        <InputError message={pay.errors.paid_on} />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor={`ref-${r.id}`}>Payment reference</Label>
                        <Input
                            id={`ref-${r.id}`}
                            value={pay.data.payment_reference}
                            onChange={(e) => pay.setData('payment_reference', e.target.value)}
                        />
                        <InputError message={pay.errors.payment_reference} />
                    </div>
                    {fund && (
                        <label className="flex items-start gap-2 text-sm sm:col-span-2">
                            <input
                                type="checkbox"
                                className="mt-1 size-4"
                                checked={pay.data.own_money}
                                onChange={(e) => pay.setData('own_money', e.target.checked)}
                            />
                            <span>
                                Paid with my own money, not from “{fund.name}” ({fund.funder})
                            </span>
                        </label>
                    )}
                    <div className="grid gap-1">
                        <Label htmlFor={`proof-${r.id}`}>Proof of payment</Label>
                        <Input
                            id={`proof-${r.id}`}
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png"
                            onChange={(e) => pay.setData('proof', e.target.files?.[0] ?? null)}
                        />
                        <InputError message={pay.errors.proof} />
                    </div>
                    <Button type="submit" size="sm" className="justify-self-start sm:col-span-3" disabled={pay.processing}>
                        I have paid
                    </Button>
                </form>
            )}

            {/* Team: confirm it arrived. */}
            {!isMentor && r.status === 'paid' && (
                <div className="grid gap-2 border-t pt-3">
                    <p className="font-medium">Did the money arrive{r.payee === 'supplier' ? ' at the supplier' : ' in your account'}?</p>
                    {notReceived && (
                        <>
                            <Input
                                aria-label="What is wrong"
                                placeholder="For example: the supplier has not seen the money yet"
                                value={confirm.data.note}
                                onChange={(e) => confirm.setData('note', e.target.value)}
                            />
                            <InputError message={confirm.errors.note} />
                        </>
                    )}
                    <div className="flex flex-wrap gap-2">
                        <Button
                            size="sm"
                            disabled={confirm.processing}
                            onClick={() => {
                                confirm.transform((d) => ({ ...d, received: true }));
                                confirm.post(url('confirm'), { preserveScroll: true });
                            }}
                        >
                            Yes, it arrived
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={confirm.processing}
                            onClick={() => {
                                if (!notReceived) return setNotReceived(true);
                                confirm.transform((d) => ({ ...d, received: false }));
                                confirm.post(url('confirm'), { preserveScroll: true });
                            }}
                        >
                            {notReceived ? 'Send to my mentor and HQ' : 'No, not yet'}
                        </Button>
                    </div>
                </div>
            )}

            {!isMentor && r.status === 'requested' && (
                <button
                    type="button"
                    className="text-muted-foreground text-xs underline"
                    onClick={() => router.post(url('cancel'), {}, { preserveScroll: true })}
                >
                    Cancel this request
                </button>
            )}
        </li>
    );
}
