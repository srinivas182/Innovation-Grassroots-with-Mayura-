import { Head, Link, router, useForm } from '@inertiajs/react';

import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

interface Quote {
    id: number;
    need: string;
    status: string;
    statusLabel: string;
    amount: number | null;
    note: string | null;
    validUntil: string | null;
    requestedOn: string | null;
    provider: string;
    providerSlug: string;
    reviewed: boolean;
}

const zar = (n: number) => `R${new Intl.NumberFormat('en-ZA').format(n)}`;

function Review({ id }: { id: number }) {
    const form = useForm({ rating: 5, body: '' });
    return (
        <div className="space-y-2">
            <div className="flex gap-1" role="radiogroup" aria-label="Rating">
                {[1, 2, 3, 4, 5].map((n) => (
                    <button
                        key={n}
                        type="button"
                        role="radio"
                        aria-checked={form.data.rating === n}
                        aria-label={`${n} out of 5`}
                        className="min-h-9 px-1 text-xl"
                        onClick={() => form.setData('rating', n)}
                    >
                        {n <= form.data.rating ? '★' : '☆'}
                    </button>
                ))}
            </div>
            <Textarea
                rows={2}
                aria-label="How was the work?"
                placeholder="How was the work?"
                value={form.data.body}
                onChange={(e) => form.setData('body', e.target.value)}
            />
            <InputError message={form.errors.rating} />
            <Button size="sm" onClick={() => form.post(route('ecosystem.quotes.review', id), { preserveScroll: true })}>
                Post review
            </Button>
        </div>
    );
}

/** S6-D1 The founder's quote requests. */
export default function Quotes({ quotes }: { quotes: Quote[] }) {
    const act = (id: number, decision: string) => router.post(route('ecosystem.quotes.respond', id), { decision }, { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={[{ title: 'Quotes', href: '/quotes' }]}>
            <Head title="My quotes" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <PageHeader eyebrow="Services" title="My quotes" description="Requests you sent to service providers." />
                {quotes.length === 0 && (
                    <p className="text-muted-foreground text-sm">
                        No requests yet. <Link href="/providers">Find a provider</Link>.
                    </p>
                )}
                {quotes.map((q) => (
                    <article key={q.id} className="bg-card space-y-2 rounded-xl border p-4 text-sm">
                        <div className="flex flex-wrap items-center gap-2">
                            <Link href={`/providers/${q.providerSlug}`} className="flex-1 font-semibold hover:underline">
                                {q.provider}
                            </Link>
                            <Badge
                                variant={q.status === 'accepted' || q.status === 'completed' ? 'success' : q.status === 'quoted' ? 'info' : 'neutral'}
                            >
                                {q.statusLabel}
                            </Badge>
                        </div>
                        <p className="text-muted-foreground">{q.need}</p>
                        {q.amount !== null && (
                            <p>
                                Quote: <strong>{zar(q.amount)}</strong> {q.validUntil && `(valid until ${q.validUntil})`}
                                {q.note && <span className="block whitespace-pre-line">{q.note}</span>}
                            </p>
                        )}
                        <div className="flex flex-wrap gap-2">
                            {q.status === 'quoted' && (
                                <>
                                    <Button size="sm" onClick={() => act(q.id, 'accept')}>
                                        Accept
                                    </Button>
                                    <Button size="sm" variant="ghost" onClick={() => act(q.id, 'decline')}>
                                        Decline
                                    </Button>
                                </>
                            )}
                            {q.status === 'requested' && (
                                <Button size="sm" variant="ghost" onClick={() => act(q.id, 'withdraw')}>
                                    Withdraw
                                </Button>
                            )}
                            {q.status === 'accepted' && (
                                <Button size="sm" variant="outline" onClick={() => act(q.id, 'complete')}>
                                    Mark the work done
                                </Button>
                            )}
                        </div>
                        {(q.status === 'accepted' || q.status === 'completed') && !q.reviewed && <Review id={q.id} />}
                    </article>
                ))}
            </div>
        </AppLayout>
    );
}
