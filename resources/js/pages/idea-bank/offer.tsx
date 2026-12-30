import { Head, Link, router, useForm } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useState } from 'react';

import { BankFields } from '@/components/ideas/bank-fields';
import { ProtectionNotice } from '@/components/ideas/idea-bank-extras';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import { Conversation, type ConversationData } from '@/components/ux/thread';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';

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
        escrow?: {
            reference: string;
            toPay: number;
            received: string | null;
            released: string | null;
            buyerPaid: string | null;
            files: Partial<Record<'proof' | 'receipt' | 'payout' | 'invoice' | 'certificate', string>>;
            invoiceNumber: string | null;
            paidTo: string | null;
            instructions: string | null;
        } | null;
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
                {/* S58 Issues 30 Dec: four equal tiles, label on top and the figure on one baseline, so they line up. */}
                <div className="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                    {[
                        { label: 'Price on the table', hint: 'The seller receives this in full', value: rand(offer.amount) },
                        { label: `Commission (${offer.commissionPercent}%)`, hint: 'Paid by the buyer on top', value: `+ ${rand(offer.commission)}` },
                        { label: 'The buyer pays in total', hint: 'Price plus commission', value: rand(offer.amount + offer.commission) },
                    ].map((t) => (
                        <div key={t.label} className="bg-card flex min-h-28 flex-col rounded-xl border p-3">
                            <p className="text-xs font-medium">{t.label}</p>
                            <p className="text-muted-foreground text-xs">{t.hint}</p>
                            <p className="mt-auto pt-2 text-xl font-semibold tabular-nums">{t.value}</p>
                        </div>
                    ))}
                    <div className="bg-card flex min-h-28 flex-col rounded-xl border p-3">
                        <p className="text-xs font-medium">Status</p>
                        <p className="text-muted-foreground text-xs">Where the deal is now</p>
                        <p
                            className={cn(
                                'mt-auto pt-2 text-base leading-tight font-semibold',
                                ['concluded', 'transferred'].includes(offer.status)
                                    ? 'text-[#0b5f46] dark:text-emerald-200'
                                    : yourTurn
                                      ? 'text-[#b45309] dark:text-amber-300'
                                      : '',
                            )}
                        >
                            {yourTurn ? 'Your turn' : offer.statusLabel}
                        </p>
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
                {['concluded', 'transferred'].includes(offer.status) && offer.escrow && (
                    <div className="space-y-3 rounded-xl bg-sky-50 p-4 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-300">
                        <p className="font-medium">Signed on {offer.concludedOn}. What happens next:</p>
                        {/* S57 Who does each step and what changes the status, so nobody wonders where it comes from. */}
                        <ol className="space-y-2">
                            {[
                                [
                                    'The buyer pays and uploads proof',
                                    offer.escrow.buyerPaid
                                        ? `Proof of payment uploaded on ${offer.escrow.buyerPaid}.`
                                        : `${rand(offer.escrow.toPay)} (price plus commission) into escrow with the reference ${offer.escrow.reference}, then upload the proof here.`,
                                    'Buyer',
                                    !offer.escrow.received && !offer.escrow.buyerPaid,
                                ],
                                [
                                    'HQ checks it and completes the transaction',
                                    offer.escrow.received
                                        ? `Completed on ${offer.escrow.received}, with HQ’s receipt. The invoice and completion certificate are below.`
                                        : 'HQ checks the proof with the escrow partner, adds its receipt and marks the transaction completed. Only HQ can do this. The idea then passes to the buyer and the invoice and certificate are issued.',
                                    'HQ',
                                    !offer.escrow.received && !!offer.escrow.buyerPaid,
                                ],
                                [
                                    'HQ pays the seller',
                                    offer.escrow.released
                                        ? `Paid on ${offer.escrow.released}. The payment slip is below.`
                                        : `The seller receives ${rand(offer.amount)} from escrow; HQ shares the payment slip with the seller.`,
                                    'HQ',
                                    !!offer.escrow.received && !offer.escrow.released,
                                ],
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
                        {role === 'buyer' && offer.status === 'concluded' && !offer.escrow.buyerPaid && <ProofUpload id={offer.id} />}
                        {role === 'innovator' && !offer.escrow.released && offer.amount > 0 && <PayoutAccount paidTo={offer.escrow.paidTo} />}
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
                {offer.escrow && Object.keys(offer.escrow.files).length > 0 && (
                    <Paperwork files={offer.escrow.files} invoiceNumber={offer.escrow.invoiceNumber} />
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
                                        <Input className="w-40" type="number" min={100} value={amount} onChange={(e) => setAmount(e.target.value)} />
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

const FILE_LABELS: Record<string, string> = {
    invoice: 'Invoice',
    certificate: 'Completion certificate',
    receipt: 'HQ receipt: money received',
    payout: 'Payment slip: paid to the seller',
    proof: 'Your proof of payment',
};

/** S59 The deal's paperwork, for both sides (each sees only what is theirs to see). */
function Paperwork({ files, invoiceNumber }: { files: Partial<Record<string, string>>; invoiceNumber: string | null }) {
    return (
        <section className="bg-card space-y-2 rounded-xl border p-4 text-sm" aria-labelledby="paperwork">
            <h2 id="paperwork" className="font-semibold">
                Paperwork{invoiceNumber ? ` · ${invoiceNumber}` : ''}
            </h2>
            <ul className="grid gap-2 sm:grid-cols-2">
                {Object.entries(FILE_LABELS)
                    .filter(([k]) => files[k])
                    .map(([k, label]) => (
                        <li key={k}>
                            <a
                                href={files[k]}
                                target="_blank"
                                rel="noreferrer"
                                className="flex min-h-11 items-center gap-2 rounded-lg border px-3 font-medium hover:bg-slate-50 dark:hover:bg-slate-900"
                            >
                                <FileText className="size-4 text-[#0b5f46]" aria-hidden="true" /> {label}
                            </a>
                        </li>
                    ))}
            </ul>
        </section>
    );
}

/** S59 Minutes of 30 Dec, point 4: after paying, the buyer uploads the proof of payment for HQ to check. */
function ProofUpload({ id }: { id: number }) {
    const form = useForm<{ proof: File | null; note: string }>({ proof: null, note: '' });
    return (
        <form
            className="space-y-2 rounded-lg bg-white p-3 dark:bg-sky-950"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('ventures.idea-offers.paid', id), { preserveScroll: true, forceFormData: true });
            }}
        >
            <p className="font-medium">Paid? Upload the proof of payment for HQ to check.</p>
            <input
                type="file"
                aria-label="Proof of payment"
                accept="application/pdf,image/png,image/jpeg"
                className="block w-full text-sm"
                onChange={(e) => form.setData('proof', e.target.files?.[0] ?? null)}
            />
            <InputError message={form.errors.proof} />
            <Input
                aria-label="Payment reference (optional)"
                placeholder="Bank reference or note (optional)"
                value={form.data.note}
                onChange={(e) => form.setData('note', e.target.value)}
            />
            <Button type="submit" size="sm" disabled={form.processing}>
                Send proof of payment
            </Button>
        </form>
    );
}

/** S59 Where the seller is paid: shown masked; added or changed here before HQ pays out. */
function PayoutAccount({ paidTo }: { paidTo: string | null }) {
    const [open, setOpen] = useState(paidTo === null);
    return (
        <div className="space-y-2 rounded-lg bg-white p-3 dark:bg-sky-950">
            {paidTo && !open ? (
                <p className="flex flex-wrap items-center gap-2">
                    <span className="flex-1">
                        HQ pays you into <strong>{paidTo}</strong>.
                    </span>
                    <Button size="sm" variant="outline" onClick={() => setOpen(true)}>
                        Change
                    </Button>
                </p>
            ) : (
                <>
                    <p className="font-medium">{paidTo ? 'Change where you are paid' : 'Add your bank details so HQ can pay you'}</p>
                    <BankFields saved={paidTo !== null} onDone={() => setOpen(false)} />
                </>
            )}
        </div>
    );
}
