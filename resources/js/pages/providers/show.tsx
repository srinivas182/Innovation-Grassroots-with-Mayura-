import { Head, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

import InputError from '@/components/input-error';
import { ReportButton } from '@/components/operations/report-button';
import { ProviderCard, type ProviderCardData } from '@/components/providers/provider-card';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';

interface Props {
    provider: ProviderCardData & {
        summary: string;
        services: string[];
        website: string | null;
        professionalBody: string | null;
        membershipNumber: string | null;
    };
    reviews: { id: number; rating: number; body: string | null; by: string; on: string | null }[];
    ventures: { id: number; name: string }[];
    open: boolean;
    own: boolean;
    specialisms: Record<string, string>;
}

const selectClass = 'border-input bg-background h-11 w-full rounded-md border px-3 text-sm';

/** S6-D1 A provider's profile with a two-tap quote request. */
export default function Provider({ provider, reviews, ventures, open, own, specialisms }: Props) {
    const { flash } = usePage<SharedData>().props;
    const [asking, setAsking] = useState(false);
    const form = useForm<{ need: string; venture_id: number | '' }>({
        need: `Hi ${provider.businessName}, please send me a quote for help with ${provider.services[0]?.toLowerCase() ?? 'my business'}.`,
        venture_id: ventures[0]?.id ?? '',
    });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Service providers', href: '/providers' },
                { title: provider.businessName, href: `/providers/${provider.slug}` },
            ]}
        >
            <Head title={provider.businessName} />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-6">
                <ProviderCard provider={provider} specialisms={specialisms} showSummary={false} />
                <section className="space-y-2 text-sm">
                    <p className="whitespace-pre-line">{provider.summary}</p>
                    <p>Services: {provider.services.join(', ')}</p>
                    {provider.professionalBody && (
                        <p>
                            Member of {provider.professionalBody} ({provider.membershipNumber})
                        </p>
                    )}
                    {provider.website && (
                        <a className="underline" href={provider.website} target="_blank" rel="noopener noreferrer">
                            Website
                        </a>
                    )}
                </section>
                {!own &&
                    (open || flash?.status === 'quote-requested' ? (
                        <p className="rounded-xl bg-emerald-50 p-4 text-sm text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
                            Your request is with {provider.businessName}. You will be told when the quote arrives.
                        </p>
                    ) : asking ? (
                        <section className="bg-card space-y-3 rounded-xl border p-4 text-sm">
                            <Textarea
                                rows={3}
                                value={form.data.need}
                                onChange={(e) => form.setData('need', e.target.value)}
                                aria-label="What you need"
                            />
                            <InputError message={form.errors.need} />
                            {ventures.length > 1 && (
                                <select
                                    className={selectClass}
                                    value={form.data.venture_id}
                                    onChange={(e) => form.setData('venture_id', Number(e.target.value))}
                                    aria-label="For venture"
                                >
                                    {ventures.map((v) => (
                                        <option key={v.id} value={v.id}>
                                            {v.name}
                                        </option>
                                    ))}
                                </select>
                            )}
                            <Button
                                disabled={form.processing}
                                onClick={() => form.post(route('ecosystem.providers.request', provider.slug), { preserveScroll: true })}
                            >
                                Send
                            </Button>
                        </section>
                    ) : (
                        <Button size="lg" onClick={() => setAsking(true)}>
                            Request a quote
                        </Button>
                    ))}
                <section className="space-y-2 text-sm">
                    <h2 className="font-semibold">Reviews from founders who hired them</h2>
                    {reviews.length === 0 && <p className="text-muted-foreground">No reviews yet.</p>}
                    {reviews.map((r, i) => (
                        <div key={i} className="border-b pb-2 last:border-0">
                            <p>
                                {'★'.repeat(r.rating)}
                                {'☆'.repeat(5 - r.rating)}{' '}
                                <span className="text-muted-foreground text-xs">
                                    {r.by}, {r.on}
                                </span>
                            </p>
                            {r.body && <p>{r.body}</p>}
                            <ReportButton type="provider_review" id={r.id} />
                        </div>
                    ))}
                </section>
            </div>
        </AppLayout>
    );
}
