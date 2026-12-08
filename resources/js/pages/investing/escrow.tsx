import { Head, Link, router, usePage } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { MilestonePlan, type PlanView } from '@/components/investing/milestone-plan';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import AppLayout from '@/layouts/app-layout';
import { useMoney } from '@/lib/money';
import { type SharedData } from '@/types';

interface Payment {
    reference: string;
    amount: number;
    fee: number;
    status: string;
    statusLabel: string;
    venture: string;
    partner: string;
    regulator: string | null;
    licence: string | null;
    feeNote: string | null;
    hostedCheckout: boolean;
    ficaNeeded: boolean;
    instructions: string | null;
    paidAt: string | null;
    releasedAt: string | null;
    refundedAt: string | null;
    releasedSoFar: number;
}

/** S12.2 The investor's escrow payment: pay the licensed partner directly and follow the money. */
interface Vote {
    milestoneId: number;
    position: number;
    title: string;
    closes: string | null;
    ballot: number;
    choice: string | null;
}

export default function EscrowPayment({
    payment,
    plan,
    parts,
    vote,
}: {
    payment: Payment;
    plan: PlanView | null;
    parts: Record<string, number>;
    vote: Vote | null;
}) {
    const money = useMoney();
    const { errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const waiting = payment.status === 'awaiting_payment';

    return (
        <AppLayout breadcrumbs={[{ title: 'Escrow payment', href: `/escrow/${payment.reference}` }]}>
            <Head title="Escrow payment" />
            <div className="mx-auto w-full max-w-2xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={`Reference ${payment.reference}`}
                    title={`Your investment in ${payment.venture}`}
                    description={`${payment.partner} holds the money until our team verifies the round. Grassroots Enterprise never holds investors' money.`}
                />
                <section className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                    <div className="flex flex-wrap items-center gap-2">
                        <strong className="flex-1 text-2xl">{money(payment.amount)}</strong>
                        <Badge variant={payment.status === 'released' ? 'success' : waiting ? 'warning' : 'info'}>{payment.statusLabel}</Badge>
                    </div>
                    {payment.fee > 0 && (
                        <p className="text-muted-foreground">
                            Escrow fee {money(payment.fee)}
                            {payment.feeNote && <> · {payment.feeNote}</>}
                        </p>
                    )}
                    <p className="text-muted-foreground">
                        {payment.partner}
                        {payment.regulator && <> · {payment.regulator}</>}
                        {payment.licence && <> · {payment.licence}</>}
                    </p>
                    {payment.paidAt && <p>Received in escrow on {payment.paidAt}.</p>}
                    {payment.releasedAt && (
                        <p>
                            Released to {payment.venture} on {payment.releasedAt}.
                        </p>
                    )}
                    {payment.refundedAt && <p>Refunded on {payment.refundedAt}.</p>}
                </section>
                {vote && (
                    <section className="space-y-2 rounded-xl border border-amber-500 p-4 text-sm">
                        <h2 className="font-semibold">
                            Vote: milestone {vote.position} ({vote.title}) was missed
                        </h2>
                        <p>
                            Extend the target date by 60 days, or refund the money still in escrow. Votes count by money in escrow; voting closes on{' '}
                            {vote.closes}. If nobody votes or it is a tie, it is{' '}
                            {vote.ballot === 1 ? 'extended (first time)' : 'refunded (second time)'}.
                        </p>
                        {vote.choice && <p>You voted to {vote.choice}. You can change your vote until it closes.</p>}
                        <div className="flex gap-2">
                            <Button
                                variant={vote.choice === 'extend' ? 'default' : 'outline'}
                                onClick={() =>
                                    router.post(route('investing.milestones.vote', vote.milestoneId), { choice: 'extend' }, { preserveScroll: true })
                                }
                            >
                                Extend by 60 days
                            </Button>
                            <Button
                                variant={vote.choice === 'refund' ? 'default' : 'outline'}
                                onClick={() =>
                                    router.post(route('investing.milestones.vote', vote.milestoneId), { choice: 'refund' }, { preserveScroll: true })
                                }
                            >
                                Refund the rest
                            </Button>
                        </div>
                        <InputError message={errors.vote} />
                    </section>
                )}
                {plan && (
                    <section className="space-y-2">
                        <h2 className="font-semibold">Milestones</h2>
                        <p className="text-muted-foreground text-sm">
                            Your money is released in stages. {money(payment.releasedSoFar)} of {money(payment.amount)} has been released so far; the
                            rest stays in escrow until our team approves each milestone.
                        </p>
                        <MilestonePlan plan={plan} amount={payment.amount} parts={parts} />
                    </section>
                )}
                {waiting && payment.ficaNeeded && (
                    <p className="rounded-lg border p-3 text-sm">
                        Complete <Link href="/investor/fica">FICA for investing</Link> before you pay. It takes a few minutes; our team checks it
                        within 2 working days.
                    </p>
                )}
                {waiting && !payment.ficaNeeded && payment.hostedCheckout && (
                    <section className="space-y-2">
                        <Button onClick={() => router.post(route('investing.escrow.pay', payment.reference))}>Pay with {payment.partner}</Button>
                        <p className="text-muted-foreground text-xs">
                            You pay on {payment.partner}'s secure page. We update this page when they tell us the money arrived.
                        </p>
                        <InputError message={errors.payment} />
                    </section>
                )}
                {waiting && !payment.ficaNeeded && payment.instructions && (
                    <section className="space-y-2 rounded-xl border p-4 text-sm">
                        <h2 className="font-semibold">How to pay</h2>
                        <p className="whitespace-pre-line">{payment.instructions}</p>
                        <p>
                            Always use the reference <strong>{payment.reference}</strong>. Our team confirms the payment with {payment.partner}.
                        </p>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
