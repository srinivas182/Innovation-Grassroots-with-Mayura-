import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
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
    };
    role: 'buyer' | 'innovator';
    yourTurn: boolean;
    buyer: string;
    messages: { id: number; who: string; kind: string; amount: number | null; body: string | null; at: string }[];
}

const rand = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;
const LABELS: Record<string, string> = {
    offer: 'made an offer',
    counter: 'countered',
    accept: 'accepted',
    decline: 'declined',
    withdraw: 'withdrew',
    message: 'wrote',
    concluded: 'signed: deal concluded',
};

/** S8-C Negotiation (IB-08) and deal (IB-09). The commission is shown on every step, before anyone signs. */
export default function IdeaOffer({ offer, role, yourTurn, buyer, messages }: Props) {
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
                    eyebrow={offer.deal === 'licence' ? 'Licence' : 'Sale'}
                    title={offer.idea.title}
                    description={role === 'buyer' ? 'You are buying.' : `${buyer} is buying.`}
                />
                <div className="bg-card grid gap-3 rounded-xl border p-4 text-sm sm:grid-cols-3">
                    <div>
                        <p className="text-muted-foreground text-xs">Price on the table</p>
                        <p className="text-xl font-semibold">{rand(offer.amount)}</p>
                    </div>
                    <div>
                        <p className="text-muted-foreground text-xs">Commission ({offer.commissionPercent}%, paid by the buyer)</p>
                        <p className="text-xl font-semibold">{rand(offer.commission)}</p>
                    </div>
                    <div>
                        <p className="text-muted-foreground text-xs">Status</p>
                        <Badge variant={offer.status === 'concluded' ? 'success' : yourTurn ? 'warning' : 'neutral'}>
                            {yourTurn ? 'Your turn' : offer.statusLabel}
                        </Badge>
                    </div>
                </div>
                {offer.status === 'accepted' && offer.document && (
                    <p className="rounded-xl bg-sky-50 p-3 text-sm text-sky-900">
                        Agreed at {rand(offer.amount)}. Both of you sign the agreement with a one-time code.{' '}
                        <Link className="font-medium underline" href={`/documents/legal/${offer.document}`}>
                            Open and sign the agreement
                        </Link>
                    </p>
                )}
                {offer.status === 'concluded' && (
                    <p className="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-900">
                        Deal concluded on {offer.concludedOn}. Pay directly within 30 days; the commission is invoiced to the buyer.
                    </p>
                )}
                <ol className="space-y-2 text-sm">
                    {messages.map((m) => (
                        <li key={m.id} className="rounded-xl border p-3">
                            <p>
                                <strong>{m.who}</strong> {LABELS[m.kind] ?? m.kind}
                                {m.amount !== null && ` ${rand(m.amount)}`}
                                <span className="text-muted-foreground text-xs"> · {m.at}</span>
                            </p>
                            {m.body && <p className="mt-1 whitespace-pre-line">{m.body}</p>}
                        </li>
                    ))}
                </ol>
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
                                A counter-offer of R{amount || 0} carries a commission of{' '}
                                {rand(Math.round(((Number(amount) || 0) * offer.commissionPercent) / 100))}.
                            </p>
                        )}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
