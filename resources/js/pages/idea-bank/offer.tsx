import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { ProtectionNotice } from '@/components/ideas/idea-bank-extras';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { Conversation, type ConversationData } from '@/components/ux/thread';
import AppLayout from '@/layouts/app-layout';

interface Props {
    offer: {
        id: number;
        idea: { slug: string; title: string };
        deal: string;
        amount: number;
        commission: number;
        commissionPercent: number;
        terms: string | null;
        status: string;
        statusLabel: string;
        document: number | null;
        concludedOn: string | null;
        royaltyPercent?: number | null;
        royaltyYears?: number | null;
        escrow?: { reference: string; toPay: number; received: string | null; released: string | null; instructions: string | null } | null;
    };
    protection?: string;
    role: 'buyer' | 'innovator';
    yourTurn: boolean;
    buyer: string;
    organisation?: string | null;
    mentorDeclared?: boolean;
    messages: { id: number; who: string; kind: string; amount: number | null; body: string | null; at: string }[];
    conversation: ConversationData;
}

const rand = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;
/** S8-C Negotiation (IB-08) and deal (IB-09). The commission is shown on every step, before anyone signs. */
export default function IdeaOffer({ offer, role, yourTurn, buyer, conversation, protection, organisation, mentorDeclared }: Props) {
    const [amount, setAmount] = useState(String(offer.amount));
    const [body, setBody] = useState('');
    const respond = (action: string) =>
        router.post(
            route('ventures.idea-offers.respond', offer.id),
            { action, amount: action === 'counter' ? amount : null, body: body || null },
            { preserveScroll: true, onSuccess: () => setBody('') },
        );

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'My deals', href: '/idea-bank/deals' },
                { title: offer.idea.title, href: `/idea-offers/${offer.id}` },
            ]}
        >
            <Head title={`Offer: ${offer.idea.title}`} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader
                    eyebrow={offer.deal === 'licence' ? 'Licence' : offer.deal === 'royalty' ? 'Licence with royalty' : 'Sale'}
                    title={offer.idea.title}
                    description={(() => {
                        const verb = offer.deal === 'licence' || offer.deal === 'royalty' ? 'licensing it' : 'buying it';
                        return role === 'buyer' ? `You are ${verb}.` : `${buyer} is ${verb}.`;
                    })()}
                />
                {/* S56 who the buyer acts for, and a mentor's declared relationship */}
                <p className="text-sm">
                    Buyer: <span className="font-medium">{buyer}</span>
                    {organisation ? `, for ${organisation}` : ', in their own name'}
                </p>
                {mentorDeclared && (
                    <p
                        role="note"
                        className="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:bg-amber-950/40 dark:text-amber-100"
                    >
                        {role === 'innovator' ? 'This buyer is your mentor' : 'You declared that you mentor this innovator'}. HQ has been told. The
                        innovator decides freely and can decline without giving a reason.
                    </p>
                )}
                {/* S57 The money in one line: the seller gets the price in full; the buyer pays the price plus the commission. */}
                <div className="bg-card grid grid-cols-2 gap-3 rounded-xl border p-4 text-sm sm:grid-cols-4">
                    <div>
                        <p className="text-muted-foreground text-xs">Price on the table (the seller receives this in full)</p>
                        <p className="text-xl font-semibold">{rand(offer.amount)}</p>
                    </div>
                    <div>
                        <p className="text-muted-foreground text-xs">Commission ({offer.commissionPercent}%, paid by the buyer on top)</p>
                        <p className="text-xl font-semibold">+ {rand(offer.commission)}</p>
                    </div>
                    <div>
                        <p className="text-muted-foreground text-xs">The buyer pays in total</p>
                        <p className="text-xl font-semibold">{rand(offer.amount + offer.commission)}</p>
                    </div>
                    <div>
                        <p className="text-muted-foreground text-xs">Status</p>
                        <Badge variant={['concluded', 'transferred'].includes(offer.status) ? 'success' : yourTurn ? 'warning' : 'neutral'}>
                            {yourTurn ? 'Your turn' : offer.statusLabel}
                        </Badge>
                    </div>
                </div>
                {offer.status === 'accepted' && offer.document && (
                    <p className="rounded-xl bg-sky-50 p-3 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-300">
                        Agreed at {rand(offer.amount)}. Both of you sign the agreement with a one-time code.{' '}
                        <Link className="font-medium underline" href={`/documents/legal/${offer.document}`}>
                            Open and sign the agreement
                        </Link>
                    </p>
                )}
                {offer.royaltyPercent && (
                    <p className="text-sm">
                        Royalty: {offer.royaltyPercent}% of revenue from the idea for {offer.royaltyYears} years, paid quarterly with a statement.
                    </p>
                )}
                {offer.status === 'concluded' && offer.escrow && (
                    <div className="space-y-3 rounded-xl bg-sky-50 p-4 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-300">
                        <p className="font-medium">Signed on {offer.concludedOn}. What happens next:</p>
                        {/* S57 Who does each step and what changes the status, so nobody wonders where it comes from. */}
                        <ol className="space-y-2">
                            {[
                                [
                                    'The buyer pays into escrow',
                                    `${rand(offer.escrow.toPay)} (price plus commission) with the reference ${offer.escrow.reference}.`,
                                    'Buyer',
                                    !offer.escrow.received,
                                ],
                                [
                                    'HQ confirms the money arrived',
                                    'The escrow partner tells HQ, and HQ marks the money received. The status then changes to “Paid and transferred” and the full idea is the buyer’s.',
                                    'HQ',
                                    !!offer.escrow.received && !offer.escrow.released,
                                ],
                                ['HQ pays the seller', `The seller receives ${rand(offer.amount)} from escrow. Both of you are told.`, 'HQ', false],
                            ].map(([title, text, who, now], i) => (
                                <li key={i} className="flex gap-3">
                                    <span
                                        className={`flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold ${now ? 'bg-amber-400 text-amber-950' : 'bg-white text-sky-900 dark:bg-sky-900 dark:text-sky-100'}`}
                                    >
                                        {i + 1}
                                    </span>
                                    <span>
                                        <span className="font-medium">{title as string}</span>{' '}
                                        <span className="text-xs opacity-80">· done by {who as string}</span>
                                        {now && (
                                            <span className="ml-1 rounded-full bg-amber-400 px-2 py-0.5 text-[11px] font-semibold text-amber-950">
                                                Now
                                            </span>
                                        )}
                                        <span className="block">{text as string}</span>
                                    </span>
                                </li>
                            ))}
                        </ol>
                        {role === 'buyer' && offer.escrow.instructions && (
                            <p className="rounded-lg bg-white p-3 dark:bg-sky-950">
                                {offer.escrow.instructions.replace('{reference}', offer.escrow.reference)}
                            </p>
                        )}
                        <p className="text-xs">You get a message at each step. This page shows the latest status whenever you open it.</p>
                    </div>
                )}
                {offer.status === 'transferred' && (
                    <p className="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                        Complete. {offer.escrow?.received && `Funds received ${offer.escrow.received}. `}
                        {offer.escrow?.released
                            ? `Paid to the innovator ${offer.escrow.released}.`
                            : offer.amount > 0
                              ? 'Payout to the innovator is being processed.'
                              : ''}
                    </p>
                )}
                {protection && <ProtectionNotice text={protection} />}
                <Conversation data={conversation} />
                {offer.status === 'open' && (
                    <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                        <label className="block space-y-1">
                            <span>Message (optional)</span>
                            <Textarea rows={2} value={body} onChange={(e) => setBody(e.target.value)} />
                        </label>
                        <div className="flex flex-wrap items-end gap-2">
                            {yourTurn && (
                                <>
                                    <Button onClick={() => respond('accept')}>Accept {rand(offer.amount)}</Button>
                                    <label className="space-y-1">
                                        <span className="block">Counter-offer (R)</span>
                                        <Input className="w-40" type="number" min={1000} value={amount} onChange={(e) => setAmount(e.target.value)} />
                                    </label>
                                    <Button variant="outline" onClick={() => respond('counter')}>
                                        Send counter-offer
                                    </Button>
                                </>
                            )}
                            <Button variant="outline" disabled={body === ''} onClick={() => respond('message')}>
                                Send message
                            </Button>
                            {role === 'innovator' && yourTurn && (
                                <Button variant="ghost" onClick={() => respond('decline')}>
                                    Decline
                                </Button>
                            )}
                            {role === 'buyer' && (
                                <Button variant="ghost" onClick={() => respond('withdraw')}>
                                    Withdraw
                                </Button>
                            )}
                        </div>
                        {yourTurn && (
                            <p className="text-muted-foreground text-xs">
                                A counter-offer of {rand(Number(amount) || 0)} carries a commission of{' '}
                                {rand(Math.round(((Number(amount) || 0) * offer.commissionPercent) / 100))}.
                            </p>
                        )}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
